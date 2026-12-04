<?php

namespace Database\Factories;

use App\Enums\ScrapeRunStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScrapeRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'status' => ScrapeRunStatus::Pending,
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => [
            'status' => ScrapeRunStatus::Running,
            'started_at' => now(),
        ]);
    }
}
