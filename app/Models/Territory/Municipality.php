<?php

namespace App\Models\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Investment\Project;
use App\Models\Municipal\MunicipalAuthority;
use App\Models\Municipal\MunicipalPoa;
use App\Models\Municipal\MunicipalTerm;
use App\Models\Population\CensusMedianAge;
use App\Models\Population\CensusPopulation;
use Database\Factories\Territory\MunicipalityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Municipality extends Model
{
    /** @use HasFactory<MunicipalityFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'region_id',
        'province_id',
        'name',
        'official_code',
        'active',
        'color',
    ];

    protected $attributes = [
        'active' => true,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /** @return Attribute<string, string|null> */
    protected function color(): Attribute
    {
        return Attribute::make(
            get: fn (?string $color): string => $color ?? BoundaryLevel::MUNICIPALITY->defaultColor((int) $this->getKey()),
            set: fn (?string $color): ?string => $color === null ? null : strtoupper($color),
        );
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return HasMany<MunicipalityRegionMembership, $this> */
    public function regionMemberships(): HasMany
    {
        return $this->hasMany(MunicipalityRegionMembership::class);
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_municipalities')->withTimestamps();
    }

    /** @return HasMany<MunicipalPoa, $this> */
    public function municipalPoas(): HasMany
    {
        return $this->hasMany(MunicipalPoa::class);
    }

    /** @return HasMany<MunicipalAuthority, $this> */
    public function municipalAuthorities(): HasMany
    {
        return $this->hasMany(MunicipalAuthority::class);
    }

    public function municipalTerms(): HasMany
    {
        return $this->hasMany(MunicipalTerm::class);
    }

    /** @return HasMany<CensusPopulation, $this> */
    public function censusPopulations(): HasMany
    {
        return $this->hasMany(CensusPopulation::class);
    }

    /** @return HasMany<CensusMedianAge, $this> */
    public function censusMedianAges(): HasMany
    {
        return $this->hasMany(CensusMedianAge::class);
    }

    /** @param Builder<Municipality> $query */
    public function scopePubliclyAvailable(Builder $query): Builder
    {
        return $query->where('active', true)
            ->whereHas('region', fn (Builder $query): Builder => $query->where('active', true))
            ->whereHas('province', fn (Builder $query): Builder => $query->where('active', true));
    }
}
