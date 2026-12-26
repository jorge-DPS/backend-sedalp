<?php

namespace Database\Factories\Content;

use App\Models\Content\ThematicArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ThematicArea> */
class ThematicAreaFactory extends Factory
{
    protected $model = ThematicArea::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'slug' => fake()->unique()->slug(3),
            'description' => fake()->sentence(),
            'sort_order' => 0,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => ['published_at' => now()->subMinute()]);
    }
}
