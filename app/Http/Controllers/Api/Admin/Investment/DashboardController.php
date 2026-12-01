<?php

namespace App\Http\Controllers\Api\Admin\Investment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Investment\DashboardRequest;
use App\Services\Investment\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function summary(DashboardRequest $request): JsonResponse
    {
        $filters = $request->validated();

        return response()->json([
            'data' => $this->dashboard->summary($filters, administrative: true),
            'meta' => $this->dashboard->metadata($filters, administrative: true),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function distributions(DashboardRequest $request): JsonResponse
    {
        $filters = $request->validated();

        return response()->json([
            'data' => $this->dashboard->distributions($filters, administrative: true),
            'meta' => $this->dashboard->metadata($filters, administrative: true),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function territories(DashboardRequest $request, string $territoryType): JsonResponse
    {
        $filters = $request->validated();
        $result = $this->dashboard->territories($territoryType, $filters, administrative: true);
        $metadata = $this->dashboard->metadata($filters, administrative: true) + [
            'territorial_scope' => $filters['territorial_scope'] ?? 'department',
        ];

        return JsonResource::collection($result['results'])
            ->additional(['unassigned' => $result['unassigned'], 'meta' => $metadata])
            ->response()->header('Cache-Control', 'no-store');
    }
}
