<?php

namespace App\Services\Site;

/**
 * A small fixed set of tested palettes. The AI picks one by business type;
 * the owner can switch in the editor. Keeping this fixed guarantees readable
 * contrast no matter what the model suggests.
 */
class Themes
{
    /**
     * @var array<string, array{label: string, suits: string, colors: array<string, string>, heading_font: string, body_font: string, google_fonts: string}>
     */
    public const ALL = [
        'saffron' => [
            'label' => 'Saffron',
            'suits' => 'restaurants, cafes, sweet shops, caterers, bakeries',
            'colors' => ['primary' => '#a8401b', 'primary_ink' => '#ffffff', 'accent' => '#f2a33a', 'bg' => '#fffaf3', 'surface' => '#ffffff', 'ink' => '#2b1a12', 'muted' => '#6e5a4e', 'line' => '#efe2d3'],
            'heading_font' => '"Fraunces", Georgia, serif',
            'body_font' => '"Inter", system-ui, sans-serif',
            'google_fonts' => 'family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Inter:wght@400;500;600',
        ],
        'leaf' => [
            'label' => 'Leaf',
            'suits' => 'salons, spas, wellness, organic stores, yoga, pharmacies, plant nurseries',
            'colors' => ['primary' => '#2f6b4f', 'primary_ink' => '#ffffff', 'accent' => '#c9a227', 'bg' => '#f6f8f4', 'surface' => '#ffffff', 'ink' => '#1c2a22', 'muted' => '#5a6b60', 'line' => '#dfe7dc'],
            'heading_font' => '"DM Serif Display", Georgia, serif',
            'body_font' => '"Manrope", system-ui, sans-serif',
            'google_fonts' => 'family=DM+Serif+Display&family=Manrope:wght@400;500;700',
        ],
        'slate' => [
            'label' => 'Slate',
            'suits' => 'clinics, doctors, lawyers, accountants, consultants, coaching classes',
            'colors' => ['primary' => '#1f3a5f', 'primary_ink' => '#ffffff', 'accent' => '#3a8fd8', 'bg' => '#f5f7fa', 'surface' => '#ffffff', 'ink' => '#14202e', 'muted' => '#566273', 'line' => '#dde3eb'],
            'heading_font' => '"Manrope", system-ui, sans-serif',
            'body_font' => '"Inter", system-ui, sans-serif',
            'google_fonts' => 'family=Manrope:wght@600;800&family=Inter:wght@400;500;600',
        ],
        'berry' => [
            'label' => 'Berry',
            'suits' => 'boutiques, fashion, jewellery, beauty parlours, gifts, events',
            'colors' => ['primary' => '#8e2453', 'primary_ink' => '#ffffff', 'accent' => '#e8a5b8', 'bg' => '#fdf7f9', 'surface' => '#ffffff', 'ink' => '#2a1420', 'muted' => '#6f5662', 'line' => '#f0dfe6'],
            'heading_font' => '"Playfair Display", Georgia, serif',
            'body_font' => '"Inter", system-ui, sans-serif',
            'google_fonts' => 'family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600',
        ],
        'charcoal' => [
            'label' => 'Charcoal',
            'suits' => 'gyms, garages, hardware, electronics, repair, construction, transport',
            'colors' => ['primary' => '#1d1d1f', 'primary_ink' => '#ffd23f', 'accent' => '#ffd23f', 'bg' => '#f4f4f2', 'surface' => '#ffffff', 'ink' => '#151515', 'muted' => '#5c5c5c', 'line' => '#e2e2df'],
            'heading_font' => '"Archivo", system-ui, sans-serif',
            'body_font' => '"Inter", system-ui, sans-serif',
            'google_fonts' => 'family=Archivo:wght@700;800&family=Inter:wght@400;500;600',
        ],
        'ocean' => [
            'label' => 'Ocean',
            'suits' => 'travel, schools, tuition, IT services, general stores, anything else',
            'colors' => ['primary' => '#0d6680', 'primary_ink' => '#ffffff', 'accent' => '#f4b942', 'bg' => '#f4f9fb', 'surface' => '#ffffff', 'ink' => '#10262e', 'muted' => '#52666e', 'line' => '#d9e8ee'],
            'heading_font' => '"Poppins", system-ui, sans-serif',
            'body_font' => '"Inter", system-ui, sans-serif',
            'google_fonts' => 'family=Poppins:wght@600;700&family=Inter:wght@400;500;600',
        ],
    ];

    /**
     * @return array{label: string, suits: string, colors: array<string, string>, heading_font: string, body_font: string, google_fonts: string}
     */
    public static function get(?string $name): array
    {
        return self::ALL[$name] ?? self::ALL['ocean'];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::ALL);
    }

    public static function promptList(): string
    {
        return collect(self::ALL)->map(fn (array $t, string $name) => "{$name}: {$t['suits']}")->implode("\n");
    }
}
