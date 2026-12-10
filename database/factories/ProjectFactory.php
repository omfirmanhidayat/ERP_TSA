<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('PRJ-####'),
            'name' => fake()->company(),
            'status' => 'active',
            'starts_on' => today()->subMonth()->toDateString(),
            'ends_on' => today()->addMonth()->toDateString(),
            'budget' => 10_000_000,
        ];
    }
}
