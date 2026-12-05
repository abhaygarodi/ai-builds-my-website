<?php

namespace App\Models;

use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['kind', 'origin', 'platform', 'url', 'file_path', 'original_name', 'mime', 'title', 'status', 'status_message', 'content', 'meta', 'fetched_at'])]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    public const KIND_LINK = 'link';

    public const KIND_SEARCH_RESULT = 'search_result';

    public const KIND_PDF = 'file_pdf';

    public const KIND_IMAGE = 'file_image';

    public const KIND_TEXT = 'file_text';

    public const KIND_OWNER_NOTE = 'owner_note';

    public const KIND_OWNER_ANSWER = 'owner_answer';

    public const STATUS_PENDING = 'pending';

    public const STATUS_OK = 'ok';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXCLUDED = 'excluded';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'fetched_at' => 'datetime',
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
     * @return HasMany<Fact, $this>
     */
    public function facts(): HasMany
    {
        return $this->hasMany(Fact::class);
    }

    /**
     * Owner-provided material outranks anything found on the web.
     */
    public function trustRank(): int
    {
        return match (true) {
            in_array($this->kind, [self::KIND_OWNER_ANSWER, self::KIND_OWNER_NOTE], true) => 4,
            in_array($this->kind, [self::KIND_PDF, self::KIND_IMAGE, self::KIND_TEXT], true) => 3,
            $this->origin === 'owner' => 2,
            default => 1,
        };
    }

    public function isUsable(): bool
    {
        return in_array($this->status, [self::STATUS_OK, self::STATUS_PARTIAL], true) && filled($this->content);
    }

    public function isPhoto(): bool
    {
        return $this->kind === self::KIND_IMAGE && ($this->meta['photo_kind'] ?? 'photo') !== 'document';
    }

    public function label(): string
    {
        $name = $this->title ?: $this->original_name ?: $this->url ?: Str::headline($this->kind);

        return Str::limit((string) $name, 70);
    }

    public function describeOrigin(): string
    {
        return match ($this->kind) {
            self::KIND_OWNER_ANSWER => 'Your answer',
            self::KIND_OWNER_NOTE => 'Your notes',
            self::KIND_PDF, self::KIND_IMAGE, self::KIND_TEXT => 'Your file',
            self::KIND_SEARCH_RESULT => 'Web search',
            default => 'Your link',
        };
    }

    public function host(): ?string
    {
        return $this->url ? preg_replace('/^www\./', '', (string) parse_url($this->url, PHP_URL_HOST)) : null;
    }
}
