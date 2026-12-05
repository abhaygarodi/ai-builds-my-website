<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Site\SiteRenderer;
use Illuminate\Contracts\View\View;

class PublicSiteController extends Controller
{
    public function show(string $slug, SiteRenderer $renderer): View
    {
        $project = Project::query()->where('slug', $slug)->whereNotNull('published_at')->firstOrFail();

        return $renderer->render($project, true);
    }
}
