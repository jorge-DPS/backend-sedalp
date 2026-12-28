<?php

namespace Database\Seeders\Territory;

use App\Models\Territory\Municipality;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Completa el código INE de los 87 municipios. Nunca reemplaza un código distinto ya registrado. */
class MunicipalityOfficialCodeSeeder extends Seeder
{
    public function run(): void
    {
        $codes = json_decode(file_get_contents(__DIR__.'/data/ine-municipality-codes.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($codes): void {
            $municipalities = Municipality::withTrashed()->get();

            foreach ($codes as $code => $name) {
                // El código manda: un municipio renombrado desde el panel sigue siendo el mismo.
                $municipality = $municipalities->first(fn (Municipality $municipality): bool => $municipality->official_code === $code)
                    ?? SimredCatalogMatch::one($municipalities, [$name])
                    ?? throw new RuntimeException("Primero ejecute TerritoryCatalogSeeder. Municipio ausente: {$name}");

                if ($municipality->official_code !== null && $municipality->official_code !== $code) {
                    throw new RuntimeException("{$name} ya tiene el código {$municipality->official_code}, distinto del código INE {$code}. No se modificó.");
                }

                $municipality->update(['official_code' => $code]);
            }
        });

        $this->command?->info('SIMRED: código INE completado en '.count($codes).' municipios.');
    }
}
