<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One business = one project = one website.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('business_name');
            $table->string('city')->nullable();
            $table->text('notes')->nullable();               // free text the owner typed
            $table->string('status', 30)->default('draft');  // draft|researching|needs_input|generating|ready|failed
            $table->string('status_detail')->nullable();
            $table->json('entity')->nullable();              // the real-world business we settled on
            $table->string('theme', 30)->nullable();
            $table->string('slug', 80)->nullable()->unique();
            $table->json('published_snapshot')->nullable();  // frozen copy served at /s/{slug}
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Everything we read: uploaded files, links, search results, owner answers.
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);                       // link|search_result|file_pdf|file_image|file_text|owner_note|owner_answer
            $table->string('origin', 10)->default('owner');   // owner|web
            $table->string('platform', 30)->nullable();       // instagram|facebook|google_maps|justdial|website|...
            $table->text('url')->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->string('title')->nullable();
            $table->string('status', 20)->default('pending'); // pending|ok|partial|blocked|failed|excluded
            $table->string('status_message', 500)->nullable();
            $table->longText('content')->nullable();          // the text we extracted, used as evidence
            $table->json('meta')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'kind']);
        });

        // Atomic claims, each tied to the source it was read from.
        Schema::create('facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('key', 40);
            $table->text('value');
            $table->string('normalized')->nullable();
            $table->text('evidence')->nullable();             // verbatim quote from the source
            $table->json('meta')->nullable();                 // e.g. {price, category} for price items
            $table->string('status', 20)->default('candidate'); // candidate|confirmed|rejected
            $table->string('status_reason')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'key', 'status']);
        });

        // Things we must not guess: which business, which phone number, etc.
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);                       // choose_business|conflict|missing|blocked_source
            $table->string('field', 40)->nullable();
            $table->text('prompt');
            $table->text('help')->nullable();
            $table->json('options')->nullable();
            $table->json('answer')->nullable();
            $table->string('status', 20)->default('open');   // open|answered|skipped
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('enabled')->default(true);
            $table->json('content');
            $table->json('warnings')->nullable();
            $table->timestamps();
        });

        Schema::create('section_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->json('content');
            $table->string('reason', 100);
            $table->timestamps();
        });

        // Human-readable progress feed shown while research runs.
        Schema::create('project_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('level', 10)->default('info');    // info|warn|error|ok
            $table->string('message', 1000);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 50);
            $table->string('model', 60);
            $table->string('status', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ai_calls', 'project_logs', 'section_revisions', 'sections', 'questions', 'facts', 'sources', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
