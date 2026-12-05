<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_name' => fake()->company(),
            'city' => fake()->city(),
            'status' => Project::STATUS_DRAFT,
        ];
    }

    public function researched(): static
    {
        return $this->state(fn () => ['status' => Project::STATUS_READY, 'entity' => ['mode' => 'owner_only'], 'theme' => 'ocean']);
    }
}
