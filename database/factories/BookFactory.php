<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

class BookFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'upc' => fake()->unique()->regexify('[a-f0-9]{16}'),
            'title' => fake()->sentence(3),
            'price_cents' => fake()->numberBetween(1000, 6000),
            'stock' => fake()->numberBetween(0, 22),
            'rating' => fake()->numberBetween(1, 5),
            'url' => fake()->unique()->url(),
            'last_seen_at' => now(),
        ];
    }
}
