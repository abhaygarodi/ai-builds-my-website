<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'kind' => Source::KIND_OWNER_NOTE,
            'origin' => 'owner',
            'status' => Source::STATUS_OK,
            'content' => fake()->paragraph(),
        ];
    }

    public function web(string $url = 'https://listing.example.com/biz'): static
    {
        return $this->state(fn () => ['kind' => Source::KIND_SEARCH_RESULT, 'origin' => 'web', 'platform' => 'website', 'url' => $url]);
    }

    public function ownerFile(string $name = 'prices.pdf'): static
    {
        return $this->state(fn () => ['kind' => Source::KIND_PDF, 'origin' => 'owner', 'original_name' => $name]);
    }
}
