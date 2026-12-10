<?php

namespace Database\Factories;

use App\Models\ProjectType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProjectType> */
class ProjectTypeFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('JNS-###'), 'name' => fake()->words(2, true), 'is_active' => true];
    }
}
