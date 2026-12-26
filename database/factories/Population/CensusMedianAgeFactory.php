<?php

namespace Database\Factories\Population;

use App\Enums\Population\CensusArea;
use App\Enums\Population\CensusSex;
use App\Models\Population\Census;
use App\Models\Population\CensusMedianAge;
use App\Models\Territory\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CensusMedianAge> */
class CensusMedianAgeFactory extends Factory
{
    protected $model = CensusMedianAge::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'census_id' => Census::factory(),
            'municipality_id' => Municipality::factory(),
            'area' => CensusArea::TOTAL,
            'sex' => CensusSex::TOTAL,
            'median_age' => fake()->randomFloat(1, 15, 45),
        ];
    }
}
