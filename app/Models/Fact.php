<?php

namespace App\Models;

use Database\Factories\FactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'source_id', 'key', 'value', 'normalized', 'evidence', 'meta', 'status', 'status_reason'])]
class Fact extends Model
{
    /** @use HasFactory<FactFactory> */
    use HasFactory;

    public const STATUS_CANDIDATE = 'candidate';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Fields where a business normally has one true value, so two different
     * values mean the sources disagree and the owner must decide.
     *
     * @var list<string>
     */
    public const SINGLE_VALUE_KEYS = ['phone', 'whatsapp', 'email', 'address', 'hours', 'founded_year', 'website'];

    /**
     * Every key the extractor is allowed to emit, with a human label.
     *
     * @var array<string, string>
     */
    public const KEYS = [
        'category' => 'Type of business',
        'tagline' => 'Tagline',
        'description' => 'About the business',
        'phone' => 'Phone',
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'address' => 'Address',
        'hours' => 'Opening hours',
        'website' => 'Website',
        'founded_year' => 'Year founded',
        'owner_name' => 'Owner / founder',
        'service' => 'Service or product',
        'price_item' => 'Price',
        'highlight' => 'Highlight',
        'area_served' => 'Area served',
        'social_link' => 'Social profile',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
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
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function label(): string
    {
        return self::KEYS[$this->key] ?? $this->key;
    }
}
