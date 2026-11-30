<?php

namespace App\Services\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\MapLayer;
use App\Models\Territory\Region;
use App\Models\Territory\RegionBoundary;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TerritorialBoundaryFeatures
{
    /** @return list<array<string, mixed>> */
    public function published(BoundaryLevel $level, ?MapLayer $layer = null): array
    {
        $managed = $this->managedRows($level, published: true);
        if ($layer !== null) {
            $managed->where('layers.id', $layer->id);
        }
        if ($level === BoundaryLevel::REGION && $layer?->boundary_level === null) {
            $legacy = DB::table('map_layers as layers')
                ->join('map_layer_versions as versions', 'versions.id', '=', 'layers.published_version_id')
                ->join('map_features as features', 'features.map_layer_version_id', '=', 'versions.id')
                ->join('regions as catalog', 'catalog.id', '=', 'layers.region_id')
                ->where('layers.kind', 'boundary')->whereNull('layers.boundary_level')->whereNull('catalog.deleted_at');
            if ($layer !== null) {
                $legacy->where('layers.id', $layer->id);
            }
            $legacy = $this->selectFields($legacy, $level);
            $managed = $layer === null ? $managed->unionAll($legacy) : $legacy;
        }

        return DB::query()->fromSub($managed, 'boundaries')->orderBy('layer_id')->orderBy('position')->get()
            ->map(fn (object $row): array => $this->feature($row, $level))->all();
    }

    /** @return list<array<string, mixed>> */
    public function versionFeatures(BoundaryLevel $level, int $versionId): array
    {
        return $this->managedRows($level, versionId: $versionId)
            ->addSelect('features.properties as source_properties')
            ->orderBy('features.position')->get()
            ->map(fn (object $row): array => $this->feature($row, $level))->all();
    }

    /** @return array<string, mixed> */
    public function currentFeature(BoundaryLevel $level, int $territoryId): array
    {
        $row = $this->managedRows($level)->where('catalog.id', $territoryId)->first();
        abort_if($row === null, 404);

        return $this->feature($row, $level);
    }

    /** @return Collection<int, RegionBoundary> */
    public function currentRegionalBoundaries(?int $regionId = null): Collection
    {
        $rows = $this->managedRows(BoundaryLevel::REGION)
            ->when($regionId !== null, fn (Builder $query): Builder => $query->where('catalog.id', $regionId))
            ->get();

        return new Collection($rows->map(function (object $row): RegionBoundary {
            $region = (new Region)->forceFill(['id' => $row->territory_id, 'name' => $row->name, 'code' => $row->code, 'color' => $row->color]);

            return (new RegionBoundary)->setRawAttributes([
                'id' => $row->id,
                'region_id' => $row->territory_id,
                'updated_at' => $row->updated_at,
                'geometry' => $row->geometry,
            ])->setRelation('region', $region);
        })->all());
    }

    public function hasManagedRegion(int $regionId): bool
    {
        return $this->managedRows(BoundaryLevel::REGION)->where('catalog.id', $regionId)->exists();
    }

    private function managedRows(BoundaryLevel $level, bool $published = false, ?int $versionId = null): Builder
    {
        $catalog = (new ($level->model()))->getTable();
        $query = DB::table('map_features as features')
            ->join('map_layer_versions as versions', 'versions.id', '=', 'features.map_layer_version_id')
            ->join('map_layers as layers', 'layers.id', '=', 'versions.map_layer_id')
            ->join($catalog.' as catalog', 'catalog.id', '=', 'features.'.$level->foreignKey())
            ->where('layers.boundary_level', $level->value)
            ->when($versionId === null, fn (Builder $rows): Builder => $rows->whereNull('catalog.deleted_at'));

        if ($versionId !== null) {
            $query->where('versions.id', $versionId);
        } elseif ($published) {
            $query->whereColumn('layers.published_version_id', 'versions.id')->where('catalog.active', true);
        } else {
            $query->whereNotExists(DB::table('map_layer_versions as newer')->selectRaw('1')
                ->whereColumn('newer.map_layer_id', 'layers.id')->whereColumn('newer.number', '>', 'versions.number'));
        }

        if ($level === BoundaryLevel::MUNICIPALITY) {
            $query->leftJoin('regions as regions', 'regions.id', '=', 'catalog.region_id')
                ->leftJoin('provinces as provinces', 'provinces.id', '=', 'catalog.province_id');
            if ($published) {
                $query->whereNull('regions.deleted_at')->where('regions.active', true)
                    ->whereNull('provinces.deleted_at')->where('provinces.active', true);
            }
        }

        return $this->selectFields($query, $level);
    }

    private function selectFields(Builder $query, BoundaryLevel $level): Builder
    {
        $query->select('features.id', 'features.position', 'layers.id as layer_id', 'layers.category',
            'catalog.id as territory_id', 'catalog.name', 'catalog.color', 'versions.updated_at')
            ->addSelect($level === BoundaryLevel::MUNICIPALITY ? 'catalog.official_code as code' : 'catalog.code')
            ->selectRaw('ST_AsGeoJSON(features.geom, 15, 0) AS geometry');

        if ($level === BoundaryLevel::MUNICIPALITY) {
            $query->addSelect('catalog.province_id', 'provinces.name as province_name', 'catalog.region_id', 'regions.name as region_name');
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function feature(object $row, BoundaryLevel $level): array
    {
        $territory = (new ($level->model()))->forceFill(['id' => $row->territory_id, 'color' => $row->color]);
        $properties = [
            $level->foreignKey() => $row->territory_id,
            'name' => $row->name,
            'color' => $territory->color,
            'layer_id' => $row->layer_id,
            'category' => $row->category,
        ];

        if ($level === BoundaryLevel::MUNICIPALITY) {
            $properties += [
                'official_code' => $row->code,
                'province_id' => $row->province_id,
                'province_name' => $row->province_name,
                'region_id' => $row->region_id,
                'region_name' => $row->region_name,
            ];
        } else {
            $properties['code'] = $row->code;
        }

        if (isset($row->source_properties)) {
            $source = (object) json_decode($row->source_properties, false, 128, JSON_THROW_ON_ERROR);
            $properties += ['source_properties' => $source] + (array) $source;
        }

        return ['type' => 'Feature', 'id' => $row->id, 'properties' => $properties, 'geometry' => json_decode($row->geometry, true, 128, JSON_THROW_ON_ERROR)];
    }
}
