<?php

namespace App\Services\Site;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;
use App\Services\Research\Normalizer;
use App\Services\Research\UrlClassifier;
use Illuminate\Support\Str;

/**
 * Builds the sections that must be exact (contact, prices, photos) straight
 * from confirmed facts and owner uploads. No AI involved, so nothing here
 * can be invented.
 */
class SectionBuilder
{
    public function __construct(
        private UrlClassifier $classifier,
        private Normalizer $normalizer,
    ) {}

    /**
     * @param  array<string, list<Fact>>  $facts
     * @return array<string, mixed>
     */
    public function contact(Project $project, array $facts): array
    {
        $values = fn (string $key): array => collect($facts[$key] ?? [])
            ->pluck('value')
            ->map(fn (string $v) => in_array($key, ['phone', 'whatsapp'], true) ? $this->normalizer->prettyPhone($v) : $v)
            ->unique()
            ->values()
            ->all();

        $socials = collect($facts['social_link'] ?? [])->pluck('value')
            ->merge($project->sources()->where('origin', 'owner')->where('kind', Source::KIND_LINK)->pluck('url'))
            ->filter(fn ($url) => $url && $this->classifier->isSocial($this->classifier->platform((string) $url)))
            ->map(fn ($url) => ['platform' => $this->classifier->platform((string) $url), 'url' => (string) $url])
            ->unique('url')
            ->values()
            ->all();

        $maps = $project->sources()->where('platform', 'google_maps')->get()->map(fn (Source $s) => $s->meta['maps'] ?? null)->filter()->first();
        $address = $values('address')[0] ?? null;
        $mapsLink = $project->sources()->where('platform', 'google_maps')->where('origin', 'owner')->value('url');

        $whatsapp = $values('whatsapp')[0] ?? null;

        return [
            'title' => 'Visit or get in touch',
            'phones' => $values('phone'),
            'whatsapp' => $whatsapp,
            'whatsapp_link' => $whatsapp ? 'https://wa.me/'.$this->waNumber($whatsapp) : null,
            'emails' => $values('email'),
            'address' => $address,
            'area_served' => implode(', ', $values('area_served')),
            'hours' => $values('hours')[0] ?? null,
            'website' => $values('website')[0] ?? null,
            'socials' => $socials,
            'map_query' => $address ? $project->business_name.', '.$address : (($maps['name'] ?? null) ? $maps['name'].($project->city ? ', '.$project->city : '') : null),
            'map_link' => $mapsLink,
        ];
    }

    /**
     * @param  array<string, list<Fact>>  $facts
     * @return array<string, mixed>
     */
    public function pricing(array $facts, ?string $title = null): array
    {
        $groups = collect($facts['price_item'] ?? [])
            ->groupBy(fn (Fact $f) => trim((string) ($f->meta['category'] ?? '')) ?: '')
            ->map(fn ($items, $category) => [
                'category' => (string) $category,
                'items' => $items->map(fn (Fact $f) => ['name' => Str::before($f->value, ' — '), 'price' => (string) ($f->meta['price'] ?? '')])->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'title' => $title ?: 'Prices',
            'note' => 'Prices as provided by the business and may change.',
            'groups' => $groups,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function gallery(Project $project): array
    {
        $images = $project->sources()
            ->where('kind', Source::KIND_IMAGE)
            ->where('status', Source::STATUS_OK)
            ->orderBy('id')
            ->get()
            ->filter(fn (Source $s) => ($s->meta['photo_kind'] ?? 'photo') === 'photo')
            ->map(fn (Source $s) => ['source_id' => $s->id, 'alt' => (string) ($s->meta['ai_description'] ?? ''), 'caption' => ''])
            ->values()
            ->all();

        return ['title' => 'Photos', 'images' => $images];
    }

    /**
     * Owner photo best suited to sit behind the header, if any.
     */
    public function heroImageId(Project $project): ?int
    {
        $photos = $project->sources()->where('kind', Source::KIND_IMAGE)->where('status', Source::STATUS_OK)->orderBy('id')->get();
        $preferred = ['storefront', 'interior', 'food', 'product', 'people', 'other'];
        foreach ($preferred as $kind) {
            $match = $photos->first(fn (Source $s) => ($s->meta['image_kind'] ?? null) === $kind);
            if ($match) {
                return $match->id;
            }
        }

        return null;
    }

    public function logoId(Project $project): ?int
    {
        return $project->sources()->where('kind', Source::KIND_IMAGE)->where('status', Source::STATUS_OK)->get()
            ->first(fn (Source $s) => ($s->meta['photo_kind'] ?? null) === 'logo')?->id;
    }

    /**
     * The main call-to-action uses the most direct contact method we have.
     *
     * @param  array<string, mixed>  $contact
     * @return array{label: string, href: string}|null
     */
    public function primaryAction(array $contact): ?array
    {
        return match (true) {
            filled($contact['whatsapp_link'] ?? null) => ['label' => 'Chat on WhatsApp', 'href' => $contact['whatsapp_link']],
            filled($contact['phones'] ?? []) => ['label' => 'Call '.$contact['phones'][0], 'href' => 'tel:'.preg_replace('/[^\d+]/', '', $contact['phones'][0])],
            filled($contact['emails'] ?? []) => ['label' => 'Email us', 'href' => 'mailto:'.$contact['emails'][0]],
            filled($contact['address'] ?? null) => ['label' => 'Find us', 'href' => '#contact'],
            default => null,
        };
    }

    private function waNumber(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) === 10 ? '91'.$digits : ltrim($digits, '0');
    }
}
