<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Defaults;

final class HomeRegionalDefaults
{
    public static function regions(): array
    {
        return [
            ['title' => 'Singapore (HQ)', 'description' => "R&D Engineering Support\nSales Support\nLogistic Hub", 'longitude' => 76.5, 'latitude' => 68, 'link' => []],
            ['title' => 'USA', 'description' => "Sales and Engineering Support\nLogistic Hub", 'longitude' => 20.5, 'latitude' => 42, 'link' => []],
            ['title' => 'UK', 'description' => "Sales and Engineering Support\nLogistic Hub", 'longitude' => 45, 'latitude' => 32, 'link' => []],
            ['title' => 'France', 'description' => "Sales and Engineering Support\nLogistic Hub", 'longitude' => 47, 'latitude' => 39, 'link' => []],
            ['title' => 'Italy', 'description' => "Sales and Engineering Support\nLogistic Hub", 'longitude' => 50.5, 'latitude' => 43, 'link' => []],
            ['title' => 'North China', 'description' => "Manufacturing\nR&D Engineering Support\nSales Support", 'longitude' => 75, 'latitude' => 40, 'link' => []],
            ['title' => 'South China', 'description' => "Manufacturing\nR&D Engineering Support\nSales Support\nLogistic Hub", 'longitude' => 74, 'latitude' => 51, 'link' => []],
            ['title' => 'Taiwan', 'description' => "Manufacturing\nR&D Engineering Support\nSales Support\nLogistic Hub", 'longitude' => 79.5, 'latitude' => 50, 'link' => []],
            ['title' => 'Malaysia', 'description' => "Engineering Support\nSales Support", 'longitude' => 75.5, 'latitude' => 64, 'link' => []],
            ['title' => 'Israel', 'description' => "Sales and Engineering Support\nLogistic Hub", 'longitude' => 57, 'latitude' => 48, 'link' => []],
        ];
    }
}
