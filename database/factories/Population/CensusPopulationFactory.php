<?php

namespace Database\Factories\Population;

use App\Enums\Population\CensusArea;
use App\Enums\Population\CensusSex;
use App\Models\Population\Census;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CensusPopulation> */
class CensusPopulationFactory extends Factory
{
    protected $model = CensusPopulation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'census_id' => Census::factory(),
            'municipality_id' => Municipality::factory(),
            'area' => fake()->randomElement([CensusArea::URBAN, CensusArea::RURAL]),
            'sex' => fake()->randomElement([CensusSex::MALE, CensusSex::FEMALE]),
            'age_from' => fake()->numberBetween(0, 19) * 5,
            'population' => fake()->numberBetween(1, 5000),
        ];
    }
}
