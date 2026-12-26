<?php

namespace Database\Factories\Population;

use App\Models\Population\Census;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Census> */
class CensusFactory extends Factory
{
    protected $model = Census::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $year = fake()->unique()->numberBetween(1900, 2100);

        return [
            'year' => $year,
            'reference_date' => "{$year}-01-01",
            'source' => "Censo de prueba {$year}",
        ];
    }
}
