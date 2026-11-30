<?php

namespace App\Http\Controllers\Api\Admin\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Territory\TerritorialBoundaryImportRequest;
use App\Http\Resources\Territory\MapLayerResource;
use App\Services\Territory\TerritorialBoundaryFeatures;
use App\Services\Territory\TerritorialBoundaryImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TerritorialBoundaryImportController extends Controller
{
    public function __construct(private readonly TerritorialBoundaryImportService $imports) {}

    public function preview(TerritorialBoundaryImportRequest $request): JsonResponse
    {
        $report = $this->imports->preview($request->file('file'), $request->safe()->except('file'), $request->user('api'));

        return response()->json(['data' => $report])->header('Cache-Control', 'no-store');
    }

    public function store(TerritorialBoundaryImportRequest $request): JsonResponse
    {
        $layer = $this->imports->confirm($request->file('file'), $request->validated('token'), $request->user('api'));

        return (new MapLayerResource($layer))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $level, int $territory, TerritorialBoundaryFeatures $features): JsonResponse
    {
        $level = BoundaryLevel::from($level);
        abort_unless($request->user('api')->can(str_replace('.update', '.view', $level->permission())), 403);

        return response()->json($features->currentFeature($level, $territory), 200, ['Content-Type' => 'application/geo+json', 'Cache-Control' => 'no-store']);
    }
}
