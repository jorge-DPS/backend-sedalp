<?php

namespace App\Models\Territory;

use App\Enums\Territory\BoundaryLevel;
use Database\Factories\Territory\RegionFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Region extends Model
{
    /** @use HasFactory<RegionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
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
            get: fn (?string $color): string => $color ?? BoundaryLevel::REGION->defaultColor((int) $this->getKey()),
            set: fn (?string $color): ?string => $color === null ? null : strtoupper($color),
        );
    }

    /** @return HasMany<Municipality, $this> */
    public function municipalities(): HasMany
    {
        return $this->hasMany(Municipality::class);
    }

    /** @return HasMany<MunicipalityRegionMembership, $this> */
    public function municipalityMemberships(): HasMany
    {
        return $this->hasMany(MunicipalityRegionMembership::class);
    }

    /** @return HasOne<RegionBoundary, $this> */
    public function boundary(): HasOne
    {
        return $this->hasOne(RegionBoundary::class);
    }
}
