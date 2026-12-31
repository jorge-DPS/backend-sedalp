<?php

namespace App\Services\Population;

use App\Models\Population\Census;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CensusAdministrationService
{
    private const GROUP_KEY = ['census_id', 'municipality_id', 'area', 'sex', 'age_from'];

    /**
     * Población por área y sexo, con los 20 grupos de edad. Sin municipio, suma el departamento.
     *
     * @return Collection<int, list<array{area: string, sex: string, population: int, by_age: list<int>}>> Por id de censo.
     */
    public function groups(?Census $census = null, ?Municipality $municipality = null): Collection
    {
        return CensusPopulation::query()->toBase()
            ->when($census, fn ($query) => $query->where('census_id', $census->id))
            ->when($municipality, fn ($query) => $query->where('municipality_id', $municipality->id))
            ->selectRaw('census_id, area, sex, age_from, SUM(population)::integer AS population')
            ->groupBy('census_id', 'area', 'sex', 'age_from')
            ->orderByDesc('area')->orderBy('sex')
            ->get()
            ->groupBy('census_id')
            ->map(fn (Collection $rows): array => $rows
                ->groupBy(fn (object $row): string => "{$row->area}|{$row->sex}")
                ->map(function (Collection $group): array {
                    $ages = $group->pluck('population', 'age_from');

                    return [
                        'area' => $group[0]->area,
                        'sex' => $group[0]->sex,
                        'population' => $ages->sum(),
                        'by_age' => array_map(fn (int $from): int => $ages->get($from, 0), range(0, 95, 5)),
                    ];
                })->values()->all());
    }

    /**
     * Todos los municipios, también los que no tienen población en el censo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function municipalities(Census $census): Collection
    {
        $previous = Census::query()->where('year', '<', $census->year)->orderByDesc('year')->first();
        $sum = fn (string $condition = ''): string => 'COALESCE(SUM(population) FILTER (WHERE census_id = ?'.$condition.'), 0)::integer';
        $totals = CensusPopulation::query()->toBase()
            ->whereIn('census_id', array_filter([$census->id, $previous?->id]))
            ->selectRaw(
                "municipality_id, {$sum()} AS population, {$sum(" AND area = 'urban'")} AS urban, {$sum(" AND sex = 'female'")} AS women, {$sum()} AS previous",
                [$census->id, $census->id, $census->id, $previous?->id],
            )
            ->groupBy('municipality_id')
            ->get()->keyBy('municipality_id');

        return Municipality::withTrashed()
            ->with(['region', 'province'])
            ->where(fn (Builder $query): Builder => $query->whereNull('deleted_at')->orWhereIn('id', $totals->keys()))
            ->orderBy('name')->orderBy('id')
            ->get()
            ->map(function (Municipality $municipality) use ($totals, $previous): array {
                $total = $totals->get($municipality->id);
                $population = $total->population ?? 0;

                return [
                    'id' => $municipality->id,
                    'name' => $municipality->name,
                    'official_code' => $municipality->official_code,
                    'region' => $municipality->region?->only(['id', 'name', 'color']),
                    'province' => $municipality->province?->only(['id', 'name']),
                    'population' => $population,
                    'urban' => $total->urban ?? 0,
                    'rural' => $population - ($total->urban ?? 0),
                    'women' => $total->women ?? 0,
                    'men' => $population - ($total->women ?? 0),
                    'previous_population' => $previous === null ? null : ($total->previous ?? 0),
                ];
            });
    }

    /**
     * Reemplaza los 20 grupos de edad de cada municipio, área y sexo. Una edad sin personas no se guarda.
     *
     * @param  list<array{municipality_id: int, area: string, sex: string, by_age: list<int>}>  $groups
     */
    public function replace(Census $census, array $groups): void
    {
        DB::transaction(function () use ($census, $groups): void {
            $rows = [];

            foreach ($groups as $group) {
                $key = ['census_id' => $census->id, 'municipality_id' => $group['municipality_id'], 'area' => $group['area'], 'sex' => $group['sex']];
                $empty = [];

                foreach ($group['by_age'] as $position => $population) {
                    if ($population === 0) {
                        $empty[] = $position * 5;
                    } else {
                        $rows[] = [...$key, 'age_from' => $position * 5, 'population' => $population];
                    }
                }

                CensusPopulation::query()->where($key)->whereIn('age_from', $empty)->delete();
            }

            foreach (array_chunk($rows, 1000) as $chunk) {
                CensusPopulation::upsert($chunk, self::GROUP_KEY, ['population']);
            }
        });
    }

    /**
     * @param  list<array{municipality_id: int, area: string, sex: string, by_age: list<int>}>  $groups
     * @return array{total: int, created: int, updated: int, population: int}
     */
    public function summary(Census $census, array $groups): array
    {
        $existing = $census->populations()->toBase()->distinct()->get(['municipality_id', 'area', 'sex'])
            ->mapWithKeys(fn (object $row): array => ["{$row->municipality_id}|{$row->area}|{$row->sex}" => true]);
        $updated = count(array_filter($groups, fn (array $group): bool => $existing->has("{$group['municipality_id']}|{$group['area']}|{$group['sex']}")));

        return [
            'total' => count($groups),
            'created' => count($groups) - $updated,
            'updated' => $updated,
            'population' => array_sum(array_map(fn (array $group): int => array_sum($group['by_age']), $groups)),
        ];
    }
}
