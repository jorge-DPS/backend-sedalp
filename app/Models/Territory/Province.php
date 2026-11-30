<?php

namespace App\Models\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Investment\Project;
use Database\Factories\Territory\ProvinceFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Province extends Model
{
    /** @use HasFactory<ProvinceFactory> */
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
            get: fn (?string $color): string => $color ?? BoundaryLevel::PROVINCE->defaultColor((int) $this->getKey()),
            set: fn (?string $color): ?string => $color === null ? null : strtoupper($color),
        );
    }

    /** @return HasMany<Municipality, $this> */
    public function municipalities(): HasMany
    {
        return $this->hasMany(Municipality::class);
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_provinces')->withTimestamps();
    }

    /**
     * Proyectos cuya provincia principal fue informada por la fuente.
     *
     * @return HasMany<Project, $this>
     */
    public function mainProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'main_province_id');
    }
}
