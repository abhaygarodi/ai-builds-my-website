<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['business_name', 'city', 'notes', 'status', 'status_detail', 'entity', 'theme', 'slug', 'published_snapshot', 'published_at'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_RESEARCHING = 'researching';

    public const STATUS_NEEDS_INPUT = 'needs_input';

    public const STATUS_GENERATING = 'generating';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entity' => 'array',
            'published_snapshot' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Source, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    /**
     * @return HasMany<Fact, $this>
     */
    public function facts(): HasMany
    {
        return $this->hasMany(Fact::class);
    }

    /**
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position');
    }

    /**
     * @return HasMany<ProjectLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(ProjectLog::class);
    }

    public function log(string $message, string $level = 'info'): void
    {
        $this->logs()->create(['message' => Str::limit($message, 990), 'level' => $level]);
    }

    public function setStatus(string $status, ?string $detail = null): void
    {
        $this->forceFill(['status' => $status, 'status_detail' => $detail])->save();
    }

    public function isBusy(): bool
    {
        return in_array($this->status, [self::STATUS_RESEARCHING, self::STATUS_GENERATING], true);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->slug !== null;
    }

    public function displayLocation(): string
    {
        return trim($this->business_name.($this->city ? ', '.$this->city : ''));
    }

    /**
     * Confirmed facts grouped by key.
     *
     * @return array<string, list<Fact>>
     */
    public function confirmedFacts(): array
    {
        return $this->facts()
            ->where('status', Fact::STATUS_CONFIRMED)
            ->with('source')
            ->orderBy('id')
            ->get()
            ->groupBy('key')
            ->map(fn ($group) => $group->values()->all())
            ->all();
    }
}
