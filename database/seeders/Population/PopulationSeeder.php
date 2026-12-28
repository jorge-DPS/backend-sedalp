<?php

namespace Database\Seeders\Population;

use App\Models\Population\Census;
use App\Models\Population\CensusMedianAge;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use Database\Seeders\Territory\MunicipalityOfficialCodeSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Población de los censos 2001, 2012 y 2024 por municipio, cotejada con los tabulados definitivos del INE. */
class PopulationSeeder extends Seeder
{
    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call(MunicipalityOfficialCodeSeeder::class);

            $censuses = $this->read('censuses');
            foreach ($censuses as $census) {
                Census::updateOrCreate(['year' => $census['year']], [
                    'reference_date' => $census['reference_date'],
                    'source' => $census['source'],
                ]);
            }

            $censusIds = Census::query()->pluck('id', 'year');
            $municipalityIds = Municipality::query()->whereNotNull('official_code')->pluck('id', 'official_code');

            $populations = [];
            foreach ($this->read('populations') as $group) {
                foreach ($group['by_age'] as $position => $population) {
                    if ($population === 0) {
                        continue;
                    }

                    $populations[] = [
                        'census_id' => $censusIds[$group['year']],
                        'municipality_id' => $municipalityIds[$group['code']],
                        'area' => $group['area'],
                        'sex' => $group['sex'],
                        'age_from' => $position * 5,
                        'population' => $population,
                    ];
                }
            }
            foreach (array_chunk($populations, self::CHUNK_SIZE) as $rows) {
                CensusPopulation::upsert($rows, ['census_id', 'municipality_id', 'area', 'sex', 'age_from'], ['population']);
            }

            $medianAges = array_map(fn (array $row): array => [
                'census_id' => $censusIds[$row['year']],
                'municipality_id' => $municipalityIds[$row['code']],
                'area' => $row['area'],
                'sex' => $row['sex'],
                'median_age' => $row['median_age'],
            ], $this->read('median-ages'));
            foreach (array_chunk($medianAges, self::CHUNK_SIZE) as $rows) {
                CensusMedianAge::upsert($rows, ['census_id', 'municipality_id', 'area', 'sex'], ['median_age']);
            }

            foreach ($censuses as $census) {
                $loaded = (int) CensusPopulation::query()->where('census_id', $censusIds[$census['year']])->sum('population');

                if ($loaded !== $census['total_population']) {
                    throw new RuntimeException("Censo {$census['year']}: se cargaron {$loaded} personas y el INE publica {$census['total_population']}. No se guardó ningún cambio.");
                }
            }
        });

        $this->command?->info('SIMRED: población de los censos 2001, 2012 y 2024 cargada y verificada con el total del INE.');
    }

    /** @return list<array<string, mixed>> */
    private function read(string $file): array
    {
        return json_decode(file_get_contents(__DIR__."/data/{$file}.json"), true, 512, JSON_THROW_ON_ERROR);
    }
}
