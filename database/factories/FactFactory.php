<?php

namespace Database\Factories;

use App\Models\Fact;
use App\Models\Source;
use App\Services\Research\Normalizer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fact>
 */
class FactFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'project_id' => fn (array $attributes) => Source::find($attributes['source_id'])->project_id,
            'key' => 'description',
            'value' => fake()->sentence(),
            'status' => Fact::STATUS_CANDIDATE,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Fact $fact): void {
            $fact->normalized ??= app(Normalizer::class)->normalize($fact->key, $fact->value);
            $fact->evidence ??= $fact->value;
        });
    }

    public function of(string $key, string $value): static
    {
        return $this->state(fn () => ['key' => $key, 'value' => $value]);
    }

    public function confirmed(): static
    {
        return $this->state(fn () => ['status' => Fact::STATUS_CONFIRMED]);
    }
}
