<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EditorAndPublishTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->researched()->create(['business_name' => 'Ravi Sweets', 'city' => 'Pune']);
        $this->project->sections()->create(['type' => 'hero', 'position' => 0, 'content' => ['headline' => 'Fresh sweets in Kothrud', 'subheadline' => '']]);
        $this->project->sections()->create(['type' => 'about', 'position' => 1, 'content' => ['title' => 'About', 'body' => 'We make traditional sweets.']]);
        $this->project->sections()->create(['type' => 'contact', 'position' => 2, 'content' => ['title' => 'Contact', 'phones' => ['+91 98200 12345'], 'emails' => [], 'socials' => []]]);
    }

    public function test_editor_and_preview_render(): void
    {
        $this->get(route('projects.editor', $this->project))->assertOk()->assertSee('Fresh sweets in Kothrud');
        $this->get(route('projects.preview', $this->project))->assertOk()->assertSee('Draft preview')->assertSee('tel:+919820012345', false);
    }

    public function test_edit_saves_a_revision_that_can_be_undone(): void
    {
        $about = $this->section('about');

        $this->put(route('sections.update', [$this->project, $about]), ['title' => 'Our story', 'body' => 'Sweets since forever.'])->assertRedirect();
        $this->assertSame('Our story', $about->fresh()->content['title']);

        $this->post(route('sections.undo', [$this->project, $about]))->assertRedirect();
        $this->assertSame('About', $about->fresh()->content['title']);
    }

    public function test_regenerate_section_keeps_only_supported_claims(): void
    {
        $this->project->facts()->create(['key' => 'description', 'value' => 'We make traditional Indian sweets in Kothrud', 'normalized' => 'x', 'status' => 'confirmed']);
        Http::fake(['generativelanguage.googleapis.com/*' => $this->geminiReply([
            'about' => ['title' => 'Our story', 'body' => 'We make traditional Indian sweets in Kothrud. Voted the best sweet shop in Pune in 2019.'],
        ])]);

        $about = $this->section('about');
        $this->post(route('sections.regenerate', [$this->project, $about]), ['instruction' => 'sound more impressive'])->assertRedirect();

        $about->refresh();
        $this->assertSame('We make traditional Indian sweets in Kothrud.', $about->content['body']);
        $this->assertCount(1, $about->warnings);
        $this->assertSame(1, $about->revisions()->count());
    }

    public function test_publish_freezes_a_snapshot_until_republished(): void
    {
        $this->post(route('projects.publish', $this->project), ['slug' => 'Ravi Sweets Pune'])->assertRedirect();
        $this->assertSame('ravi-sweets-pune', $this->project->fresh()->slug);

        $this->get('/s/ravi-sweets-pune')->assertOk()->assertSee('Fresh sweets in Kothrud')->assertDontSee('Draft preview');

        $this->put(route('sections.update', [$this->project, $this->section('hero')]), ['headline' => 'Brand new headline', 'subheadline' => '']);
        $this->get('/s/ravi-sweets-pune')->assertSee('Fresh sweets in Kothrud')->assertDontSee('Brand new headline');

        $this->post(route('projects.publish', $this->project), ['slug' => 'ravi-sweets-pune']);
        $this->get('/s/ravi-sweets-pune')->assertSee('Brand new headline');

        $this->delete(route('projects.unpublish', $this->project));
        $this->get('/s/ravi-sweets-pune')->assertNotFound();
    }

    public function test_hidden_sections_are_not_published(): void
    {
        $this->post(route('sections.toggle', [$this->project, $this->section('about')]));
        $this->post(route('projects.publish', $this->project), ['slug' => 'ravi']);

        $this->get('/s/ravi')->assertOk()->assertDontSee('We make traditional sweets.');
    }

    public function test_slug_must_be_unique(): void
    {
        Project::factory()->create(['slug' => 'taken-name', 'published_at' => now()]);

        $this->post(route('projects.publish', $this->project), ['slug' => 'taken-name'])->assertSessionHasErrors('slug');
        $this->post(route('projects.publish', $this->project), ['slug' => 'admin'])->assertSessionHasErrors('slug');
    }

    private function section(string $type): Section
    {
        return $this->project->sections()->where('type', $type)->firstOrFail();
    }
}
