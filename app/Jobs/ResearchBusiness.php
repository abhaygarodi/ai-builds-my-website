<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Research\ResearchPipeline;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs (or resumes) research for a project in the background.
 */
class ResearchBusiness implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function uniqueId(): string
    {
        return (string) $this->project->id;
    }

    public function handle(ResearchPipeline $pipeline): void
    {
        $pipeline->run($this->project->fresh());
    }

    public function failed(?Throwable $exception): void
    {
        $project = $this->project->fresh();
        $project?->log('Something went wrong: '.Str::limit((string) $exception?->getMessage(), 300), 'error');
        $project?->setStatus(Project::STATUS_FAILED, 'Research stopped because of an error. You can retry.');
    }
}
