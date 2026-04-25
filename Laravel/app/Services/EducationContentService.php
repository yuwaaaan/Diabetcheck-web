<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class EducationContentService
{
    private const CACHE_KEY = 'education_articles_v3';
    private const LAST_NETWORK_CACHE_KEY = 'education_articles_network_last_success_v1';
    private const CACHE_SECONDS = 1800;
    private const ARTICLE_TEXT_CACHE_SECONDS = 21600;
    private const ARTICLE_DETAIL_CACHE_VERSION = 'v2';

    public function getArticles(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $cacheSeconds = (int) config('services.newsapi.cache_seconds', self::CACHE_SECONDS);
        $cacheSeconds = max(60, $cacheSeconds);

        return Cache::remember(self::CACHE_KEY, $cacheSeconds, function (): array {
            $network = $this->fetchFromNetwork();
            if ($network !== []) {
                Cache::put(self::LAST_NETWORK_CACHE_KEY, $network, 86400);
            } else {
                $cachedNetwork = Cache::get(self::LAST_NETWORK_CACHE_KEY, []);
                $network = is_array($cachedNetwork) ? $cachedNetwork : [];
            }

            $offline = $this->offlineArticles();

            $merged = $this->mergeAndSortArticles($network, $offline);

            return array_values($merged);
        });
    }

    public function findBySlug(string $slug): ?array
    {
        foreach ($this->getArticles() as $article) {
            if (($article['slug'] ?? null) === $slug) {
                return $this->hydrateArticle($article);
            }
        }

        return null;
    }

    private function fetchFromNetwork(): array
    {
        $apiKey = (string) config('services.newsapi.api_key', '');
        if ($apiKey === '') {
            return [];
        }

        $baseUrl = (string) config('services.newsapi.base_url', 'https://newsapi.org/v2/everything');
        $query = (string) config(
            'services.newsapi.query',
            '(diabetes OR "gula darah" OR insulin OR "diet sehat" OR "kontrol gula darah" OR "indeks glikemik")'
        );
        $pageSize = max(10, min(100, (int) config('services.newsapi.page_size', 25)));
        $maxPages = max(1, min(5, (int) config('services.newsapi.max_pages', 2)));
        $maxArticles = max(10, min(120, (int) config('services.newsapi.max_articles', 60)));
        $language = (string) config('services.newsapi.language', 'id');
        $minimumTarget = max(8, min($maxArticles, (int) config('services.newsapi.min_articles', 18)));

        $queryPool = array_values(array_unique(array_filter([
            $query,
            '(diabetes OR "blood sugar" OR insulin OR prediabetes OR "type 2 diabetes")',
            '("diet sehat" OR "makanan diabetes" OR "glycemic index" OR "low sugar diet" OR "kadar gula")',
        ], static fn ($value) => trim((string) $value) !== '')));

        $languagePool = array_values(array_unique(array_filter([
            $language,
            $language === 'id' ? 'en' : '',
        ], static fn ($value) => $value !== null)));

        $normalized = [];
        $seenIds = [];

        try {
            foreach ($languagePool as $languageChoice) {
                foreach ($queryPool as $queryText) {
                    for ($page = 1; $page <= $maxPages; $page++) {
                        $params = [
                            'q' => $queryText,
                            'sortBy' => 'publishedAt',
                            'searchIn' => 'title,description',
                            'pageSize' => $pageSize,
                            'page' => $page,
                            'apiKey' => $apiKey,
                        ];

                        if (trim((string) $languageChoice) !== '') {
                            $params['language'] = $languageChoice;
                        }

                        $response = Http::timeout(12)
                            ->withHeaders([
                                'User-Agent' => 'DeteksiDiabetesWeb/1.0',
                            ])
                            ->get($baseUrl, $params);

                        if (! $response->ok()) {
                            break;
                        }

                        $articles = data_get($response->json(), 'articles', []);
                        if (! is_array($articles) || $articles === []) {
                            break;
                        }

                        foreach ($articles as $article) {
                            if (! is_array($article) || ! $this->isRelevant($article)) {
                                continue;
                            }

                            $normalizedArticle = $this->normalizeNetworkArticle($article);
                            $articleId = (string) ($normalizedArticle['id'] ?? '');
                            if ($articleId === '' || isset($seenIds[$articleId])) {
                                continue;
                            }

                            $seenIds[$articleId] = true;
                            $normalized[] = $normalizedArticle;

                            if (count($normalized) >= $maxArticles) {
                                break 4;
                            }
                        }
                    }
                }

                if (count($normalized) >= $minimumTarget) {
                    break;
                }
            }

            return $this->sortArticlesByPublishedAt($normalized);
        } catch (\Throwable) {
            return [];
        }
    }

    private function mergeAndSortArticles(array $network, array $offline): array
    {
        $merged = [];
        $seenSlugs = [];

        foreach ([...$network, ...$offline] as $article) {
            if (! is_array($article)) {
                continue;
            }

            $slug = trim((string) ($article['slug'] ?? ''));
            if ($slug === '' || isset($seenSlugs[$slug])) {
                continue;
            }

            $seenSlugs[$slug] = true;
            $merged[] = $article;
        }

        return $this->sortArticlesByPublishedAt($merged);
    }

    private function sortArticlesByPublishedAt(array $articles): array
    {
        usort($articles, function (array $left, array $right): int {
            $leftTimestamp = strtotime((string) ($left['published_at'] ?? '')) ?: 0;
            $rightTimestamp = strtotime((string) ($right['published_at'] ?? '')) ?: 0;

            if ($leftTimestamp !== $rightTimestamp) {
                return $rightTimestamp <=> $leftTimestamp;
            }

            return (int) !empty($left['is_offline']) <=> (int) !empty($right['is_offline']);
        });

        return $articles;
    }

    private function normalizeNetworkArticle(array $article): array
    {
        $title = $this->cleanText((string) ($article['title'] ?? 'Artikel Diabetes'));
        $description = $this->cleanText((string) ($article['description'] ?? ''));
        $content = $this->cleanText((string) ($article['content'] ?? ''));
        $url = trim((string) ($article['url'] ?? ''));
        $source = $this->cleanText((string) data_get($article, 'source.name', 'News API'));
        $publishedAt = trim((string) ($article['publishedAt'] ?? ''));
        $imageUrl = trim((string) ($article['urlToImage'] ?? ''));

        $idSeed = $url !== '' ? $url : $title . $description;
        $id = sha1($idSeed);

        $body = $content !== '' ? $content : $description;
        if ($body === '') {
            $body = 'Konten lengkap tersedia pada sumber artikel.';
        }

        $summary = $description !== '' ? $description : Str::limit($body, 170, '...');
        $slug = Str::slug(Str::limit($title, 80, '')) . '-' . substr($id, 0, 8);

        return [
            'id' => $id,
            'slug' => $slug,
            'title' => $title,
            'summary' => $summary,
            'content' => $body,
            'category' => $this->detectCategory($title . ' ' . $description . ' ' . $body),
            'source' => $source,
            'url' => $url,
            'image_url' => $imageUrl,
            'published_at' => $publishedAt,
            'is_offline' => false,
        ];
    }

    private function hydrateArticle(array $article): array
    {
        $article['title'] = $this->cleanText((string) ($article['title'] ?? ''));
        $article['summary'] = $this->cleanText((string) ($article['summary'] ?? ''));
        $article['content'] = $this->cleanText((string) ($article['content'] ?? ''));
        $article['image_url'] = trim((string) ($article['image_url'] ?? ''));

        $isOffline = ! empty($article['is_offline']);
        $url = trim((string) ($article['url'] ?? ''));

        if (! $isOffline && $url !== '') {
            $sourceText = $this->fetchReadableContentFromUrl($url);
            if ($sourceText !== '') {
                $article['content'] = $sourceText;
                if (($article['summary'] ?? '') === '') {
                    $article['summary'] = Str::limit($sourceText, 170, '...');
                }
            }

            if (($article['image_url'] ?? '') === '') {
                $article['image_url'] = $this->fetchImageFromUrl($url);
            }
        }

        if (($article['content'] ?? '') === '') {
            $article['content'] = 'Konten lengkap tersedia pada sumber artikel.';
        }

        return $article;
    }

    private function fetchReadableContentFromUrl(string $url): string
    {
        $cacheKey = 'education_article_text_' . self::ARTICLE_DETAIL_CACHE_VERSION . '_' . sha1($url);

        return Cache::remember($cacheKey, self::ARTICLE_TEXT_CACHE_SECONDS, function () use ($url): string {
            try {
                $response = Http::timeout(10)
                    ->withHeaders([
                        'User-Agent' => 'DeteksiDiabetesWeb/1.0',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($url);

                if (! $response->ok()) {
                    return '';
                }

                $html = (string) $response->body();
                if ($html === '') {
                    return '';
                }

                return $this->extractReadableText($html);
            } catch (\Throwable) {
                return '';
            }
        });
    }

    private function fetchImageFromUrl(string $url): string
    {
        $cacheKey = 'education_article_image_' . self::ARTICLE_DETAIL_CACHE_VERSION . '_' . sha1($url);

        return Cache::remember($cacheKey, self::ARTICLE_TEXT_CACHE_SECONDS, function () use ($url): string {
            try {
                $response = Http::timeout(10)
                    ->withHeaders([
                        'User-Agent' => 'DeteksiDiabetesWeb/1.0',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($url);

                if (! $response->ok()) {
                    return '';
                }

                return $this->extractImageFromHtml((string) $response->body(), $url);
            } catch (\Throwable) {
                return '';
            }
        });
    }

    private function extractImageFromHtml(string $html, string $baseUrl): string
    {
        if ($html === '') {
            return '';
        }

        $patterns = [
            '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/iu',
            '/<meta[^>]+name=["\']twitter:image["\'][^>]+content=["\']([^"\']+)["\']/iu',
            '/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/iu',
            '/<img[^>]+src=["\']([^"\']+)["\']/iu',
        ];

        foreach ($patterns as $pattern) {
            if (! preg_match($pattern, $html, $matches)) {
                continue;
            }

            $candidate = trim(html_entity_decode((string) ($matches[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $resolved = $this->resolveUrl($candidate, $baseUrl);

            if ($resolved !== '') {
                return $resolved;
            }
        }

        return '';
    }

    private function resolveUrl(string $candidate, string $baseUrl): string
    {
        if ($candidate === '' || str_starts_with($candidate, 'data:')) {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $candidate)) {
            return $candidate;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return '';
        }

        $scheme = $base['scheme'];
        $host = $base['host'];
        $port = isset($base['port']) ? ':' . $base['port'] : '';
        $origin = $scheme . '://' . $host . $port;

        if (str_starts_with($candidate, '//')) {
            return $scheme . ':' . $candidate;
        }

        if (str_starts_with($candidate, '/')) {
            return $origin . $candidate;
        }

        $path = (string) ($base['path'] ?? '/');
        $directory = rtrim(str_replace('\\', '/', dirname($path)), '/');
        $prefix = $directory === '' || $directory === '.' ? '' : $directory;

        return $origin . $prefix . '/' . ltrim($candidate, '/');
    }

    private function extractReadableText(string $html): string
    {
        $previous = libxml_use_internal_errors(true);

        $dom = new \DOMDocument();
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return '';
        }

        $xpath = new \DOMXPath($dom);

        foreach (['//script', '//style', '//noscript', '//svg', '//iframe', '//form', '//header', '//footer', '//nav'] as $query) {
            $nodes = $xpath->query($query);
            if (! $nodes) {
                continue;
            }

            foreach ($nodes as $node) {
                if ($node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }
        }

        $queries = [
            '//article//*[self::h2 or self::h3 or self::p or self::li]',
            '//*[contains(@class,"article") or contains(@class,"content") or contains(@id,"article") or contains(@id,"content")]//*[self::h2 or self::h3 or self::p or self::li]',
            '//main//*[self::h2 or self::h3 or self::p or self::li]',
            '//p',
        ];

        $best = '';
        foreach ($queries as $query) {
            $candidate = $this->gatherTextFromXPath($xpath, $query);
            if (mb_strlen($candidate) > mb_strlen($best)) {
                $best = $candidate;
            }

            if (mb_strlen($best) >= 1400) {
                break;
            }
        }

        return trim((string) Str::limit($best, 8000, '...'));
    }

    private function gatherTextFromXPath(\DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        if (! $nodes || $nodes->length === 0) {
            return '';
        }

        $parts = [];
        foreach ($nodes as $node) {
            $text = $this->cleanText((string) $node->textContent);
            if ($text === '') {
                continue;
            }

            $minLength = strtolower($node->nodeName) === 'li' ? 10 : 30;
            if (mb_strlen($text) < $minLength) {
                continue;
            }

            $parts[] = $text;
            if (count($parts) >= 120) {
                break;
            }
        }

        return trim(implode("\n\n", $parts));
    }

    private function cleanText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $withoutTags = strip_tags($decoded);
        $withoutTailMarker = preg_replace('/\s*\[\+\d+\s+chars\]\s*$/iu', '', $withoutTags) ?? $withoutTags;

        $normalized = str_replace(["\r\n", "\r"], "\n", $withoutTailMarker);
        $normalized = preg_replace('/[ \t]+/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\n{3,}/u', "\n\n", $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function detectCategory(string $text): string
    {
        $lower = mb_strtolower($text);

        if (str_contains($lower, 'diet') || str_contains($lower, 'nutrisi') || str_contains($lower, 'makanan')) {
            return 'Nutrisi';
        }
        if (str_contains($lower, 'olahraga') || str_contains($lower, 'aktivitas')) {
            return 'Olahraga';
        }
        if (str_contains($lower, 'gejala') || str_contains($lower, 'komplikasi') || str_contains($lower, 'insulin')) {
            return 'Informasi Medis';
        }

        return 'Tips Kesehatan';
    }

    private function isRelevant(array $article): bool
    {
        $keywords = [
            'diabetes',
            'diabet',
            'diet',
            'sehat',
            'olahraga',
            'gula darah',
            'gula',
        ];

        $title = mb_strtolower((string) ($article['title'] ?? ''));
        $description = mb_strtolower((string) ($article['description'] ?? ''));

        foreach ($keywords as $keyword) {
            if (str_contains($title, $keyword) || str_contains($description, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function offlineArticles(): array
    {
        return [
            [
                'id' => 'offline_1',
                'slug' => 'tips-kontrol-gula-darah-offline',
                'title' => '10 Tips Mengontrol Gula Darah untuk Penderita Diabetes',
                'summary' => 'Panduan praktis harian untuk menjaga stabilitas gula darah dan mencegah komplikasi.',
                'content' => 'Monitor gula darah rutin, konsumsi serat tinggi, batasi karbohidrat sederhana, olahraga teratur, jaga berat badan, kelola stres, tidur cukup, minum air cukup, minum obat sesuai anjuran, dan kontrol berkala ke dokter.',
                'category' => 'Tips Kesehatan',
                'source' => 'Offline',
                'url' => '',
                'image_url' => '',
                'published_at' => null,
                'is_offline' => true,
            ],
            [
                'id' => 'offline_2',
                'slug' => 'makanan-baik-dan-buruk-untuk-diabetes-offline',
                'title' => 'Makanan yang Baik dan Buruk untuk Penderita Diabetes',
                'summary' => 'Ringkasan makanan yang dianjurkan dan yang perlu dibatasi untuk kontrol gula darah.',
                'content' => 'Utamakan sayuran hijau, protein tanpa lemak, biji-bijian utuh, dan buah rendah gula. Batasi makanan manis, karbohidrat olahan, gorengan, serta minuman berpemanis.',
                'category' => 'Nutrisi',
                'source' => 'Offline',
                'url' => '',
                'image_url' => '',
                'published_at' => null,
                'is_offline' => true,
            ],
            [
                'id' => 'offline_3',
                'slug' => 'olahraga-aman-untuk-diabetes-offline',
                'title' => 'Olahraga yang Aman dan Efektif untuk Penderita Diabetes',
                'summary' => 'Pilihan aktivitas fisik dan cara aman berolahraga bagi pengguna dengan risiko diabetes.',
                'content' => 'Targetkan aerobik intensitas sedang 150 menit per minggu dan latihan kekuatan 2-3 kali seminggu. Pantau gula darah sebelum dan sesudah olahraga bila diperlukan.',
                'category' => 'Olahraga',
                'source' => 'Offline',
                'url' => '',
                'image_url' => '',
                'published_at' => null,
                'is_offline' => true,
            ],
        ];
    }
}
