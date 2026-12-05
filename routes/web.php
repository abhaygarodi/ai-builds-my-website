<?php

use App\Http\Controllers\EditorController;
use App\Http\Controllers\FactController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\PublishController;
use App\Http\Controllers\QuestionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/new', [ProjectController::class, 'create'])->name('projects.create');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');

Route::prefix('/projects/{project}')->scopeBindings()->group(function (): void {
    Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/status', [ProjectController::class, 'status'])->name('projects.status');
    Route::post('/material', [ProjectController::class, 'addMore'])->name('projects.material');
    Route::post('/retry', [ProjectController::class, 'retry'])->name('projects.retry');
    Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::post('/answers', [QuestionController::class, 'store'])->name('projects.answers');

    Route::get('/facts', [FactController::class, 'index'])->name('projects.facts');
    Route::post('/facts', [FactController::class, 'store'])->name('projects.facts.store');
    Route::patch('/facts/{fact}', [FactController::class, 'update'])->name('projects.facts.update');

    Route::get('/editor', [EditorController::class, 'edit'])->name('projects.editor');
    Route::get('/preview', [EditorController::class, 'preview'])->name('projects.preview');
    Route::post('/theme', [EditorController::class, 'theme'])->name('projects.theme');
    Route::post('/regenerate', [EditorController::class, 'regenerateAll'])->name('projects.regenerate');
    Route::put('/sections/{section}', [EditorController::class, 'update'])->name('sections.update');
    Route::post('/sections/{section}/regenerate', [EditorController::class, 'regenerate'])->name('sections.regenerate');
    Route::post('/sections/{section}/undo', [EditorController::class, 'undo'])->name('sections.undo');
    Route::post('/sections/{section}/toggle', [EditorController::class, 'toggle'])->name('sections.toggle');
    Route::post('/sections/{section}/move', [EditorController::class, 'move'])->name('sections.move');

    Route::post('/publish', [PublishController::class, 'store'])->name('projects.publish');
    Route::delete('/publish', [PublishController::class, 'destroy'])->name('projects.unpublish');
});

Route::get('/media/{project}/{source}', [MediaController::class, 'show'])->scopeBindings()->name('media.show');

// Published websites.
Route::get('/s/{slug}', [PublicSiteController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('site.show');
