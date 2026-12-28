<?php

namespace App\Models\Population;

use Database\Factories\Population\CensusFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Census extends Model
{
    /** @use HasFactory<CensusFactory> */
    use HasFactory;

    protected $fillable = [
        'year',
        'reference_date',
        'source',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'reference_date' => 'immutable_date',
        ];
    }

    /** @return HasMany<CensusPopulation, $this> */
    public function populations(): HasMany
    {
        return $this->hasMany(CensusPopulation::class);
    }

    /** @return HasMany<CensusMedianAge, $this> */
    public function medianAges(): HasMany
    {
        return $this->hasMany(CensusMedianAge::class);
    }
}
