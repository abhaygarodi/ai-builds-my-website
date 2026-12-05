<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;
use App\Services\Research\ConflictDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConflictDetectorTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['entity' => ['mode' => 'owner_only']]);
    }

    public function test_same_phone_written_differently_is_not_a_conflict(): void
    {
        $this->fact('phone', '+91 98200 12345', $this->webSource('a'));
        $this->fact('phone', '098200-12345', $this->webSource('b'));

        app(ConflictDetector::class)->resolve($this->project);

        $this->assertSame(2, $this->project->facts()->where('key', 'phone')->where('status', Fact::STATUS_CONFIRMED)->count());
        $this->assertFalse($this->project->questions()->where('field', 'phone')->exists());
    }

    public function test_two_different_phones_become_a_question_recommending_the_owner(): void
    {
        $this->fact('phone', '98200 12345', $this->ownerFile());
        $this->fact('phone', '022 2401 4419', $this->webSource('a'));

        app(ConflictDetector::class)->resolve($this->project);

        $question = $this->project->questions()->where('field', 'phone')->firstOrFail();
        $this->assertSame(Question::TYPE_CONFLICT, $question->type);
        $this->assertTrue($question->options['multi']);
        $this->assertSame('98200 12345', $question->options['choices'][$question->options['recommended']]['value']);
        $this->assertSame(0, $this->project->facts()->where('key', 'phone')->where('status', Fact::STATUS_CONFIRMED)->count());
    }

    public function test_address_variants_agree_but_different_addresses_conflict(): void
    {
        $this->fact('address', '38 B, Circle House, King\'s Circle, Matunga East, Mumbai', $this->webSource('a'));
        $this->fact('address', '38B Circle House, Kings Circle, Matunga, Mumbai', $this->webSource('b'));
        app(ConflictDetector::class)->resolve($this->project);
        $this->assertFalse($this->project->questions()->where('field', 'address')->exists());

        $this->fact('address', '12 Hill Road, Bandra West, Mumbai', $this->webSource('c'));
        app(ConflictDetector::class)->resolve($this->project);
        $this->assertTrue($this->project->questions()->where('field', 'address')->where('status', Question::STATUS_OPEN)->exists());
    }

    public function test_owner_price_list_beats_prices_found_online(): void
    {
        $this->fact('price_item', 'Masala Dosa', $this->ownerFile(), ['price' => '₹120', 'category' => '']);
        $this->fact('price_item', 'Masala Dosa', $this->webSource('a'), ['price' => '₹140', 'category' => '']);

        app(ConflictDetector::class)->resolve($this->project);

        $this->assertSame(['₹120'], $this->project->facts()->where('key', 'price_item')->where('status', Fact::STATUS_CONFIRMED)->get()->pluck('meta.price')->all());
    }

    public function test_missing_contact_details_are_asked_once_and_never_invented(): void
    {
        $this->fact('description', 'We repair bicycles', $this->ownerFile());

        app(ConflictDetector::class)->resolve($this->project);
        app(ConflictDetector::class)->resolve($this->project);

        $this->assertSame(1, $this->project->questions()->where('type', Question::TYPE_MISSING)->where('field', 'contact')->count());
        $this->assertFalse($this->project->questions()->where('field', 'description')->exists());
    }

    public function test_hours_left_off_by_the_owner_are_not_asked_again_as_missing(): void
    {
        $this->project->questions()->create(['type' => Question::TYPE_CONFLICT, 'field' => 'hours', 'prompt' => 'Which hours?', 'status' => Question::STATUS_SKIPPED]);

        app(ConflictDetector::class)->resolve($this->project);

        $this->assertFalse($this->project->questions()->where('type', Question::TYPE_MISSING)->where('field', 'hours')->exists());
    }

    /**
     * @param  array<string, string>|null  $meta
     */
    private function fact(string $key, string $value, Source $source, ?array $meta = null): Fact
    {
        return Fact::factory()->for($this->project)->for($source)->of($key, $value)->create(['meta' => $meta]);
    }

    private function webSource(string $name): Source
    {
        return Source::factory()->for($this->project)->web("https://{$name}.example.com/biz")->create();
    }

    private function ownerFile(): Source
    {
        return Source::factory()->for($this->project)->ownerFile()->create();
    }
}
