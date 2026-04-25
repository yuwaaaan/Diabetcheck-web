<?php

namespace App\Http\Controllers;

use App\Services\HospitalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HospitalController extends Controller
{
    public function __construct(private readonly HospitalSearchService $hospitalSearch)
    {
    }

    public function index(Request $request): View
    {
        return view('hospitals.index');
    }

    public function nearby(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'integer', 'min:1000', 'max:50000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];
        $radius = (int) ($data['radius'] ?? 10000);
        $limit = (int) ($data['limit'] ?? 20);
        $query = isset($data['q']) ? trim((string) $data['q']) : null;

        try {
            $result = $this->hospitalSearch->searchNearbyDetailed(
                latitude: $lat,
                longitude: $lng,
                radius: $radius,
                limit: $limit,
                query: $query
            );

            return response()->json($result);
        } catch (\Throwable $exception) {
            return response()->json([
                'source' => 'mock',
                'message' => 'Data real-time sementara tidak tersedia. Menampilkan data cadangan.',
                'hospitals' => $this->hospitalSearch->fallbackMock($lat, $lng),
            ], 200);
        }
    }
}
