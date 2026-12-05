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
 * Rewrites the whole site from the current confirmed facts.
 */
class GenerateWebsite implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function uniqueId(): string
    {
        return (string) $this->project->id;
    }

    public function handle(ResearchPipeline $pipeline): void
    {
        $pipeline->generate($this->project->fresh());
    }

    public function failed(?Throwable $exception): void
    {
        $project = $this->project->fresh();
        $project?->log('Could not write the website: '.Str::limit((string) $exception?->getMessage(), 300), 'error');
        $project?->setStatus($project->sections()->exists() ? Project::STATUS_READY : Project::STATUS_FAILED, 'Generation failed. You can retry.');
    }
}
