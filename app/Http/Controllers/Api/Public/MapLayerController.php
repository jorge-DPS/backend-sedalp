<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Territory\PublicMapLayerRequest;
use App\Http\Resources\Territory\PublicMapLayerResource;
use App\Models\Territory\MapFeature;
use App\Models\Territory\MapLayer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class MapLayerController extends Controller
{
    public function index(PublicMapLayerRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $layers = MapLayer::query()->publiclyVisible()->with(['region', 'publishedVersion'])
            ->when(filled($filters['search'] ?? null), fn (Builder $query): Builder => $query->whereLike('name', '%'.$filters['search'].'%'))
            ->when(filled($filters['category'] ?? null), fn (Builder $query): Builder => $query->where('category', $filters['category']))
            ->when(filled($filters['region_id'] ?? null), fn (Builder $query): Builder => $query->where('region_id', $filters['region_id']))
            ->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 15)->withQueryString();

        return PublicMapLayerResource::collection($layers)->response()->header('Cache-Control', 'no-store');
    }

    public function show(int $mapLayer): JsonResponse
    {
        $layer = MapLayer::query()->publiclyVisible()->with(['region', 'publishedVersion'])->findOrFail($mapLayer);

        return (new PublicMapLayerResource($layer))->response()->header('Cache-Control', 'no-store');
    }

    public function geoJson(int $mapLayer): JsonResponse
    {
        $layer = MapLayer::query()->publiclyVisible()->findOrFail($mapLayer);

        return $this->geometryResponse($this->features($layer));
    }

    public function boundaries(): JsonResponse
    {
        $layers = MapLayer::query()->publiclyVisible()->where('kind', 'boundary')
            ->select(['id', 'published_version_id', 'name', 'category', 'region_id']);
        $rows = MapFeature::query()
            ->joinSub($layers, 'layers', 'layers.published_version_id', '=', 'map_features.map_layer_version_id')
            ->select(['map_features.id', 'layers.id as layer_id', 'layers.name', 'layers.category', 'layers.region_id'])
            ->selectRaw('ST_AsGeoJSON(map_features.geom, 15, 0) AS geometry')
            ->orderBy('layers.id')->orderBy('map_features.position')->cursor();

        $features = [];
        foreach ($rows as $feature) {
            $features[] = $this->featurePayload($feature, $feature->only(['layer_id', 'name', 'category', 'region_id']));
        }

        return $this->geometryResponse($features);
    }

    /** @return list<array<string, mixed>> */
    private function features(MapLayer $layer): array
    {
        $properties = [
            'layer_id' => $layer->id, 'name' => $layer->name,
            'category' => $layer->category, 'region_id' => $layer->region_id,
        ];

        return MapFeature::query()->where('map_layer_version_id', $layer->published_version_id)
            ->select(['id', 'position'])->selectRaw('ST_AsGeoJSON(geom, 15, 0) AS geometry')
            ->orderBy('position')->get()->map(fn (MapFeature $feature): array => $this->featurePayload($feature, $properties))->all();
    }

    /** @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    private function featurePayload(MapFeature $feature, array $properties): array
    {
        return [
            'type' => 'Feature',
            'id' => $feature->id,
            'properties' => $properties,
            'geometry' => $feature->geometry,
        ];
    }

    /** @param list<array<string, mixed>> $features */
    private function geometryResponse(array $features): JsonResponse
    {
        return response()->json(['type' => 'FeatureCollection', 'features' => $features], 200,
            ['Content-Type' => 'application/geo+json', 'Cache-Control' => 'no-store']);
    }
}
