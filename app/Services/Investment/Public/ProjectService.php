<?php

namespace App\Services\Investment\Public;

use App\Models\Investment\Project;
use App\Services\Investment\ProjectService as AdministrativeProjectService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class ProjectService
{
    public function __construct(private readonly AdministrativeProjectService $projects) {}

    /** @param array<string, mixed> $filters
     * @return Builder<Project>
     */
    public function query(array $filters): Builder
    {
        return $this->projects->query($filters)->publiclyAvailable();
    }

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Project>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->withRelations($this->query($filters), $filters)
            ->orderBy($filters['sort_by'] ?? 'name', $filters['sort_direction'] ?? 'asc')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    /** @param array<string, mixed> $filters */
    public function find(int $id, array $filters): Project
    {
        return $this->withRelations($this->query($filters), $filters)->findOrFail($id);
    }

    /** @param Builder<Project> $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Project>
     */
    private function withRelations(Builder $query, array $filters): Builder
    {
        return $query->with([
            'institution', 'sector', 'strategicAxis', 'interventionType', 'projectStatus',
            'mainProvince' => function (Relation $relation): void {
                $relation->withTrashed();
            },
            'provinces', 'municipalities.region', 'municipalities.province',
            ...AdministrativeProjectService::annualBudgetRelations(isset($filters['fiscal_year']) ? (int) $filters['fiscal_year'] : null),
        ]);
    }
}
