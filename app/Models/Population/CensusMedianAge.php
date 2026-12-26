<?php

namespace App\Models\Population;

use App\Enums\Population\CensusArea;
use App\Enums\Population\CensusSex;
use App\Models\Territory\Municipality;
use Database\Factories\Population\CensusMedianAgeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CensusMedianAge extends Model
{
    /** @use HasFactory<CensusMedianAgeFactory> */
    use HasFactory;

    protected $fillable = [
        'census_id',
        'municipality_id',
        'area',
        'sex',
        'median_age',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'area' => CensusArea::class,
            'sex' => CensusSex::class,
            'median_age' => 'decimal:1',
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
