<?php

namespace App\Services\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\MapLayer;
use App\Models\Territory\MapLayerVersion;
use App\Models\Territory\Region;
use Illuminate\Support\Facades\DB;

class MapPublicationService
{
    public function __construct(private readonly TerritorialBoundaryFeatures $territorialFeatures) {}

    /** @param array<string, mixed> $attributes */
    public function update(MapLayer $mapLayer, array $attributes, int $userId, bool $publish): MapLayer
    {
        return DB::transaction(function () use ($mapLayer, $attributes, $userId, $publish): MapLayer {
            $layer = MapLayer::query()->lockForUpdate()->findOrFail($mapLayer->id);
            $version = $layer->currentVersion()->firstOrFail();
            abort_unless($version->id === (int) $attributes['expected_version_id']
                && (int) $layer->published_version_id === (int) $attributes['expected_published_version_id'],
                409, 'La capa cambió. Cierre esta ventana y revise su estado antes de continuar.');

            if ($publish) {
                abort_unless($layer->region_id === null || Region::query()->whereKey($layer->region_id)->exists(),
                    422, 'La región asociada ya no está disponible.');
                abort_unless($version->features()->exists(), 422, 'La versión no contiene geometrías.');
                $this->prepareBoundaryPublication($layer, $version);
                $layer->category = $attributes['category'];
                $layer->published_version_id = $version->id;
                $layer->published_at = now();
                $layer->published_by = $userId;
            } else {
                $layer->published_version_id = null;
                $layer->published_at = null;
                $layer->published_by = null;
            }
            $layer->save();

            return $layer->load(['region', 'currentVersion', 'publishedVersion']);
        });
    }

    private function prepareBoundaryPublication(MapLayer $layer, MapLayerVersion $version): void
    {
        if ($layer->kind !== 'boundary') {
            return;
        }
        $level = $layer->boundary_level;
        if ($level === null) {
            abort_if($this->territorialFeatures->hasManagedRegion($layer->region_id), 409,
                'Este territorio ya tiene una delimitación versionada. Publíquela desde su capa territorial.');

            return;
        }

        $key = $level->foreignKey();
        $territories = $version->features()->reorder()->select($key);
        if ($level === BoundaryLevel::REGION) {
            $legacy = MapLayer::query()->where('kind', 'boundary')->whereNull('boundary_level')
                ->whereIn('region_id', $territories)->orderBy('id')->lockForUpdate()->get(['id', 'published_version_id']);
            MapLayer::query()->whereKey($legacy->whereNotNull('published_version_id')->modelKeys())
                ->update(['published_version_id' => null, 'published_at' => null, 'published_by' => null]);
        }

        $ids = $territories->pluck($key);
        $available = ($level->model())::query()->whereKey($ids)->orderBy('id')->sharedLock()->get(['id']);
        abort_unless($available->count() === $ids->count(), 422, 'La versión contiene territorios archivados. Actualice la delimitación.');
    }
}
