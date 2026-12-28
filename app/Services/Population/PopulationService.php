<?php

namespace App\Services\Population;

use App\Enums\Population\CensusArea;
use App\Models\Population\Census;
use App\Models\Population\CensusPopulation;
use Illuminate\Support\Collection;

class PopulationService
{
    /**
     * Resumen departamental. Todas las cifras se obtienen sumando los municipios.
     *
     * @return array{censuses: list<array<string, mixed>>, regions: list<array<string, mixed>>}
     */
    public function department(): array
    {
        $censuses = Census::query()->orderBy('year')->get();
        $rows = $this->rows();
        $latest = $censuses->last();
        $previous = $censuses->slice(-2, 1)->first();

        return [
            'censuses' => $censuses->values()->map(fn (Census $census, int $index): array => [
                'year' => $census->year,
                'reference_date' => $census->reference_date->toDateString(),
                'source' => $census->source,
                ...$this->indicators(
                    $rows->where('census_id', $census->id),
                    $index === 0 ? null : $rows->where('census_id', $censuses[$index - 1]->id),
                ),
                'age_groups' => $this->ageGroups($rows->where('census_id', $census->id)),
            ])->all(),
            'regions' => $latest === null ? [] : $this->regions(
                $rows->where('census_id', $latest->id),
                $latest->is($previous) ? null : $rows->where('census_id', $previous->id),
            ),
        ];
    }

    /** @return array{notes: array{areas: string, area_changes: string}} */
    public function metadata(): array
    {
        return ['notes' => [
            'areas' => 'El INE considera área urbana a los centros poblados con 2.000 habitantes o más, y área rural al resto.',
            'area_changes' => 'Los cambios entre censos pueden deberse a localidades que cruzan ese límite o a personas censadas fuera de su residencia habitual. No indican por sí solos que la población se haya trasladado al área rural.',
        ]];
    }

    /** @return Collection<int, object{census_id: int, region_id: int, region_name: string, area: string, age_group: string, population: int}> */
    private function rows(): Collection
    {
        return CensusPopulation::query()->toBase()
            ->join('municipalities', 'municipalities.id', '=', 'census_populations.municipality_id')
            ->join('regions', 'regions.id', '=', 'municipalities.region_id')
            ->selectRaw(<<<'SQL'
                census_populations.census_id, regions.id AS region_id, regions.name AS region_name, census_populations.area,
                CASE WHEN age_from < 15 THEN '0-14' WHEN age_from < 65 THEN '15-64' ELSE '65+' END AS age_group,
                SUM(population)::integer AS population
                SQL)
            ->groupByRaw('1, 2, 3, 4, 5')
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

        return array_map(fn (string $group): array => [
            'group' => $group,
            ...$this->part($rows->where('age_group', $group)->sum('population'), $population),
        ], ['0-14', '15-64', '65+']);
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

    /** @return array{population: int, percentage: float|null} */
    private function part(int $population, int $total): array
    {
        return ['population' => $population, 'percentage' => $this->percentage($population, $total)];
    }

    private function percentage(int $part, int $total): ?float
    {
        return $total === 0 ? null : round($part * 100 / $total, 2);
    }
}
