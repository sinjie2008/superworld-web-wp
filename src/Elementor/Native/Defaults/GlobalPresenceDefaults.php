<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Defaults;

final class GlobalPresenceDefaults
{
    public static function regions(): array
    {
        return [
            ['title' => 'Singapore (HQ)', 'longitude' => 76.5, 'latitude' => 68],
            ['title' => 'USA', 'longitude' => 20.5, 'latitude' => 42],
            ['title' => 'UK', 'longitude' => 45, 'latitude' => 32],
            ['title' => 'France', 'longitude' => 47, 'latitude' => 39],
            ['title' => 'Italy', 'longitude' => 50.5, 'latitude' => 43],
            ['title' => 'North China', 'longitude' => 75, 'latitude' => 40],
            ['title' => 'South China', 'longitude' => 74, 'latitude' => 51],
            ['title' => 'Taiwan', 'longitude' => 79.5, 'latitude' => 50],
            ['title' => 'Malaysia', 'longitude' => 75.5, 'latitude' => 64],
            ['title' => 'Israel', 'longitude' => 57, 'latitude' => 48],
        ];
    }

    public static function details(): array
    {
        return [
            ['title' => 'REGIONAL FOOTPRINT', 'description' => 'Singapore · China · Malaysia · Taiwan · Thailand'],
            ['title' => 'WORKING MODEL', 'description' => 'Development, manufacturing, and customer support aligned across locations.'],
        ];
    }
}
