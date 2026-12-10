<?php

namespace Database\Factories;

use App\Models\ProjectClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProjectClient> */
class ProjectClientFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('CLT-###'), 'name' => fake()->unique()->company(), 'is_active' => true];
    }
}
