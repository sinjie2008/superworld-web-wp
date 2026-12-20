<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

use Superworld\Core\Website\Website;

/** Only the family and series templates are virtual. Group pages belong to WordPress. */
final class Sitemap extends \WP_Sitemaps_Provider
{
    public const NAME = 'superworld';
    protected $name = self::NAME;
    protected $object_type = self::NAME;
    private ?array $entries = null;

    public static function register(\WP_Sitemaps $server): void
    {
        if (!$server->sitemaps_enabled()) return;
        NativeSitemaps::register();
        if (Website::enabled() && get_option('permalink_structure')
            && apply_filters('superworld_core/catalog_sitemap_enabled', true)
            && !$server->registry->get_provider(self::NAME)) {
            wp_register_sitemap_provider(self::NAME, new self());
        }
    }

    public static function includePath(string $path, array $config): bool
    {
        if (Policy::protected($path)) return false;
        $result = Policy::decide($path, $config);
        return !$result['noindex'] && !in_array($result['action'], ['301', '404'], true)
            && apply_filters('superworld_core/sitemap_include', true, $path);
    }

    private function entries(): array
    {
        if ($this->entries !== null) return $this->entries;
        $config = Policy::settings();
        $entries = [];
        // The existing router resolves collisions and obtains one validated tree
        // through the selected live, local or automatic provider.
        foreach (Website::catalogRoutes() as $route => $record) {
            if (!in_array($record['type'], ['family','series'], true) || empty($record['node']['id'])) continue;
            $path = Policy::path($route);
            if (!$path || !self::includePath($path, $config)) continue;
            $entries[$path] = ['loc'=>home_url(user_trailingslashit($route))];
        }
        return $this->entries = array_values($entries);
    }

    private function limit(): int
    {
        return max(1, min(50000, (int) wp_sitemaps_get_max_urls($this->object_type)));
    }

    public function get_url_list($page_num, $object_subtype = ''): array
    {
        if ($object_subtype !== '' || $page_num < 1 || $page_num > $this->get_max_num_pages()) return [];
        $size = $this->limit();
        return array_slice($this->entries(), ((int) $page_num - 1) * $size, $size);
    }

    public function get_max_num_pages($object_subtype = ''): int
    {
        return $object_subtype === '' ? (int) ceil(count($this->entries()) / $this->limit()) : 0;
    }
}
