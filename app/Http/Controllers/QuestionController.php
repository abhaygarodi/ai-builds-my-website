<?php

namespace App\Http\Controllers;

use App\Jobs\ResearchBusiness;
use App\Models\Project;
use App\Models\Question;
use App\Services\Research\AnswerApplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionController extends Controller
{
    public function __construct(private AnswerApplier $applier) {}

    /**
     * Save every answer on the questions page in one go, then resume research.
     */
    public function store(Request $request, Project $project): RedirectResponse
    {
        $request->validate([
            'answers' => ['required', 'array'],
            'answers.*.mode' => ['nullable', 'in:pick,other,skip'],
            'answers.*.choice' => ['nullable', 'string', 'max:10'],
            'answers.*.choices' => ['nullable', 'array'],
            'answers.*.choices.*' => ['integer', 'min:0'],
            'answers.*.other' => ['nullable', 'string', 'max:1000'],
            'answers.*.text' => ['nullable', 'string', 'max:10000'],
            'answers.*.fields' => ['nullable', 'array'],
            'answers.*.fields.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $questions = $project->questions()->where('status', Question::STATUS_OPEN)->get()->keyBy('id');
        $answers = (array) $request->input('answers', []);

        $errors = [];
        foreach ($answers as $id => $answer) {
            $question = $questions[(int) $id] ?? null;
            if ($question === null) {
                continue;
            }
            $error = $this->validateAnswer($question, (array) $answer);
            if ($error !== null) {
                $errors["answers.{$id}"] = $error;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($answers, $questions): void {
            foreach ($answers as $id => $answer) {
                $question = $questions[(int) $id] ?? null;
                if ($question !== null) {
                    $this->applier->apply($question, (array) $answer);
                }
            }
        });

        $stillOpen = $project->questions()->where('status', Question::STATUS_OPEN)->count();
        if ($stillOpen === 0) {
            $project->setStatus(Project::STATUS_RESEARCHING, 'Continuing with your answers');
            ResearchBusiness::dispatch($project);

            return redirect()->route('projects.show', $project)->with('status', 'Thanks! Continuing with your answers.');
        }

        return redirect()->route('projects.show', $project)->with('status', "Saved. {$stillOpen} question(s) still need an answer.");
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function validateAnswer(Question $question, array $answer): ?string
    {
        if ($question->type === Question::TYPE_CHOOSE_BUSINESS && blank($answer['choice'] ?? null)) {
            return 'Please pick your business, or "None of these".';
        }

        if ($question->type === Question::TYPE_CONFLICT) {
            $mode = $answer['mode'] ?? 'pick';
            if ($mode === 'pick' && empty($answer['choices'])) {
                return 'Pick at least one option, type the correct value, or choose to leave it off.';
            }
            if ($mode === 'other' && blank($answer['other'] ?? null)) {
                return 'Type the correct value.';
            }
            if ($mode === 'other' && in_array($question->field, ['phone', 'whatsapp'], true) && strlen((string) preg_replace('/\D+/', '', (string) $answer['other'])) < 6) {
                return 'That does not look like a phone number.';
            }
        }

        if ($question->type === Question::TYPE_MISSING) {
            $phone = trim((string) ($answer['fields']['phone'] ?? ''));
            $email = trim((string) ($answer['fields']['email'] ?? ''));
            if ($phone !== '' && strlen((string) preg_replace('/\D+/', '', $phone)) < 6) {
                return 'That does not look like a phone number.';
            }
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return 'That does not look like an email address.';
            }
        }

        return null;
    }
}
