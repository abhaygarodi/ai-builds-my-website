<?php

namespace App\Http\Controllers;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;
use App\Services\Research\Normalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "What we know" page: every fact with the source it came from, including
 * the ones we threw away and why.
 */
class FactController extends Controller
{
    public function __construct(private Normalizer $normalizer) {}

    public function index(Project $project): View
    {
        $facts = $project->facts()->with('source')->orderBy('key')->orderBy('id')->get();

        return view('facts.index', [
            'project' => $project,
            'confirmed' => $facts->where('status', Fact::STATUS_CONFIRMED)->groupBy('key'),
            'pending' => $facts->where('status', Fact::STATUS_CANDIDATE),
            'rejected' => $facts->where('status', Fact::STATUS_REJECTED),
            'keys' => Fact::KEYS,
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', Rule::in(array_keys(Fact::KEYS))],
            'value' => ['required', 'string', 'max:1000'],
            'price' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $source = $project->sources()->firstOrCreate(
            ['kind' => Source::KIND_OWNER_ANSWER, 'title' => 'Added on the facts page'],
            ['origin' => 'owner', 'status' => Source::STATUS_OK, 'meta' => ['extracted' => true], 'fetched_at' => now()],
        );
        $source->update(['content' => trim($source->content."\n".Fact::KEYS[$data['key']].': '.$data['value'])]);

        $project->facts()->create([
            'source_id' => $source->id,
            'key' => $data['key'],
            'value' => $data['value'],
            'normalized' => $this->normalizer->normalize($data['key'], $data['value']),
            'evidence' => $data['value'],
            'meta' => $data['key'] === 'price_item' ? ['price' => (string) ($data['price'] ?? ''), 'category' => (string) ($data['category'] ?? '')] : null,
            'status' => Fact::STATUS_CONFIRMED,
            'status_reason' => 'You added this.',
        ]);

        return back()->with('status', 'Fact added. Use "Rebuild from facts" or "Regenerate" on a section to use it.');
    }

    public function update(Request $request, Project $project, Fact $fact): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in([Fact::STATUS_CONFIRMED, Fact::STATUS_REJECTED])]]);
        $fact->update([
            'status' => $request->input('status'),
            'status_reason' => $request->input('status') === Fact::STATUS_REJECTED ? 'You removed this.' : 'You restored this.',
        ]);

        return back()->with('status', $fact->status === Fact::STATUS_REJECTED ? 'Removed. It will not be used when sections are rebuilt.' : 'Restored.');
    }
}
