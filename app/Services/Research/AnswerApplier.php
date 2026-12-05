<?php

namespace App\Services\Research;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;

/**
 * Applies the owner's answer to a question. Answers become sources of
 * their own ("your answer"), so every fact on the site still has a trail.
 */
class AnswerApplier
{
    public function __construct(
        private Normalizer $normalizer,
        private ResearchPipeline $pipeline,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function apply(Question $question, array $input): void
    {
        match ($question->type) {
            Question::TYPE_CHOOSE_BUSINESS => $this->chooseBusiness($question, $input),
            Question::TYPE_CONFLICT => $this->conflict($question, $input),
            Question::TYPE_MISSING => $this->missing($question, $input),
            Question::TYPE_BLOCKED_SOURCE => $this->blockedSource($question, $input),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function chooseBusiness(Question $question, array $input): void
    {
        $choice = (string) ($input['choice'] ?? '');
        $businesses = $question->options['businesses'] ?? [];
        $project = $question->project;

        if ($choice === 'none' || ! isset($businesses[(int) $choice]) || ! ctype_digit($choice)) {
            $this->pipeline->chooseEntity($project, null);
            $project->log('You said none of the businesses found online are yours, so only your own material will be used.', 'ok');
        } else {
            $business = $businesses[(int) $choice];
            $this->pipeline->chooseEntity($project, $business);
            $project->log("You confirmed your business is \"{$business['label']}\"".($business['locality'] ? " ({$business['locality']})" : '').'. Ignoring the others.', 'ok');
        }

        $question->update(['status' => Question::STATUS_ANSWERED, 'answer' => ['choice' => $choice]]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function conflict(Question $question, array $input): void
    {
        $choices = $question->options['choices'] ?? [];
        $allFactIds = collect($choices)->pluck('fact_ids')->flatten()->all();
        $project = $question->project;
        $mode = (string) ($input['mode'] ?? 'pick');

        if ($mode === 'skip') {
            Fact::whereIn('id', $allFactIds)->update(['status' => Fact::STATUS_REJECTED, 'status_reason' => 'You chose to leave this off the website.']);
            $question->update(['status' => Question::STATUS_SKIPPED, 'answer' => ['mode' => 'skip']]);

            return;
        }

        if ($mode === 'other') {
            $value = trim((string) ($input['other'] ?? ''));
            Fact::whereIn('id', $allFactIds)->update(['status' => Fact::STATUS_REJECTED, 'status_reason' => 'You gave a different value.']);
            $key = (string) ($question->options['key'] ?? $question->field);
            $this->recordOwnerFacts($project, [$key => $value], 'Answer about '.(Fact::KEYS[$key] ?? $key));
            $question->update(['status' => Question::STATUS_ANSWERED, 'answer' => ['mode' => 'other', 'value' => $value]]);

            return;
        }

        $picked = array_map('intval', (array) ($input['choices'] ?? []));
        $keepIds = collect($picked)->flatMap(fn (int $i) => $choices[$i]['fact_ids'] ?? [])->all();
        Fact::whereIn('id', $keepIds)->update(['status' => Fact::STATUS_CONFIRMED, 'status_reason' => 'You confirmed this.']);
        Fact::whereIn('id', array_diff($allFactIds, $keepIds))->update(['status' => Fact::STATUS_REJECTED, 'status_reason' => 'You marked this as wrong or outdated.']);
        $question->update(['status' => Question::STATUS_ANSWERED, 'answer' => ['mode' => 'pick', 'choices' => $picked]]);

        $kept = collect($picked)->map(fn (int $i) => $choices[$i]['value'] ?? '')->implode(', ');
        $label = Fact::KEYS[$question->options['key'] ?? $question->field] ?? 'your choice';
        $project->log("Using {$label}: {$kept}", 'ok');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function missing(Question $question, array $input): void
    {
        $values = [];
        foreach ($question->options['inputs'] ?? [] as $field) {
            $value = trim((string) ($input['fields'][$field['name']] ?? ''));
            if ($value !== '') {
                $values[$field['name']] = $value;
            }
        }

        if ($values === []) {
            $question->update(['status' => Question::STATUS_SKIPPED, 'answer' => null]);

            return;
        }

        $this->recordOwnerFacts($question->project, $values, $question->prompt);
        $question->update(['status' => Question::STATUS_ANSWERED, 'answer' => $values]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function blockedSource(Question $question, array $input): void
    {
        $text = trim((string) ($input['text'] ?? ''));
        if ($text === '') {
            $question->update(['status' => Question::STATUS_SKIPPED, 'answer' => null]);

            return;
        }

        // Pasted text still goes through extraction + verification like any other source.
        $question->project->sources()->create([
            'kind' => Source::KIND_OWNER_ANSWER,
            'origin' => 'owner',
            'title' => 'Pasted from '.($question->options['url'] ?? 'a link'),
            'url' => $question->options['url'] ?? null,
            'status' => Source::STATUS_OK,
            'content' => $text,
            'meta' => ['extracted' => false],
            'fetched_at' => now(),
        ]);
        $question->update(['status' => Question::STATUS_ANSWERED, 'answer' => ['text' => $text]]);
    }

    /**
     * @param  array<string, string>  $values  fact key => value typed by the owner
     */
    private function recordOwnerFacts(Project $project, array $values, string $title): void
    {
        $source = $project->sources()->create([
            'kind' => Source::KIND_OWNER_ANSWER,
            'origin' => 'owner',
            'title' => $title,
            'status' => Source::STATUS_OK,
            'content' => collect($values)->map(fn ($v, $k) => (Fact::KEYS[$k] ?? $k).': '.$v)->implode("\n"),
            'meta' => ['extracted' => true],
            'fetched_at' => now(),
        ]);

        foreach ($values as $key => $value) {
            Fact::create([
                'project_id' => $project->id,
                'source_id' => $source->id,
                'key' => $key,
                'value' => $value,
                'normalized' => $this->normalizer->normalize($key, $value),
                'evidence' => $value,
                'status' => Fact::STATUS_CONFIRMED,
                'status_reason' => 'You told us.',
            ]);
        }
    }
}
