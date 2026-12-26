<?php

namespace App\Models\Population;

use App\Enums\Population\CensusArea;
use App\Enums\Population\CensusSex;
use App\Models\Territory\Municipality;
use Database\Factories\Population\CensusPopulationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CensusPopulation extends Model
{
    /** @use HasFactory<CensusPopulationFactory> */
    use HasFactory;

    protected $fillable = [
        'census_id',
        'municipality_id',
        'area',
        'sex',
        'age_from',
        'population',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'area' => CensusArea::class,
            'sex' => CensusSex::class,
            'age_from' => 'integer',
            'population' => 'integer',
        ];
    }

    /** @return BelongsTo<Census, $this> */
    public function census(): BelongsTo
    {
        return $this->belongsTo(Census::class);
    }

    /** @return BelongsTo<Municipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class)->withTrashed();
    }
}
