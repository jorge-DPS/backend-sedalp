<?php

namespace App\Http\Resources\Population;

use App\Models\Population\Census;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Census */
class CensusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'year' => $this->year,
            'reference_date' => $this->reference_date->toDateString(),
            'source' => $this->source,
            'population' => (int) $this->populations_sum_population,
        ];
    }
}
