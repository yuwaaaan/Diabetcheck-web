<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HospitalSearchService
{
    private const CACHE_TTL_SECONDS = 90;

    private const NOMINATIM_BASE_URL = 'https://nominatim.openstreetmap.org/search';

    public function searchNearby(
        float $latitude,
        float $longitude,
        int $radius = 10000,
        int $limit = 20,
        ?string $query = null
    ): array {
        $result = $this->searchNearbyDetailed(
            latitude: $latitude,
            longitude: $longitude,
            radius: $radius,
            limit: $limit,
            query: $query
        );

        return $result['hospitals'];
    }

    public function searchNearbyDetailed(
        float $latitude,
        float $longitude,
        int $radius = 10000,
        int $limit = 20,
        ?string $query = null
    ): array {
        $radius = max(1000, min(50000, $radius));
        $limit = max(1, min(50, $limit));
        $normalizedQuery = mb_strtolower(trim((string) $query));

        $cacheKey = $this->cacheKey($latitude, $longitude, $radius, $limit, $normalizedQuery);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['hospitals']) && is_array($cached['hospitals'])) {
            return $cached;
        }

        $source = 'overpass';
        $message = null;
        $facilities = [];

        try {
            $elements = $this->fetchElementsAdaptive($latitude, $longitude, $radius);
            $facilities = $this->normalizeAndFilterFacilities($elements, $latitude, $longitude, $normalizedQuery, $limit);
            $facilities = $this->filterByRadius($facilities, $radius);
        } catch (\Throwable $exception) {
            Log::warning('Primary Overpass fetch failed, switching to Nominatim fallback.', [
                'error' => $exception->getMessage(),
            ]);
        }

        if ($facilities === []) {
            try {
                $source = 'nominatim';
                $facilities = $this->searchNearbyFromNominatim(
                    latitude: $latitude,
                    longitude: $longitude,
                    radius: $radius,
                    limit: $limit,
                    query: $normalizedQuery
                );
                $facilities = $this->filterByRadius($facilities, $radius);

                if ($facilities !== []) {
                    $message = 'Menampilkan data fallback real-time karena Overpass sedang padat.';
                }
            } catch (\Throwable $exception) {
                Log::warning('Nominatim fallback failed.', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($facilities === []) {
            $source = 'mock';
            $message = 'Data real-time sedang sangat padat. Menampilkan data cadangan sementara.';
            $facilities = $this->filterByRadius($this->fallbackMock($latitude, $longitude), $radius);
            if ($normalizedQuery !== '') {
                $facilities = array_values(array_filter(
                    $facilities,
                    fn (array $facility) => $this->matchesQuery($facility, $normalizedQuery)
                ));
            }
            usort($facilities, static fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);
            $facilities = array_slice($facilities, 0, $limit);
        }

        $result = [
            'source' => $source,
            'message' => $message,
            'hospitals' => $facilities,
        ];

        Cache::put($cacheKey, $result, now()->addSeconds(self::CACHE_TTL_SECONDS));

        return $result;
    }

    private function normalizeAndFilterFacilities(
        array $elements,
        float $latitude,
        float $longitude,
        string $normalizedQuery,
        int $limit
    ): array {
        $facilities = [];
        $seen = [];

        foreach ($elements as $element) {
            if (! is_array($element)) {
                continue;
            }

            $normalized = $this->normalizeElement($element, $latitude, $longitude);
            if ($normalized === null) {
                continue;
            }

            if ($normalizedQuery !== '' && ! $this->matchesQuery($normalized, $normalizedQuery)) {
                continue;
            }

            $dedupKey = mb_strtolower($normalized['name']) . ':' . number_format($normalized['latitude'], 5) . ':' . number_format($normalized['longitude'], 5);
            if (isset($seen[$dedupKey])) {
                continue;
            }

            $seen[$dedupKey] = true;
            $facilities[] = $normalized;
        }

        usort($facilities, static fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($facilities, 0, $limit);
    }

    private function searchNearbyFromNominatim(
        float $latitude,
        float $longitude,
        int $radius,
        int $limit,
        string $query
    ): array {
        [$left, $top, $right, $bottom] = $this->boundingBoxFromRadius($latitude, $longitude, $radius);

        $terms = ['puskesmas', 'hospital', 'clinic'];
        if ($query !== '') {
            $terms = array_values(array_unique(array_filter(array_merge(
                $terms,
                preg_split('/\s+/', $query) ?: []
            ))));
        }

        $seen = [];
        $facilities = [];

        foreach ($terms as $term) {
            $response = Http::timeout(20)
                ->retry(1, 400)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => 'DiabetesWeb/1.0 (Laravel Hospital Finder)',
                ])
                ->get(self::NOMINATIM_BASE_URL, [
                    'format' => 'jsonv2',
                    'q' => $term,
                    'limit' => 20,
                    'bounded' => 1,
                    'viewbox' => sprintf('%F,%F,%F,%F', $left, $top, $right, $bottom),
                    'addressdetails' => 1,
                    'accept-language' => 'id,en',
                ]);

            if (! $response->ok()) {
                Log::warning('Nominatim request failed.', [
                    'status' => $response->status(),
                    'term' => $term,
                ]);
                continue;
            }

            $items = $response->json();
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! isset($item['lat'], $item['lon'])) {
                    continue;
                }

                if (! $this->isLikelyHealthFacilityFromNominatim($item)) {
                    continue;
                }

                $name = trim((string) ($item['display_name'] ?? 'Fasilitas Kesehatan'));
                if ($name === '') {
                    continue;
                }

                $facility = [
                    'id' => (string) ($item['place_id'] ?? sha1($name . $item['lat'] . $item['lon'])),
                    'name' => explode(',', $name)[0] ?: $name,
                    'address' => $name,
                    'latitude' => (float) $item['lat'],
                    'longitude' => (float) $item['lon'],
                    'phone' => '-',
                    'types' => array_values(array_filter([
                        (string) ($item['type'] ?? ''),
                        str_contains(mb_strtolower($name), 'puskesmas') ? 'puskesmas' : null,
                    ])),
                    'is_open_now' => true,
                    'distance_km' => round($this->distanceKm($latitude, $longitude, (float) $item['lat'], (float) $item['lon']), 2),
                ];

                if ($facility['distance_km'] > ($radius / 1000) + 0.15) {
                    continue;
                }

                if ($query !== '' && ! $this->matchesQuery($facility, $query)) {
                    continue;
                }

                $dedupKey = mb_strtolower($facility['name'])
                    . ':' . number_format($facility['latitude'], 5)
                    . ':' . number_format($facility['longitude'], 5);
                if (isset($seen[$dedupKey])) {
                    continue;
                }

                $seen[$dedupKey] = true;
                $facilities[] = $facility;
            }
        }

        usort($facilities, static fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($facilities, 0, $limit);
    }

    private function isLikelyHealthFacilityFromNominatim(array $item): bool
    {
        $type = mb_strtolower((string) ($item['type'] ?? ''));
        $class = mb_strtolower((string) ($item['class'] ?? ''));
        $displayName = mb_strtolower((string) ($item['display_name'] ?? ''));

        $healthTypes = ['hospital', 'clinic', 'doctors', 'dentist', 'health_centre', 'healthcare'];
        if (in_array($type, $healthTypes, true)) {
            return true;
        }

        $disallowedTypes = [
            'living_street',
            'residential',
            'primary',
            'secondary',
            'tertiary',
            'road',
            'service',
            'administrative',
            'neighbourhood',
            'suburb',
        ];
        if (in_array($type, $disallowedTypes, true)) {
            return false;
        }

        $disallowedClasses = ['highway', 'boundary', 'place', 'railway', 'waterway', 'landuse'];
        if (in_array($class, $disallowedClasses, true)) {
            return false;
        }

        return preg_match('/puskesmas|rumah\s+sakit|hospital|clinic/i', $displayName) === 1;
    }

    private function boundingBoxFromRadius(float $latitude, float $longitude, int $radius): array
    {
        $latDelta = $radius / 111320;
        $cosLat = max(0.1, cos(deg2rad($latitude)));
        $lngDelta = $radius / (111320 * $cosLat);

        return [
            $longitude - $lngDelta,
            $latitude + $latDelta,
            $longitude + $lngDelta,
            $latitude - $latDelta,
        ];
    }

    private function cacheKey(float $latitude, float $longitude, int $radius, int $limit, string $query): string
    {
        return 'hospital_search:'
            . round($latitude, 3) . ':'
            . round($longitude, 3) . ':'
            . $radius . ':'
            . $limit . ':'
            . sha1($query);
    }

    private function fetchElementsAdaptive(float $latitude, float $longitude, int $radius): array
    {
        $attemptRadii = [$radius];
        if ($radius > 30000) {
            $attemptRadii[] = 30000;
            $attemptRadii[] = 20000;
        }

        $lastException = null;
        foreach (array_values(array_unique($attemptRadii)) as $attemptRadius) {
            try {
                $elements = $this->fetchElementsFromOverpass($latitude, $longitude, $attemptRadius);
                if ($elements !== []) {
                    return $elements;
                }
            } catch (\Throwable $exception) {
                $lastException = $exception;
            }
        }

        if ($lastException !== null) {
            throw new \RuntimeException('Gagal mengambil data fasilitas kesehatan dari Overpass API.', previous: $lastException);
        }

        return [];
    }

    private function fetchElementsFromOverpass(float $latitude, float $longitude, int $radius): array
    {
        $configuredBase = (string) config('services.overpass.base_url', 'https://overpass-api.de/api/interpreter');
        $fallbackEndpoints = [
            $configuredBase,
            'https://overpass.kumi.systems/api/interpreter',
            'https://lz4.overpass-api.de/api/interpreter',
        ];

        $endpoints = array_values(array_unique(array_filter($fallbackEndpoints, static fn ($url) => is_string($url) && trim($url) !== '')));
        $query = $this->buildOverpassQuery($latitude, $longitude, $radius);

        $lastException = null;
        foreach ($endpoints as $endpoint) {
            try {
                $response = Http::timeout(35)
                    ->retry(1, 500)
                    ->asForm()
                    ->post($endpoint, ['data' => $query]);

                if (! $response->ok()) {
                    Log::warning('Overpass endpoint request failed.', [
                        'endpoint' => $endpoint,
                        'status' => $response->status(),
                    ]);
                    continue;
                }

                $elements = data_get($response->json(), 'elements', []);
                if (is_array($elements)) {
                    return $elements;
                }
            } catch (\Throwable $exception) {
                $lastException = $exception;
                Log::warning('Overpass endpoint exception.', [
                    'endpoint' => $endpoint,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($lastException !== null) {
            throw $lastException;
        }

        throw new \RuntimeException('Semua endpoint Overpass tidak dapat diakses.');
    }

    public function fallbackMock(float $latitude, float $longitude): array
    {
        $mock = [
            [
                'name' => 'RS Cipto Mangunkusumo',
                'address' => 'Jakarta Pusat',
                'latitude' => -6.1944,
                'longitude' => 106.8317,
                'phone' => '021-31900001',
                'types' => ['hospital', 'healthcare'],
            ],
            [
                'name' => 'Puskesmas Menteng',
                'address' => 'Menteng, Jakarta Pusat',
                'latitude' => -6.1916,
                'longitude' => 106.8312,
                'phone' => '-',
                'types' => ['clinic', 'puskesmas'],
            ],
            [
                'name' => 'RS Persahabatan',
                'address' => 'Rawamangun, Jakarta Timur',
                'latitude' => -6.1889,
                'longitude' => 106.8781,
                'phone' => '021-4891708',
                'types' => ['hospital', 'healthcare'],
            ],
        ];

        return array_map(function (array $item) use ($latitude, $longitude): array {
            $item['distance_km'] = round($this->distanceKm($latitude, $longitude, $item['latitude'], $item['longitude']), 2);
            $item['is_open_now'] = true;
            $item['id'] = sha1($item['name'] . $item['latitude'] . $item['longitude']);
            return $item;
        }, $mock);
    }

    private function buildOverpassQuery(float $latitude, float $longitude, int $radius): string
    {
        return <<<QL
[out:json][timeout:25];
(
    node["amenity"~"hospital|clinic"](around:$radius,$latitude,$longitude);
    node["healthcare"~"hospital|clinic"](around:$radius,$latitude,$longitude);
  node["name"~"puskesmas",i](around:$radius,$latitude,$longitude);
    way["amenity"~"hospital|clinic"](around:$radius,$latitude,$longitude);
    way["healthcare"~"hospital|clinic"](around:$radius,$latitude,$longitude);
  way["name"~"puskesmas",i](around:$radius,$latitude,$longitude);
);
out center tags;
QL;
    }

    private function normalizeElement(array $element, float $userLat, float $userLng): ?array
    {
        $lat = null;
        $lng = null;

        if (isset($element['lat'], $element['lon'])) {
            $lat = (float) $element['lat'];
            $lng = (float) $element['lon'];
        } elseif (isset($element['center']['lat'], $element['center']['lon'])) {
            $lat = (float) $element['center']['lat'];
            $lng = (float) $element['center']['lon'];
        }

        if ($lat === null || $lng === null) {
            return null;
        }

        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];

        $name = trim((string) ($tags['name'] ?? $tags['brand'] ?? $tags['amenity'] ?? 'Fasilitas Kesehatan'));
        if ($name === '') {
            return null;
        }

        $address = $this->buildAddress($tags);
        $types = array_values(array_filter([
            isset($tags['amenity']) ? (string) $tags['amenity'] : null,
            isset($tags['healthcare']) ? (string) $tags['healthcare'] : null,
            str_contains(mb_strtolower($name), 'puskesmas') ? 'puskesmas' : null,
        ]));

        $distance = $this->distanceKm($userLat, $userLng, $lat, $lng);

        return [
            'id' => isset($element['id']) ? (string) $element['id'] : sha1($name . $lat . $lng),
            'name' => $name,
            'address' => $address,
            'latitude' => $lat,
            'longitude' => $lng,
            'phone' => (string) ($tags['phone'] ?? $tags['contact:phone'] ?? '-'),
            'types' => $types === [] ? ['healthcare'] : $types,
            'is_open_now' => $this->inferOpenNow($tags),
            'distance_km' => round($distance, 2),
        ];
    }

    private function buildAddress(array $tags): string
    {
        $parts = array_values(array_filter([
            $tags['addr:street'] ?? null,
            $tags['addr:housenumber'] ?? null,
            $tags['addr:subdistrict'] ?? null,
            $tags['addr:city'] ?? null,
            $tags['addr:state'] ?? null,
        ], static fn ($value) => is_string($value) && trim($value) !== ''));

        return $parts !== [] ? implode(', ', $parts) : 'Alamat tidak tersedia';
    }

    private function inferOpenNow(array $tags): bool
    {
        $openingHours = mb_strtolower((string) ($tags['opening_hours'] ?? ''));
        if ($openingHours === '') {
            $hour = (int) now()->format('G');
            return $hour >= 6 && $hour <= 22;
        }

        if (str_contains($openingHours, '24/7') || str_contains($openingHours, '24 hours')) {
            return true;
        }

        $hour = (int) now()->format('G');
        return $hour >= 6 && $hour <= 22;
    }

    private function matchesQuery(array $facility, string $query): bool
    {
        if ($query === '') {
            return true;
        }

        $haystack = mb_strtolower(
            $facility['name'] . ' ' . $facility['address'] . ' ' . implode(' ', $facility['types'])
        );

        $tokens = preg_split('/\s+/', mb_strtolower(trim($query))) ?: [];
        $tokens = array_values(array_filter($tokens, static fn (string $token) => $token !== ''));
        if ($tokens === []) {
            return true;
        }

        foreach ($tokens as $token) {
            if (str_contains($haystack, $token)) {
                return true;
            }
        }

        return false;
    }

    private function filterByRadius(array $facilities, int $radius): array
    {
        $maxDistanceKm = $radius / 1000;
        $epsilonKm = 0.15;

        return array_values(array_filter($facilities, static function (array $facility) use ($maxDistanceKm, $epsilonKm): bool {
            $distance = (float) ($facility['distance_km'] ?? INF);

            return is_finite($distance) && $distance <= ($maxDistanceKm + $epsilonKm);
        }));
    }

    private function distanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
