<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Defaults;

final class CommunicationDefaults
{
    private static function website_url(mixed $url): string
    {
        if (!is_string($url) || $url === '' || $url[0] !== '/' || str_starts_with($url, '//')) {
            return is_string($url) ? $url : '';
        }

        return home_url($url);
    }

    private static function read(string $key): array
    {
        static $data = null;
        if ($data === null) {
            $json = file_get_contents(__DIR__ . '/communication.json');
            $data = is_string($json) ? json_decode($json, true) : null;
            if (!is_array($data)) { $data = []; }
        }
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    public static function systems(): array
    {
        return array_map(static function (array $row): array {
            $row['image'] = [];
            if (($row['key'] ?? '') === 'server') { $row['image_alt'] = 'AI and HPC server exploded diagram with six component hotspots'; }
            return $row;
        }, self::read('systems'));
    }

    public static function applications(): array
    {
        return array_map(static function (array $row): array {
            $row['image'] = [];
            $link = is_string($row['link'] ?? null) ? $row['link'] : '/tools/spec-search';
            $row['link'] = ['url' => self::website_url($link)];
            return $row;
        }, self::read('applications'));
    }

    public static function mappings(): array
    {
        return array_map(static function (array $row): array { $row['image'] = []; return $row; }, self::read('mappings'));
    }

    public static function series(): array
    {
        return array_map(static function (array $row): array {
            $searchUrl = is_string($row['search_url'] ?? null) ? $row['search_url'] : '';
            $row['search_url'] = ['url' => self::website_url($searchUrl)];
            return $row;
        }, self::read('series'));
    }
    public static function hotspots(): array
    {
        $positions = [
            'server' => [[12, 14, 'left'], [32, 12, 'left'], [12, 71, 'left'], [24, 71, 'left'], [60, 10.5, 'left'], [85, 69, 'left']],
            'router' => [[43, 22, 'left'], [56, 46, 'left'], [32, 24, 'right'], [76, 30, 'right']],
            'settopbox' => [[42, 22, 'left'], [56, 46, 'left'], [34, 26, 'right'], [76, 22, 'right']],
        ];
        $indices = [];
        return array_map(static function (array $row) use ($positions, &$indices): array {
            $system = (string) ($row['system_key'] ?? '');
            $index = $indices[$system] ?? 0;
            $indices[$system] = $index + 1;
            [$row['y'], $row['x'], $row['side']] = $positions[$system][$index] ?? [50, 50, 'left'];
            return $row;
        }, self::read('hotspots'));
    }
}
