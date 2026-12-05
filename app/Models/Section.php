<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['type', 'position', 'enabled', 'content', 'warnings'])]
class Section extends Model
{
    /**
     * Sections whose wording is written by the AI. The rest are assembled
     * directly from confirmed facts, so they can never contain invented data.
     *
     * @var list<string>
     */
    public const AI_WRITTEN = ['hero', 'about', 'services', 'highlights'];

    /**
     * @var array<string, string>
     */
    public const LABELS = [
        'hero' => 'Header',
        'about' => 'About',
        'services' => 'Services / products',
        'highlights' => 'Why choose us',
        'pricing' => 'Prices',
        'gallery' => 'Photos',
        'contact' => 'Contact & hours',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'content' => 'array',
            'warnings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<SectionRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(SectionRevision::class)->latest('id');
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? ucfirst($this->type);
    }

    public function isAiWritten(): bool
    {
        return in_array($this->type, self::AI_WRITTEN, true);
    }

    /**
     * Keep the previous content so a regenerate or edit can be undone.
     *
     * @param  array<string, mixed>  $content
     */
    public function replaceContent(array $content, string $reason): void
    {
        $this->revisions()->create(['content' => $this->content, 'reason' => $reason]);
        $this->content = $content;
        $this->save();
    }
}
