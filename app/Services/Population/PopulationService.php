<?php

namespace App\Services\Population;

use App\Enums\Population\CensusArea;
use App\Enums\Population\CensusSex;
use App\Models\Population\Census;
use App\Models\Population\CensusPopulation;
use Illuminate\Support\Collection;

class PopulationService
{
    /**
     * Resumen departamental. Todas las cifras se obtienen sumando los municipios.
     *
     * @return array{censuses: list<array<string, mixed>>, regions: list<array<string, mixed>>, municipalities: list<array<string, mixed>>}
     */
    public function department(): array
    {
        $censuses = Census::query()->orderBy('year')->get();
        $rows = $this->rows()->groupBy('census_id');
        $latest = $censuses->last();
        $previous = $censuses->slice(-2, 1)->first();

        return [
            'censuses' => $censuses->values()->map(function (Census $census, int $index) use ($censuses, $rows): array {
                $censusRows = $rows->get($census->id, collect());
                $previousRows = $index === 0 ? null : $rows->get($censuses[$index - 1]->id, collect());

                return [
                    'year' => $census->year,
                    'reference_date' => $census->reference_date->toDateString(),
                    'source' => $census->source,
                    ...$this->indicators($censusRows, $previousRows),
                    'age_groups' => $this->ageGroups($censusRows),
                    ...$this->profile($censusRows, $previousRows),
                ];
            })->all(),
            'regions' => $latest === null ? [] : $this->regions(
                $rows->get($latest->id, collect()),
                $latest->is($previous) ? null : $rows->get($previous->id, collect()),
            ),
            'municipalities' => $this->municipalities($censuses),
        ];
    }

    /**
     * Habitantes por área, sexo y grupo de edad de cada municipio en cada censo. Las 20 posiciones van de 0-4 a 95+; un grupo sin filas tiene 0 personas.
     *
     * @return list<array{id: int, official_code: string|null, censuses: list<array{year: int, urban: array{men: list<int>, women: list<int>}, rural: array{men: list<int>, women: list<int>}}>}>
     */
    public function municipalAges(): array
    {
        $empty = array_fill(0, 20, 0);
        $years = Census::query()->orderBy('year')->pluck('year', 'id')
            ->map(fn (int $year): array => ['year' => $year, 'urban' => ['men' => $empty, 'women' => $empty], 'rural' => ['men' => $empty, 'women' => $empty]])
            ->all();

        return CensusPopulation::query()->toBase()
            ->join('municipalities', 'municipalities.id', '=', 'census_populations.municipality_id')
            ->orderBy('municipalities.name')->orderBy('municipalities.id')
            ->get(['municipalities.id', 'municipalities.official_code', 'census_id', 'area', 'sex', 'age_from', 'population'])
            ->groupBy('id')
            ->map(function (Collection $rows, int $id) use ($years): array {
                foreach ($rows as $row) {
                    $years[$row->census_id][$row->area][$row->sex === CensusSex::MALE->value ? 'men' : 'women'][intdiv($row->age_from, 5)] += $row->population;
                }

                return ['id' => $id, 'official_code' => $rows->first()->official_code, 'censuses' => array_values($years)];
            })->values()->all();
    }

    /** @return array{notes: array{areas: string, area_changes: string}} */
    public function metadata(): array
    {
        return ['notes' => [
            'areas' => 'El INE considera área urbana a los centros poblados con 2.000 habitantes o más, y área rural al resto.',
            'area_changes' => 'Los cambios entre censos pueden deberse a localidades que cruzan ese límite o a personas censadas fuera de su residencia habitual. No indican por sí solos que la población se haya trasladado al área rural.',
        ]];
    }

