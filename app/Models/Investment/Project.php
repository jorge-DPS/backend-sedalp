<?php

namespace App\Models\Investment;

use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use Database\Factories\Investment\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    /** Nuevo o de continuidad, únicamente cuando se conoce la condición. */
    public const CONDITION_NEW = 'new';

    public const CONDITION_CONTINUING = 'continuing';

    /** Condición declarada por la fuente o inferida durante el procesamiento. */
    public const CONDITION_ORIGIN_DECLARED = 'declared';

    public const CONDITION_ORIGIN_INFERRED = 'inferred';

    protected $fillable = [
        'institution_id',
        'sector_id',
        'strategic_axis_id',
        'intervention_type_id',
        'project_status_id',
        'main_province_id',
        'primary_investment_source_id',
        'source_code',
        'name',
        'short_name',
        'executing_unit',
        'cycle_phase',
        'project_condition',
        'condition_origin',
        'original_status',
        'territorial_scope',
        'total_cost_bob',
        'funding_source',
        'source_reference',
        'source_year',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total_cost_bob' => 'decimal:2',
            'source_year' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class)->withTrashed();
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class)->withTrashed();
    }

    /** @return BelongsTo<StrategicAxis, $this> */
    public function strategicAxis(): BelongsTo
    {
        return $this->belongsTo(StrategicAxis::class)->withTrashed();
    }

    /** @return BelongsTo<InterventionType, $this> */
    public function interventionType(): BelongsTo
    {
        return $this->belongsTo(InterventionType::class)->withTrashed();
    }

    /** @return BelongsTo<ProjectStatus, $this> */
    public function projectStatus(): BelongsTo
    {
        return $this->belongsTo(ProjectStatus::class)->withTrashed();
    }

    /** @return BelongsTo<Province, $this> */
    public function mainProvince(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'main_province_id');
    }

    /** @return BelongsTo<InvestmentSource, $this> */
    public function primaryInvestmentSource(): BelongsTo
    {
        return $this->belongsTo(InvestmentSource::class, 'primary_investment_source_id');
    }

    /** @return HasMany<ProjectBudget, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(ProjectBudget::class);
    }

    /** @param Builder<Project> $query */
    public function scopePubliclyAvailable(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPubliclyAvailable(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    /** @return BelongsToMany<Province, $this> */
    public function provinces(): BelongsToMany
    {
        return $this->belongsToMany(Province::class, 'project_provinces')->withTimestamps();
    }

    /** @return BelongsToMany<Municipality, $this> */
    public function municipalities(): BelongsToMany
    {
        return $this->belongsToMany(Municipality::class, 'project_municipalities')->withTimestamps();
    }

    /** Consulta de pares únicos project_id y province_id con cobertura explícita o municipal. */
    public static function effectiveProvinceCoverage(): QueryBuilder
    {
        $project = new self;
        $province = new Province;
        $explicit = DB::table($project->provinces()->getTable())->select('project_id', 'province_id');
        $derived = DB::table($project->municipalities()->getTable().' as beneficiaries')
            ->join((new Municipality)->getTable().' as municipalities', 'municipalities.id', '=', 'beneficiaries.municipality_id')
            ->whereNull('municipalities.deleted_at')
            ->select('beneficiaries.project_id', 'municipalities.province_id');

        return $province->newQuery()
            ->joinSub($explicit->union($derived), 'province_coverage', 'province_coverage.province_id', '=', $province->qualifyColumn('id'))
            ->select('province_coverage.project_id', 'province_coverage.province_id')->toBase();
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeInProvince(Builder $query, int $provinceId): Builder
    {
        return $query->whereIn($query->qualifyColumn('id'), self::effectiveProvinceCoverage()
            ->where('province_coverage.province_id', $provinceId)->select('province_coverage.project_id'));
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeInMunicipality(Builder $query, int $municipalityId): Builder
    {
        return $query->whereHas('municipalities', fn (Builder $municipalities): Builder => $municipalities->whereKey($municipalityId));
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeInCurrentRegion(Builder $query, int $regionId): Builder
    {
        return $query->whereHas('municipalities', fn (Builder $municipalities): Builder => $municipalities->where('region_id', $regionId));
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeInRegionOn(Builder $query, int $regionId, string $date): Builder
    {
        return $query->whereHas('municipalities.regionMemberships', fn (Builder $memberships): Builder => $memberships
            ->where('region_id', $regionId)->validOn($date));
    }
}
