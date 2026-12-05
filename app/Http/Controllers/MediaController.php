<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Source;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves owner-uploaded photos. Uploads live on the private disk; only
 * images that belong to the project in the URL are served.
 */
class MediaController extends Controller
{
    public function show(Project $project, Source $source): StreamedResponse
    {
        abort_unless($source->kind === Source::KIND_IMAGE && $source->file_path, 404);
        abort_unless(Storage::disk('local')->exists($source->file_path), 404);

        return Storage::disk('local')->response($source->file_path, null, [
            'Cache-Control' => 'public, max-age=604800',
            'Content-Type' => $source->mime ?: 'image/jpeg',
        ]);
    }
}