    /** @return Collection<int, object{census_id: int, region_id: int, region_name: string, area: string, sex: string, age_from: int, population: int}> */
    private function rows(): Collection
    {
        return CensusPopulation::query()->toBase()
            ->join('municipalities', 'municipalities.id', '=', 'census_populations.municipality_id')
            ->join('regions', 'regions.id', '=', 'municipalities.region_id')
            ->selectRaw(<<<'SQL'
                census_populations.census_id, regions.id AS region_id, regions.name AS region_name, census_populations.area,
                census_populations.sex, census_populations.age_from, SUM(population)::integer AS population
                SQL)
            ->groupByRaw('1, 2, 3, 4, 5, 6')
            ->get();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  Collection<int, object>|null  $previousRows
     * @return array{population: int, growth: array{absolute: int, percentage: float|null}|null, areas: array<string, array{population: int, percentage: float|null}>}
     */
    private function indicators(Collection $rows, ?Collection $previousRows): array
    {
        $population = $rows->sum('population');
        $previous = $previousRows?->sum('population');

        return [
            'population' => $population,
            'growth' => $previous === null ? null : [
                'absolute' => $population - $previous,
                'percentage' => $this->percentage($population - $previous, $previous),
            ],
            'areas' => collect([CensusArea::URBAN, CensusArea::RURAL])->mapWithKeys(fn (CensusArea $area): array => [
                $area->value => $this->part($rows->where('area', $area->value)->sum('population'), $population),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{group: string, population: int, percentage: float|null}>
     */
    private function ageGroups(Collection $rows): array
    {
        $population = $rows->sum('population');

        return array_map(fn (array $group): array => [
            'group' => $group[0],
            ...$this->part($this->aged($rows, $group[1], $group[2]), $population),
        ], [['0-14', 0, 14], ['15-64', 15, 64], ['65+', 65, null]]);
    }

    /**
     * Datos de las gráficas de la pestaña «Departamental» del análisis de crecimiento poblacional.
     *
     * @param  Collection<int, object>  $rows
     * @param  Collection<int, object>|null  $previousRows
     * @return array{urban_per_rural: float|null, profile: array<string, array<string, int|float|null>>, age_pyramid: list<array<string, mixed>>}
     */
    private function profile(Collection $rows, ?Collection $previousRows): array
    {
        $byArea = fn (Collection $rows): array => [
            'total' => $rows,
            'urban' => $rows->where('area', CensusArea::URBAN->value),
            'rural' => $rows->where('area', CensusArea::RURAL->value),
        ];
        $areas = $byArea($rows);
        $previousAreas = $previousRows === null ? null : $byArea($previousRows);

        return [
            'urban_per_rural' => $this->ratio($areas['urban']->sum('population'), $areas['rural']->sum('population')),
            'profile' => collect($areas)->map(fn (Collection $rows, string $area): array => $this->areaProfile($rows, $previousAreas[$area] ?? null))->all(),
            'age_pyramid' => $this->agePyramid($rows),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  Collection<int, object>|null  $previousRows
     * @return array<string, int|float|null>
     */
    private function areaProfile(Collection $rows, ?Collection $previousRows): array
    {
        $population = $rows->sum('population');
        $men = $rows->where('sex', CensusSex::MALE->value)->sum('population');
        $women = $rows->where('sex', CensusSex::FEMALE->value)->sum('population');
        $aged60 = $this->aged($rows, 60);

        return [
            'population' => $population,
            'added_since_previous_census' => $previousRows === null ? null : $population - $previousRows->sum('population'),
            'men' => $men,
            'women' => $women,
            'women_percentage' => $this->percentage($women, $population),
            'women_per_100_men' => $this->percentage($women, $men),
            'aged_0_4' => $this->aged($rows, 0, 4),
            'aged_60_plus' => $aged60,
            'aged_60_plus_percentage' => $this->percentage($aged60, $population),
            'aged_15_64_per_aged_65_plus' => $this->ratio($this->aged($rows, 15, 64), $this->aged($rows, 65)),
            'aged_15_19_per_100_aged_60_64' => $this->percentage($this->aged($rows, 15, 19), $this->aged($rows, 60, 64)),
        ];
    }

    /**
     * Porcentajes sobre la población total, como en una pirámide de edades.
     *
     * @param  Collection<int, object>  $rows
     * @return list<array{group: string, men: array{population: int, percentage: float|null}, women: array{population: int, percentage: float|null}}>
     */
    private function agePyramid(Collection $rows): array
    {
        $population = $rows->sum('population');
        $groups = $rows->groupBy(fn (object $row): string => $row->sex.$row->age_from)->map->sum('population');
        $part = fn (int $from, CensusSex $sex): array => $this->part($groups->get($sex->value.$from, 0), $population);

        return array_map(fn (int $from): array => [
            'group' => $from === 95 ? '95+' : $from.'-'.($from + 4),
            'men' => $part($from, CensusSex::MALE),
            'women' => $part($from, CensusSex::FEMALE),
        ], range(0, 95, 5));
    }

    /** @param  Collection<int, object>  $rows */
    private function aged(Collection $rows, int $from, ?int $to = null): int
    {
        return $rows->whereBetween('age_from', [$from, $to ?? PHP_INT_MAX])->sum('population');
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  Collection<int, object>|null  $previousRows
     * @return list<array<string, mixed>>
     */
    private function regions(Collection $rows, ?Collection $previousRows): array
    {
        $department = $rows->sum('population');

        return $rows->groupBy('region_id')->map(function (Collection $regionRows, int $regionId) use ($department, $previousRows): array {
            $indicators = $this->indicators($regionRows, $previousRows?->where('region_id', $regionId));

            return [
                'id' => $regionId,
                'name' => $regionRows->first()->region_name,
                'department_percentage' => $this->percentage($indicators['population'], $department),
                ...$indicators,
            ];
        })->sortByDesc('population')->values()->all();
    }

    /**
     * Población urbana y rural de cada municipio en cada censo. Un área sin filas tiene 0 personas.
     *
     * @param  Collection<int, Census>  $censuses
     * @return list<array{id: int, name: string, region_id: int, censuses: list<array{year: int, population: int, urban: int, rural: int}>}>
     */
    private function municipalities(Collection $censuses): array
    {
        return CensusPopulation::query()->toBase()
            ->join('municipalities', 'municipalities.id', '=', 'census_populations.municipality_id')
            ->selectRaw(<<<'SQL'
                municipalities.id, municipalities.name, municipalities.region_id, census_populations.census_id,
                census_populations.area, SUM(population)::integer AS population
                SQL)
            ->groupByRaw('1, 2, 3, 4, 5')
            ->orderBy('municipalities.name')
            ->get()
            ->groupBy('id')
            ->map(fn (Collection $rows, int $id): array => [
                'id' => $id,
                'name' => $rows->first()->name,
                'region_id' => $rows->first()->region_id,
                'censuses' => $censuses->values()->map(function (Census $census) use ($rows): array {
                    $censusRows = $rows->where('census_id', $census->id);

                    return [
                        'year' => $census->year,
                        'population' => $censusRows->sum('population'),
                        'urban' => $censusRows->where('area', CensusArea::URBAN->value)->sum('population'),
                        'rural' => $censusRows->where('area', CensusArea::RURAL->value)->sum('population'),
                    ];
                })->all(),
            ])->values()->all();
    }

    /** @return array{population: int, percentage: float|null} */
    private function part(int $population, int $total): array
    {
        return ['population' => $population, 'percentage' => $this->percentage($population, $total)];
    }

    private function ratio(int $part, int $total): ?float
    {
        return $total === 0 ? null : round($part / $total, 2);
    }

    private function percentage(int $part, int $total): ?float
    {
        return $total === 0 ? null : round($part * 100 / $total, 2);
    }
}
