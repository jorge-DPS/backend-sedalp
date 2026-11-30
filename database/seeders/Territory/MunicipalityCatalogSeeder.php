<?php

namespace Database\Seeders\Territory;

use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MunicipalityCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $regions = Region::query()->get()->keyBy('name');
        $provinces = Province::query()->get()->keyBy('name');
        $existing = Municipality::withTrashed()->get();
        $provisionalYungas = app()->environment(['local', 'development', 'demo', 'staging', 'testing'])
            && config('maps.cajuata_provisional_yungas') === true;
        $yungas = $regions->get('REGIÓN YUNGAS') ?? throw new RuntimeException('Primero ejecute RegionCatalogSeeder. Región ausente: REGIÓN YUNGAS');
        $total = 0;

        foreach (SimredTerritoryCatalog::regions() as $regionName => $provinceGroups) {
            $region = $regions->get($regionName);

            if ($region === null) {
                throw new RuntimeException("Primero ejecute RegionCatalogSeeder. Región ausente: {$regionName}");
            }

            foreach ($provinceGroups as $provinceName => $municipalities) {
                $province = $provinces->get($provinceName);

                if ($province === null) {
                    throw new RuntimeException("Primero ejecute ProvinceCatalogSeeder. Provincia ausente: {$provinceName}");
                }

                foreach ($municipalities as $name) {
                    $isCajuata = $name === 'Cajuata';
                    $targetRegion = $isCajuata && $provisionalYungas ? $yungas : $region;
                    $previousRegion = $isCajuata ? ($provisionalYungas ? $region : $yungas) : null;
                    $municipality = SimredCatalogMatch::one($existing, [$name]);

                    if ($municipality === null) {
                        // Se crea directamente porque MunicipalityService::create() fijaría
                        // «hoy» como inicio histórico, fecha no acreditada por el DOCX.
                        $municipality = Municipality::create([
                            'name' => $name,
                            'province_id' => $province->id,
                            'region_id' => $targetRegion->id,
                            'active' => true,
                        ]);
                        $existing->push($municipality);
                    } elseif ($isCajuata || $name === 'Copacabana') {
                        DB::transaction(fn () => $this->reconcile(
                            Municipality::query()->lockForUpdate()->findOrFail($municipality->id),
                            $name,
                            $targetRegion->id,
                            $province->id,
                            previousRegionId: $previousRegion?->id,
                            previousProvinceId: $name === 'Copacabana' ? $provinces->get('LOS ANDES')?->id : null,
                        ));
                    } else {
                        $this->reconcile($municipality, $name, $targetRegion->id, $province->id);
                    }

                    $total++;
                }
            }
        }

        $this->command?->info("SIMRED: {$total} municipios procesados sin inventar fecha de incorporación.");
    }

    private function reconcile(
        Municipality $municipality,
        string $name,
        int $regionId,
        int $provinceId,
        ?int $previousRegionId = null,
        ?int $previousProvinceId = null,
    ): void {
        if (! in_array((int) $municipality->province_id, [$provinceId, $previousProvinceId], true)
            || ! in_array((int) $municipality->region_id, [$regionId, $previousRegionId], true)) {
            throw new RuntimeException(
                "Asignación ya existente incompatible con el catálogo para {$name}. "
                .'No se alteraron región, provincia ni historial.'
            );
        }

        if ($previousRegionId !== null && (int) $municipality->region_id !== $regionId && $municipality->regionMemberships()->exists()) {
            $this->command?->warn('SIMRED: Cajuata tiene historial regional. Se conserva su asignación y el cambio de región requiere revisión.');

            return;
        }

        if ($municipality->regionMemberships()->whereNull('valid_to')->where('region_id', '!=', $regionId)->exists()) {
            throw new RuntimeException("Historial regional desincronizado para {$name}.");
        }

        $municipality->fill(['name' => $name, 'region_id' => $regionId, 'province_id' => $provinceId]);
        if ($municipality->isDirty()) {
            $municipality->save();
        }
    }
}
