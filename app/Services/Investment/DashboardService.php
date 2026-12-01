<?php

namespace App\Services\Investment;

use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\Project;
use App\Models\Investment\ProjectBudget;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use App\Models\Territory\Municipality;
use App\Models\Territory\MunicipalityRegionMembership;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    private const DIMENSIONS = [
        'institutions' => ['institution_id', Institution::class],
        'sectors' => ['sector_id', Sector::class],
        'strategic_axes' => ['strategic_axis_id', StrategicAxis::class],
        'intervention_types' => ['intervention_type_id', InterventionType::class],
        'project_statuses' => ['project_status_id', ProjectStatus::class],
    ];

    public function __construct(private readonly ProjectService $projects) {}

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters, bool $administrative = false): array
    {
        $row = DB::query()->fromSub($this->data($filters, $administrative), 'selected_projects')
            ->selectRaw($this->aggregateSql($administrative))->first();

        return $this->metrics($row, isset($filters['fiscal_year']) ? (int) $filters['fiscal_year'] : null, $administrative);
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function distributions(array $filters, bool $administrative = false): array
    {
        $result = [];
        $totals = $administrative ? $this->summary($filters, administrative: true) : [];
        $data = $this->data($filters, $administrative);
        $aggregates = $this->aggregateSql($administrative);
        $year = isset($filters['fiscal_year']) ? (int) $filters['fiscal_year'] : null;

        foreach (self::DIMENSIONS as $name => [$field, $model]) {
            $query = DB::query()->fromSub(clone $data, 'selected_projects')
                ->select('selected_projects.'.$field.' as category_id')->selectRaw($aggregates)
                ->groupBy('selected_projects.'.$field)->orderBy('category_id');
            if ($administrative && $name === 'strategic_axes') {
                $query->where('institution_code', 'GADLP');
            } elseif ($administrative && $name === 'intervention_types') {
                $query->where('institution_code', 'ABC');
            }
            $rows = $query->get();
            $labels = $model::withTrashed()->whereKey($rows->pluck('category_id')->filter()->all())->get()->keyBy('id');
            $result[$name] = $rows->map(function (object $row) use ($labels, $year, $administrative, $name, $totals): array {
                $label = $labels->get($row->category_id);

                $item = [
                    'category' => [
                        'id' => $row->category_id === null ? null : (int) $row->category_id,
                        'name' => $label?->name ?? 'Sin clasificación',
                        'code' => $label?->getAttribute('code'),
                        'traffic_light' => $label?->getAttribute('traffic_light'),
                    ],
                    'metrics' => $this->metrics($row, $year, $administrative),
                ];

                if ($administrative && $name === 'strategic_axes') {
                    $item['participation_percentage'] = $this->percentage(
                        $item['metrics']['annual_budget']['known_amount_bob'] ?? null,
                        $totals['institutions']['gadlp']['annual_budget']['known_amount_bob'] ?? null,
                    );
                } elseif ($administrative && $name === 'intervention_types') {
                    $item['participation_percentage'] = $this->percentage(
                        $item['metrics']['total_cost']['known_amount_bob'],
                        $totals['institutions']['abc']['total_cost']['known_amount_bob'],
                    );
                }

                return $item;
            })->all();
        }

        if ($administrative) {
            $result['totals'] = $totals;
        }

        return $result;
    }

    /** @param array<string, mixed> $filters
     * @return array{results: LengthAwarePaginator, unassigned: array<string, mixed>}
     */
    public function territories(string $type, array $filters, bool $administrative = false): array
    {
        if ($administrative && ($filters['territorial_scope'] ?? 'department') === 'department') {
            $filters = Arr::except($filters, ['region_id', 'province_id', 'municipality_id']);
        }

        $map = $this->territorialMemberships($type, $filters['region_date'] ?? null);
        $model = match ($type) {
            'regions' => Region::class, 'provinces' => Province::class, 'municipalities' => Municipality::class,
        };
        $data = $this->data($filters, $administrative);
        $aggregates = $this->aggregateSql($administrative);
        $rows = DB::query()->fromSub(clone $map, 'territorial_memberships')
            ->joinSub(clone $data, 'selected_projects', 'selected_projects.id', '=', 'territorial_memberships.project_id')
            ->select('territorial_memberships.territory_id')->selectRaw($aggregates)
            ->groupBy('territorial_memberships.territory_id');

        if ($administrative) {
            $territory = new $model;
            $rows = $model::query()->leftJoinSub($rows, 'territory_totals', 'territory_totals.territory_id', '=', $territory->qualifyColumn('id'))
                ->select('territory_totals.*')
                ->selectRaw($territory->qualifyColumn('id').' as catalog_id, '.$territory->qualifyColumn('name').' as catalog_name')
                ->toBase();
        }

        $results = $rows->orderBy($administrative ? 'catalog_id' : 'territory_id')
            ->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
        $labels = $administrative ? null : $model::query()->whereKey(collect($results->items())->pluck('territory_id')->all())->get()->keyBy('id');
        $year = isset($filters['fiscal_year']) ? (int) $filters['fiscal_year'] : null;
        $results->through(function (object $row) use ($administrative, $labels, $year): array {
            $metrics = $this->metrics($row, $year, $administrative);

            return [
                'territory' => $administrative
                    ? ['id' => (int) $row->catalog_id, 'name' => $row->catalog_name]
                    : ['id' => (int) $row->territory_id, 'name' => $labels->get($row->territory_id)?->name],
                'metrics' => $metrics,
                ...($administrative ? ['dialogue_priority' => $this->dialoguePriority($metrics)] : []),
            ];
        });
        $assigned = DB::query()->fromSub($map, 'territorial_memberships')->select('project_id')->distinct();
        $unassigned = DB::query()->fromSub($data, 'selected_projects')
            ->whereNotIn('selected_projects.id', $assigned)->selectRaw($aggregates)->first();

        return ['results' => $results, 'unassigned' => $this->metrics($unassigned, $year, $administrative)];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function metadata(array $filters, bool $administrative = false): array
    {
        return [
            'coverage' => $administrative ? 'available_administrative_records' : 'available_published_records',
            'description' => $administrative
                ? 'Cartera registrada de GADLP y ABC, publicada y sin publicar. La ausencia de registros no certifica ausencia de proyectos en la realidad.'
                : 'Suma de los datos publicados disponibles en SIMRED. La ausencia de registros no certifica ausencia de proyectos en la realidad.',
            'currency' => 'BOB',
            'source_year' => isset($filters['source_year']) ? (int) $filters['source_year'] : null,
            'fiscal_year' => isset($filters['fiscal_year']) ? (int) $filters['fiscal_year'] : null,
            'region_date' => $filters['region_date'] ?? null,
            'budget_year_selection' => 'La gestión selecciona el presupuesto medido; conserva los proyectos sin registro presupuestario.',
            'territorial_totals_are_additive' => false,
            'territorial_amounts' => 'Cada territorio muestra el importe completo de sus proyectos identificados. Las filas pueden superponerse y no deben sumarse para reconstruir el total general.',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function data(array $filters, bool $administrative): Builder
    {
        $table = (new Project)->getTable();
        $query = $this->projects->query($filters);
        if (! $administrative) {
            $query->publiclyAvailable();
        }
        $query->select([
            $table.'.id', $table.'.institution_id', $table.'.sector_id', $table.'.strategic_axis_id',
            $table.'.intervention_type_id', $table.'.project_status_id', $table.'.project_condition', $table.'.total_cost_bob',
        ]);
        if (isset($filters['fiscal_year'])) {
            $query->leftJoin((new ProjectBudget)->getTable().' as annual_budget', function (JoinClause $join) use ($filters, $table): void {
                $join->on('annual_budget.project_id', '=', $table.'.id')->where('annual_budget.fiscal_year', '=', $filters['fiscal_year']);
            })->addSelect(['annual_budget.id as budget_id', 'annual_budget.amount_bob as budget_amount_bob', 'annual_budget.availability_status as budget_availability_status']);
        } else {
            $query->selectRaw('NULL::bigint AS budget_id, NULL::numeric AS budget_amount_bob, NULL::text AS budget_availability_status');
        }

        if (! $administrative) {
            return $query->toBase();
        }

        return DB::query()->fromSub($query->toBase(), 'projects_with_budget')
            ->join('institutions', 'institutions.id', '=', 'projects_with_budget.institution_id')
            ->leftJoin('project_statuses', 'project_statuses.id', '=', 'projects_with_budget.project_status_id')
            ->select('projects_with_budget.*')
            ->selectRaw('upper(institutions.code) as institution_code, lower(project_statuses.code) as status_code')
            ->whereIn(DB::raw('upper(institutions.code)'), ['GADLP', 'ABC']);
    }

    private function aggregateSql(bool $administrative): string
    {
        $reported = "budget_availability_status = 'reported'";
        $metrics = [
            'project_count' => ['COUNT(*)', 'TRUE'],
            'total_known_cost_bob' => ['SUM(total_cost_bob)', 'TRUE', '::text'],
            'cost_positive_count' => ['COUNT(*)', 'total_cost_bob > 0'],
            'cost_zero_count' => ['COUNT(*)', 'total_cost_bob = 0'],
            'cost_unknown_count' => ['COUNT(*)', 'total_cost_bob IS NULL'],
            'budget_recorded_count' => ['COUNT(*)', 'budget_id IS NOT NULL'],
            'total_known_budget_bob' => ['SUM(budget_amount_bob)', $reported, '::text'],
            'budget_positive_count' => ['COUNT(*)', $reported.' AND budget_amount_bob > 0'],
            'budget_zero_count' => ['COUNT(*)', $reported.' AND budget_amount_bob = 0'],
            'budget_unavailable_count' => ['COUNT(*)', "budget_availability_status = 'not_available'"],
            'budget_missing_count' => ['COUNT(*)', 'budget_id IS NULL'],
            'new_count' => ['COUNT(*)', "project_condition = 'new'"],
            'continuing_count' => ['COUNT(*)', "project_condition = 'continuing'"],
            'condition_unknown_count' => ['COUNT(*)', 'project_condition IS NULL'],
        ];
        $scopes = ['' => 'TRUE'];
        if ($administrative) {
            $scopes += ['gadlp_' => "institution_code = 'GADLP'", 'abc_' => "institution_code = 'ABC'"];
        }

        $columns = [];
        foreach ($scopes as $prefix => $scope) {
            foreach ($metrics as $alias => $metric) {
                [$expression, $condition] = $metric;
                $cast = $metric[2] ?? '';
                $columns[] = "$expression FILTER (WHERE $scope AND $condition)$cast AS $prefix$alias";
            }
        }
        if ($administrative) {
            $columns[] = "COUNT(*) FILTER (WHERE institution_code = 'GADLP' AND status_code = 'paralizado_retrasado') AS gadlp_delayed_count";
            $columns[] = "COUNT(*) FILTER (WHERE institution_code = 'ABC' AND status_code = 'en_ejecucion') AS abc_in_execution_count";
            $columns[] = "COUNT(*) FILTER (WHERE institution_code = 'ABC' AND status_code IN ('gestion_financiamiento', 'sin_inicio_cartera')) AS abc_financing_or_pipeline_count";
        }

        return implode(', ', $columns);
    }

    /** @return array<string, mixed> */
    private function metrics(object $row, ?int $year, bool $administrative = false, string $prefix = ''): array
    {
        $value = fn (string $field): mixed => $row->{$prefix.$field};
        $count = (int) $value('project_count');
        $metrics = [
            'project_count' => $count,
            'has_registered_data' => $count > 0,
            'total_cost' => [
                'known_amount_bob' => $value('total_known_cost_bob'),
                'reported_positive_count' => (int) $value('cost_positive_count'),
                'reported_zero_count' => (int) $value('cost_zero_count'),
                'unknown_count' => (int) $value('cost_unknown_count'),
            ],
            'annual_budget' => $year === null ? null : [
                'fiscal_year' => $year,
                'known_amount_bob' => $value('total_known_budget_bob'),
                'recorded_count' => (int) $value('budget_recorded_count'),
                'reported_positive_count' => (int) $value('budget_positive_count'),
                'reported_zero_count' => (int) $value('budget_zero_count'),
                'unavailable_count' => (int) $value('budget_unavailable_count'),
                'missing_record_count' => (int) $value('budget_missing_count'),
            ],
            'conditions' => [
                'new_count' => (int) $value('new_count'),
                'continuing_count' => (int) $value('continuing_count'),
                'unknown_count' => (int) $value('condition_unknown_count'),
            ],
        ];

        if ($administrative) {
            $metrics['institutions'] = [
                'gadlp' => $this->metrics($row, $year, prefix: 'gadlp_') + [
                    'delayed_count' => (int) $row->gadlp_delayed_count,
                ],
                'abc' => $this->metrics($row, $year, prefix: 'abc_') + [
                    'in_execution_count' => (int) $row->abc_in_execution_count,
                    'financing_or_pipeline_count' => (int) $row->abc_financing_or_pipeline_count,
                ],
            ];
        }

        return $metrics;
    }

    private function percentage(?string $numerator, ?string $denominator): ?string
    {
        if ($numerator === null || $denominator === null || BigDecimal::of($denominator)->isZero()) {
            return null;
        }

        return (string) BigDecimal::of($numerator)->multipliedBy(100)->dividedBy($denominator, 2, RoundingMode::HalfUp);
    }

    /** @param array<string, mixed> $metrics */
    private function dialoguePriority(array $metrics): ?string
    {
        $delayed = $metrics['institutions']['gadlp']['delayed_count'];

        return match (true) {
            ! $metrics['has_registered_data'] => null,
            $delayed >= 3 => 'Destrabar obras',
            $metrics['project_count'] <= 2 => 'Ampliar cobertura',
            $delayed > 0 => 'Seguimiento',
            default => 'Normal',
        };
    }

    private function territorialMemberships(string $type, ?string $date): Builder
    {
        if ($type === 'provinces') {
            return DB::query()->fromSub(Project::effectiveProvinceCoverage(), 'province_coverage')
                ->select('project_id', 'province_id as territory_id');
        }

        $project = new Project;
        $query = DB::table($project->municipalities()->getTable().' as beneficiaries')
            ->join((new Municipality)->getTable().' as municipalities', 'municipalities.id', '=', 'beneficiaries.municipality_id')
            ->whereNull('municipalities.deleted_at');
        if ($type === 'municipalities') {
            return $query->select(['beneficiaries.project_id', 'municipalities.id as territory_id'])->distinct();
        }

        $regionColumn = 'municipalities.region_id';
        if ($date !== null) {
            $query->join((new MunicipalityRegionMembership)->getTable().' as memberships', 'memberships.municipality_id', '=', 'municipalities.id')
                ->where('memberships.valid_from', '<=', $date)
                ->where(fn (Builder $query): Builder => $query->whereNull('memberships.valid_to')->orWhere('memberships.valid_to', '>', $date));
            $regionColumn = 'memberships.region_id';
        }

        return $query->join((new Region)->getTable().' as territory', 'territory.id', '=', $regionColumn)
            ->whereNull('territory.deleted_at')->select(['beneficiaries.project_id', 'territory.id as territory_id'])->distinct();
    }
}
