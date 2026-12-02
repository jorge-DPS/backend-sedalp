<?php

namespace Database\Seeders\Municipal;

use App\Models\Municipal\MunicipalAuthority;
use App\Models\Municipal\MunicipalTerm;
use App\Models\Territory\Municipality;
use Database\Seeders\Territory\SimredTerritoryCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Muestra de autoridades de La Paz, gestión 2026–2031, para pruebas de SIMRED. */
class MunicipalAuthorities2026Seeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'development', 'testing', 'demo', 'staging'])) {
            $this->command?->warn('SIMRED: carga de autoridades de prueba omitida fuera de entornos de prueba.');

            return;
        }

        $rows = json_decode(file_get_contents(__DIR__.'/data/authorities-la-paz-2026.json'), true, 512, JSON_THROW_ON_ERROR);
        $provinceByMunicipality = [];
        foreach (SimredTerritoryCatalog::regions() as $provinces) {
            foreach ($provinces as $province => $municipalities) {
                foreach ($municipalities as $municipality) {
                    $provinceByMunicipality[$municipality] = $province;
                }
            }
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $provinceByMunicipality, &$created, &$skipped): void {
            if (DB::connection()->getDriverName() !== 'pgsql') {
                throw new RuntimeException('Esta carga requiere PostgreSQL.');
            }
            DB::statement('LOCK TABLE municipal_terms, municipal_authorities IN SHARE ROW EXCLUSIVE MODE');

            foreach ($rows as $row) {
                $name = $row['municipality'];
                $province = $provinceByMunicipality[$name] ?? throw new RuntimeException("Municipio ajeno al catálogo SIMRED: {$name}");
                $municipality = Municipality::query()
                    ->where('name', $name)
                    ->where('active', true)
                    ->whereHas('province', fn ($query) => $query->where('name', $province)->where('active', true))
                    ->sole();

                $term = MunicipalTerm::firstOrCreate([
                    'municipality_id' => $municipality->id,
                    'start_year' => 2026,
                    'end_year' => 2031,
                ]);

                $authorities = MunicipalAuthority::query()->where('municipality_id', $municipality->id);
                // No duplicar ni modificar una autoridad ya registrada en la misma gestión
                // o sin gestión asignada. No sustituir alcaldes vigentes existentes.
                $existing = (clone $authorities)
                    ->where('role', $row['role'])
                    ->whereRaw('LOWER(full_name) = LOWER(?)', [$row['full_name']])
                    ->where(fn ($query) => $query->where('municipal_term_id', $term->id)->orWhereNull('municipal_term_id'))
                    ->exists();
                $currentMayor = $row['role'] === 'mayor'
                    && (clone $authorities)->where('role', 'mayor')->where('is_current', true)->exists();

                if ($existing || $currentMayor) {
                    $skipped++;
                    $this->command?->warn("SIMRED: se conserva el registro existente de {$name} / {$row['full_name']}.");

                    continue;
                }

                $notes = implode(' ', array_filter([
                    'Datos de prueba; referencia pública consultada el 2026-12-01. No constituye padrón oficial actualizado.',
                    $row['source_date'] ? 'Fecha de fuente: '.$row['source_date'].'.' : null,
                    $row['notes'],
                ]));

                MunicipalAuthority::create([
                    'municipality_id' => $municipality->id,
                    'municipal_term_id' => $term->id,
                    'full_name' => $row['full_name'],
                    'role' => $row['role'],
                    'position_title' => null,
                    'photo_path' => null,
                    'term_start' => $row['term_start'],
                    'term_end' => null,
                    'is_current' => true,
                    'is_published' => true,
                    'source_reference' => $row['source_reference'],
                    'notes' => $notes,
                ]);
                $created++;
            }
        });

        $this->command?->info("SIMRED: autoridades de prueba creadas: {$created}; conservadas/omitidas: {$skipped}.");
    }
}
