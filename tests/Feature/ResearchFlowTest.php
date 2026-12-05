<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;
use App\Services\Research\PageFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResearchFlowTest extends TestCase
{
    use RefreshDatabase;

    private const SEARCH_HTML = <<<'HTML'
    <div class="result web-result"><a class="result__a" href="https://listing.example.com/ravi-kothrud">Ravi Sweets Kothrud</a>
      <a class="result__snippet">Ravi Sweets, Kothrud, Pune. Call 98200 12345.</a></div>
    <div class="result web-result"><a class="result__a" href="https://listing.example.com/ravi-camp">Ravi Sweets Camp</a>
      <a class="result__snippet">Ravi Sweets, Camp, Pune. Phone 020 2612 0000.</a></div>
    HTML;

    private const LISTING_HTML = '<html><head><title>Ravi Sweets Kothrud</title></head><body><p>Ravi Sweets, Kothrud, Pune.</p>'
        .'<p>Contact: 020 2555 1111</p><p>Open 9am to 9pm daily.</p><p>Fresh sweets every morning for over a decade of service to the neighbourhood.</p></body></html>';

    public function test_full_flow_research_questions_generation_without_invented_facts(): void
    {
        $this->fakeTheWorld();

        $this->post(route('projects.store'), [
            'business_name' => 'Ravi Sweets',
            'city' => 'Pune',
            'links' => 'https://www.instagram.com/ravisweets_test',
            'notes' => "We are Ravi Sweets in Kothrud. We make traditional Indian sweets.\nCall 98200 12345.\nKaju Katli Rs 1200/kg",
        ])->assertRedirect();

        $project = Project::firstOrFail();

        // Instagram refused us: the owner is told and asked, not silently ignored.
        $instagram = $project->sources()->where('platform', 'instagram')->first();
        $this->assertSame(Source::STATUS_BLOCKED, $instagram->status);

        // The owner's phone number appears in one search result, so that business was chosen automatically.
        $this->assertSame('Ravi Sweets Kothrud', $project->fresh()->entity['label']);
        $this->assertSame(Source::STATUS_EXCLUDED, $project->sources()->where('url', 'https://listing.example.com/ravi-camp')->value('status'));

        // The AI "found" an award the source never mentions: rejected by verification.
        $this->assertTrue($project->facts()->where('key', 'highlight')->where('value', 'Award-winning sweets')->where('status', Fact::STATUS_REJECTED)->exists());

        // Two different phone numbers → a question, with the owner's own number recommended.
        $this->assertSame(Project::STATUS_NEEDS_INPUT, $project->fresh()->status);
        $phoneQuestion = $project->questions()->where('field', 'phone')->firstOrFail();
        $ownerChoice = $phoneQuestion->options['recommended'];
        $this->assertSame('98200 12345', $phoneQuestion->options['choices'][$ownerChoice]['value']);
        $this->get(route('projects.show', $project))->assertOk()->assertSee('+91 98200 12345');

        $blocked = $project->questions()->where('type', Question::TYPE_BLOCKED_SOURCE)->firstOrFail();
        $address = $project->questions()->where('field', 'address')->firstOrFail();

        $this->post(route('projects.answers', $project), ['answers' => [
            $phoneQuestion->id => ['mode' => 'pick', 'choices' => [$ownerChoice]],
            $blocked->id => ['text' => 'Free home delivery in Kothrud'],
            $address->id => ['fields' => ['address' => '', 'area_served' => '']],
        ]])->assertRedirect();

        $project->refresh();
        $this->assertSame(Project::STATUS_READY, $project->status);

        $sections = $project->sections->keyBy('type');
        $contact = $sections['contact']->content;
        $this->assertSame(['+91 98200 12345'], $contact['phones']);
        $this->assertNull($contact['address']);

        // Prices come straight from the owner's facts.
        $this->assertSame([['name' => 'Kaju Katli', 'price' => 'Rs 1200/kg']], $sections['pricing']->content['groups'][0]['items']);

        // AI copy: the invented superlative sentence and the invented dish were removed and reported.
        $hero = $sections['hero']->content;
        $this->assertStringNotContainsString('best', $hero['subheadline']);
        $this->assertStringContainsString('Traditional Indian sweets', $hero['subheadline']);
        $this->assertNotEmpty($sections['hero']->warnings);
        $this->assertSame(['Kaju Katli'], array_column($sections['services']->content['items'], 'name'));
        $this->assertSame(['Free home delivery in Kothrud'], $sections['highlights']->content['items']);
    }

    public function test_same_name_businesses_make_the_owner_choose(): void
    {
        $this->fakeTheWorld();

        $this->post(route('projects.store'), ['business_name' => 'Ravi Sweets', 'city' => 'Pune']);
        $project = Project::firstOrFail();

        $this->assertSame(Project::STATUS_NEEDS_INPUT, $project->status);
        $question = $project->questions()->where('type', Question::TYPE_CHOOSE_BUSINESS)->firstOrFail();
        $this->assertCount(2, $question->options['businesses']);
        $this->assertNull($project->entity);

        $this->get(route('projects.show', $project))->assertOk()->assertSee('Which one is yours?')->assertSee('Ravi Sweets Camp');

        $this->post(route('projects.answers', $project), ['answers' => [$question->id => ['choice' => '1']]]);

        $project->refresh();
        $this->assertSame('Ravi Sweets Camp', $project->entity['label']);
        $this->assertSame(Source::STATUS_EXCLUDED, $project->sources()->where('url', 'https://listing.example.com/ravi-kothrud')->value('status'));
    }

    public function test_private_network_links_are_never_fetched(): void
    {
        Http::fake();
        $fetcher = app(PageFetcher::class);

        $this->assertSame('failed', $fetcher->fetch('http://127.0.0.1/admin')['status']);
        $this->assertSame('failed', $fetcher->fetch('http://localhost:8080')['status']);
        $this->assertSame('failed', $fetcher->fetch('http://192.168.1.1/')['status']);
        Http::assertNothingSent();
    }

    private function fakeTheWorld(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'duckduckgo.com')) {
                return Http::response(self::SEARCH_HTML);
            }
            if (str_contains($url, 'instagram.com')) {
                return Http::response('<html><head><title>Login • Instagram</title></head><body>Log in to continue</body></html>');
            }
            if (str_contains($url, 'listing.example.com')) {
                return Http::response(self::LISTING_HTML);
            }
            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                return $this->fakeGemini($request);
            }

            return Http::response('Not found', 404);
        });
    }

    private function fakeGemini(Request $request): mixed
    {
        $prompt = $this->geminiPrompt($request);
        $id = fn (string $pattern): int => preg_match($pattern, $prompt, $m) ? (int) $m[1] : 0;

        return match ($this->geminiPurpose($request)) {
            'identify' => $this->geminiReply(['unrelated_result_ids' => [], 'businesses' => [
                ['label' => 'Ravi Sweets Kothrud', 'locality' => 'Kothrud', 'distinguishing_detail' => 'Kothrud', 'result_ids' => [$id('/\[(\d+)\] Ravi Sweets Kothrud/')], 'matches_owner_material' => false, 'match_reason' => ''],
                ['label' => 'Ravi Sweets Camp', 'locality' => 'Camp', 'distinguishing_detail' => 'Camp', 'result_ids' => [$id('/\[(\d+)\] Ravi Sweets Camp/')], 'matches_owner_material' => false, 'match_reason' => ''],
            ]]),
            'extract' => $this->geminiReply(['facts' => array_values(array_filter([
                ($note = $id('/\[S(\d+)\] Your notes/')) ? ['key' => 'phone', 'value' => '98200 12345', 'source_id' => $note, 'evidence' => 'Call 98200 12345.'] : null,
                $note ? ['key' => 'description', 'value' => 'We make traditional Indian sweets', 'source_id' => $note, 'evidence' => 'We make traditional Indian sweets.'] : null,
                $note ? ['key' => 'price_item', 'value' => 'Kaju Katli', 'price' => 'Rs 1200/kg', 'source_id' => $note, 'evidence' => 'Kaju Katli Rs 1200/kg'] : null,
                $note ? ['key' => 'service', 'value' => 'Kaju Katli', 'source_id' => $note, 'evidence' => 'Kaju Katli'] : null,
                ($web = $id('/\[S(\d+)\] Web search/')) ? ['key' => 'phone', 'value' => '020 2555 1111', 'source_id' => $web, 'evidence' => 'Contact: 020 2555 1111'] : null,
                $web ? ['key' => 'hours', 'value' => 'Mon–Sun 09:00–21:00', 'source_id' => $web, 'evidence' => 'Open 9am to 9pm daily.'] : null,
                $web ? ['key' => 'highlight', 'value' => 'Award-winning sweets', 'source_id' => $web, 'evidence' => 'Award-winning sweets'] : null,
                ($answer = $id('/\[S(\d+)\] Your answer/')) ? ['key' => 'highlight', 'value' => 'Free home delivery in Kothrud', 'source_id' => $answer, 'evidence' => 'Free home delivery in Kothrud'] : null,
            ]))]),
            'contradictions' => $this->geminiReply(['contradictions' => []]),
            'write' => $this->geminiReply([
                'theme' => 'saffron',
                'hero' => ['headline' => 'Ravi Sweets, Kothrud', 'subheadline' => 'Traditional Indian sweets in Kothrud. The best sweets in Pune since 1950.'],
                'about' => ['title' => 'About us', 'body' => 'We make traditional Indian sweets in Kothrud.'],
                'services' => ['title' => 'Our sweets', 'intro' => '', 'items' => [['name' => 'Kaju Katli', 'description' => ''], ['name' => 'Gulab Jamun', 'description' => 'Soft and syrupy.']]],
                'highlights' => ['title' => 'Why visit', 'items' => ['Free home delivery in Kothrud', 'Award-winning quality']],
                'pricing_title' => 'Prices',
            ]),
            default => Http::response(['error' => ['message' => 'unexpected']], 400),
        };
    }
}
