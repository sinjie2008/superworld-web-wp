<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

use Superworld\Core\Forms\EventAppointment;

/** WordPress editorial data rendered in the source's card and archive designs. */
final class Editorial
{
    public static function register(): void
    {
        foreach (['superworld_news_archive' => 'news', 'superworld_news_single' => 'singleNews',
            'superworld_events' => 'events', 'superworld_event_single' => 'singleEvent', 'superworld_article_card' => 'cardShortcode',
            'superworld_home_news' => 'homeNews'] as $tag => $method) {
            add_shortcode($tag, [self::class, $method]);
        }
        add_action('elementor/query/superworld_news', static function (\WP_Query $query): void {
            $query->set('post_type', 'sw_news'); $query->set('post_status', 'publish');
        });
        add_action('elementor/query/superworld_events', static function (\WP_Query $query): void {
            $query->set('post_type', 'sw_event'); $query->set('meta_key', 'event_start_datetime');
            $query->set('orderby', 'meta_value'); $query->set('order', 'ASC');
        });
    }

    /** Optional exhibitor-specific external URL; never fall back to the internal event permalink. */
    public static function expoPageUrl(int $id): string
    {
        $value = get_post_meta($id, 'event_expo_page_url', true);
        if (!is_string($value) || !preg_match('~^https?://~i', trim($value))) return '';
        $url = esc_url_raw(trim($value), ['http', 'https']);
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
        return $url;
    }

    public static function seed(): array
    {
        $result = ['news' => [], 'events' => [], 'migrated_announcements' => 0];
        foreach (Website::data()['news']['articles'] ?? [] as $index => $article) {
            $slug = $index === 0 ? 'radial-leaded-inductor' : $article['id'];
            $existing = get_posts(['post_type' => 'sw_news', 'post_status' => 'any', 'numberposts' => 1,
                'meta_key' => '_sw_reference_id', 'meta_value' => $article['id']]);
            if ($existing) { $result['news'][] = $existing[0]->ID; continue; }
            $body = $article['summary'] ?? '';
            if ($index === 0) {
                [$dom, $xpath] = self::dom(Website::data()['pages']['/news/radial-leaded-inductor']);
                $section = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," news-article-body ")]')->item(0);
                $body = $section ? $dom->saveHTML($section) : '';
            }
            $id = wp_insert_post(wp_slash(['post_type' => 'sw_news', 'post_status' => 'publish', 'post_name' => $slug,
                'post_title' => $article['title'], 'post_date' => $article['publishedAt'] . ' 09:00:00',
                'post_content' => Website::markup($body), 'post_excerpt' => $article['summary'] ?? '']), true);
            if (is_wp_error($id)) throw new \RuntimeException($id->get_error_message());
            update_post_meta($id, '_sw_reference_id', $article['id']);
            update_post_meta($id, '_sw_reference_article', $article);
            update_post_meta($id, '_sw_reference_order', $index);
            wp_set_object_terms($id, [$article['categoryId']], 'sw_news_category');
            $category = self::category($article['categoryId']);
            wp_set_object_terms($id, [$category['groupId']], 'sw_news_group');
            update_post_meta($id, 'featured', in_array($article['categoryId'], ['csr', 'events', 'latest'], true) ? 1 : 0);
            update_post_meta($id, '_featured', 'field_superworld_news_featured');
            update_post_meta($id, 'priority', $index);
            update_post_meta($id, '_priority', 'field_superworld_news_priority');
            $result['news'][] = $id;
        }
        [$dom, $xpath] = self::dom(Website::data()['pages']['/news/event-calendar']);
        $seen = [];
        foreach ($xpath->query('//tr[@data-event-search-item]') as $row) {
            $name = trim($xpath->evaluate('string(.//h3)', $row));
            $year = $row->getAttribute('data-event-year');
            $identity = sanitize_title($name . '-' . $year);
            if ($name === '' || isset($seen[$identity])) continue;
            $seen[$identity] = true;
            $existing = get_posts(['post_type' => 'sw_event', 'post_status' => 'any', 'numberposts' => 1,
                'meta_key' => '_sw_reference_id', 'meta_value' => $identity]);
            if ($existing) { $result['events'][] = $existing[0]->ID; continue; }
            $dates = trim($xpath->evaluate('string(.//td[@data-label="Date"])', $row));
            $venue = trim($xpath->evaluate('string(.//td[@data-label="Location, Booth No"]/strong)', $row));
            $location = trim($xpath->evaluate('string(.//td[@data-label="Location, Booth No"])', $row));
            if (!preg_match('/(\d{1,2})\s+([A-Za-z]{3}).*?[–-]\s*(\d{1,2})\s+([A-Za-z]{3})/u', $dates, $parts)) continue;
            $start = \DateTimeImmutable::createFromFormat('!j M Y', "$parts[1] $parts[2] $year");
            $end = \DateTimeImmutable::createFromFormat('!j M Y', "$parts[3] $parts[4] $year");
            if (!$start || !$end) continue;
            $id = wp_insert_post(wp_slash(['post_type' => 'sw_event', 'post_status' => 'publish', 'post_title' => $name,
                'post_name' => sanitize_title($name), 'post_content' => '', 'post_excerpt' => $venue]), true);
            if (is_wp_error($id)) throw new \RuntimeException($id->get_error_message());
            update_post_meta($id, '_sw_reference_id', $identity);
            foreach (['event_start_datetime' => $start->format('Y-m-d H:i:s'), 'event_end_datetime' => $end->format('Y-m-d 23:59:59'),
                'event_date' => $start->format('Ymd'), 'event_venue' => $venue,
                'event_booth' => trim(str_replace($venue, '', $location)), 'event_status' => 'auto'] as $key => $value) {
                update_post_meta($id, $key, $value);
                update_post_meta($id, '_' . $key, 'field_superworld_' . $key);
            }
            wp_set_object_terms($id, ['exhibitions-trade-shows'], 'sw_event_type');
            $result['events'][] = $id;
        }
        foreach (get_posts(['post_type' => 'sw_announcement', 'post_status' => 'any', 'numberposts' => -1]) as $announcement) {
            update_post_meta($announcement->ID, '_sw_announcement_old_slug', $announcement->post_name);
            wp_update_post(['ID' => $announcement->ID, 'post_type' => 'sw_news']);
            wp_set_object_terms($announcement->ID, ['announcements'], 'sw_news_category', true);
            wp_set_object_terms($announcement->ID, ['business'], 'sw_news_group', true);
            ++$result['migrated_announcements'];
        }
        return $result;
    }

    private static function category(string $id): array
    {
        foreach (Website::data()['news']['categories'] as $category) if ($category['id'] === $id) return $category;
        return ['id' => $id, 'label' => $id, 'groupId' => 'latest'];
    }

    private static function article(\WP_Post $post): array
    {
        $source = get_post_meta($post->ID, '_sw_reference_article', true);
        $source = is_array($source) ? $source : [];
        $terms = wp_get_object_terms($post->ID, 'sw_news_category', ['fields' => 'slugs']);
        return array_merge($source, ['id' => $post->ID, 'title' => $post->post_title, 'href' => get_permalink($post),
            'publishedAt' => substr($post->post_date, 0, 10), 'categoryId' => !is_wp_error($terms) && $terms ? $terms[0] : 'latest',
            'summary' => $post->post_excerpt, 'post' => $post]);
    }

    /** Published catalog nodes reachable from the current public registry. */
    private static function catalogResources(): array
    {
        $resources = [];
        $visit = static function (array $node) use (&$visit, &$resources): void {
            $type = $node['type'] ?? '';
            $path = $node['path'] ?? '';
            if (in_array($type, ['category', 'series'], true) && is_string($path) && $path !== '') {
                $resources[$path] = $node;
            }
            foreach ($node['children'] ?? [] as $child) if (is_array($child)) $visit($child);
        };
        foreach (Website::catalogRoutes() as $route) {
            if (($route['type'] ?? '') === 'group' && is_array($route['node'] ?? null)) $visit($route['node']);
        }
        return $resources;
    }

    private static function normalizedCatalogName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
    }

    /** Resolve explicit relationships first; infer only for our source-managed news records. */
    private static function newsProductRelation(\WP_Post $post): ?array
    {
        $resources = self::catalogResources();
        $storedPath = trim((string) get_post_meta($post->ID, 'api_path', true));
        if ($storedPath === '') {
            $storedPath = trim((string) get_post_meta($post->ID, 'related_product_api_path', true));
        }
        if ($storedPath !== '') {
            $resource = $resources[$storedPath] ?? null;
            return is_array($resource) ? $resource : null;
        }

        $referenceId = get_post_meta($post->ID, '_sw_reference_id', true);
        $source = get_post_meta($post->ID, '_sw_reference_article', true);
        if (!is_string($referenceId) || $referenceId === '' || !is_array($source)) return null;

        $rawSku = is_string($source['sku'] ?? null) ? $source['sku'] : '';
        $sku = self::normalizedCatalogName(preg_replace('/\s+series\s*$/i', '', trim($rawSku)) ?? $rawSku);
        if ($sku !== '') {
            $matches = array_values(array_filter($resources, static function (array $resource) use ($sku): bool {
                if (($resource['type'] ?? '') !== 'series' || !is_string($resource['name'] ?? null)) return false;
                $name = preg_replace('/\s+series\s*$/i', '', trim($resource['name'])) ?? $resource['name'];
                return self::normalizedCatalogName($name) === $sku;
            }));
            if (count($matches) === 1) return $matches[0];
            if (count($matches) > 1) return null;
        }

        $title = is_string($source['title'] ?? null) ? self::normalizedCatalogName($source['title']) : '';
        if ($title === '') return null;
        $matches = array_values(array_filter($resources, static function (array $resource) use ($title): bool {
            return ($resource['type'] ?? '') === 'category' && is_string($resource['name'] ?? null)
                && self::normalizedCatalogName($resource['name']) === $title;
        }));
        return count($matches) === 1 ? $matches[0] : null;
    }

    private static function newsProductMarkup(\WP_Post $post): string
    {
        $resource = self::newsProductRelation($post);
        if (!$resource || !is_string($resource['path'] ?? null)) {
            return '<p class="editorial-product-unavailable" role="status">Product details are currently unavailable.</p>';
        }
        $path = esc_attr($resource['path']);
        if (($resource['type'] ?? '') === 'series') {
            return do_shortcode('[superworld_product_series path="' . $path . '" key="article-product" section="table" allow_query="no"]');
        }
        return do_shortcode('[superworld_product_family path="' . $path . '" key="article-product" allow_query="no"]');
    }

    private static function hasExplicitNewsProductPath(\WP_Post $post): bool
    {
        foreach (['api_path', 'related_product_api_path'] as $key) {
            $path = get_post_meta($post->ID, $key, true);
            if (is_string($path) && trim($path) !== '') return true;
        }
        return false;
    }

    private static function newsHeroImage(\WP_Post $post): string
    {
        $value = get_post_meta($post->ID, 'hero_image', true);
        $attachmentId = is_numeric($value) ? absint($value) : 0;
        if (is_array($value)) {
            $attachmentId = absint($value['ID'] ?? $value['id'] ?? 0);
        }
        $url = $attachmentId ? wp_get_attachment_image_url($attachmentId, 'large') : '';
        if (!$url && is_array($value) && is_string($value['url'] ?? null)) $url = $value['url'];
        if (!$url) $url = get_the_post_thumbnail_url($post, 'large');
        if (!is_string($url) || $url === '') return '';
        return '<figure class="news-detail-featured-image ph hero-ph image-cover"><img src="' . esc_url($url) . '" alt="' . esc_attr($post->post_title) . '" loading="eager"></figure>';
    }

    private static function newsCustomCta(\WP_Post $post): string
    {
        $rawUrl = get_post_meta($post->ID, 'cta_url', true);
        if (!is_string($rawUrl) || trim($rawUrl) === '') $rawUrl = get_post_meta($post->ID, 'custom_cta_url', true);
        $url = is_string($rawUrl) ? esc_url(trim($rawUrl), ['http', 'https', 'mailto']) : '';
        if ($url === '') return '';
        $label = get_post_meta($post->ID, 'cta_label', true);
        if (!is_string($label) || trim($label) === '') $label = get_post_meta($post->ID, 'custom_cta_label', true);
        $label = is_string($label) && trim($label) !== '' ? trim($label) : 'Learn more';
        return '<p class="editorial-custom-cta"><a class="button" href="' . $url . '">' . esc_html($label) . '</a></p>';
    }

    private static function eventStatus(\WP_Post $post, string $now): string
    {
        $override = sanitize_key((string) get_post_meta($post->ID, 'event_status', true));
        if (in_array($override, ['cancelled', 'postponed'], true)) return $override;
        if (in_array($override, ['upcoming', 'ongoing'], true)) return 'upcoming';
        if (in_array($override, ['past', 'completed'], true)) return 'past';
        $end = (string) get_post_meta($post->ID, 'event_end_datetime', true);
        if ($end === '') $end = (string) get_post_meta($post->ID, 'event_start_datetime', true);
        if ($end === '') return '';
        return $end < $now ? 'past' : 'upcoming';
    }

    public static function news(): string
    {
        $groups = Website::data()['news']['groups'];
        $categories = Website::data()['news']['categories'];
        $requested = self::parameter('category', 'latest');
        $legacy = self::category($requested);
        $group = in_array($requested, array_column($groups, 'id'), true) ? $requested : $legacy['groupId'];
        $category = self::parameter('subcategory', in_array($requested, ['csr', 'announcements', 'eol'], true) ? $requested : '');
        $allowed = array_values(array_filter($categories, static fn(array $item): bool => $group === 'latest' || $item['groupId'] === $group));
        if (!in_array($category, array_column($allowed, 'id'), true)) $category = '';
        $year = self::parameter('year');
        $query = self::parameter('q');
        $items = array_map([self::class, 'article'], get_posts(['post_type' => 'sw_news', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']));
        $years = array_unique(array_map(static fn(array $item): string => substr($item['publishedAt'], 0, 4), $items));
        rsort($years);
        if (!in_array($year, $years, true)) $year = '';
        $items = array_values(array_filter($items, static function (array $item) use ($group, $category, $year, $query): bool {
            $cat = self::category($item['categoryId']);
            return ($group === 'latest' || $cat['groupId'] === $group) && ($category === '' || $item['categoryId'] === $category)
                && ($year === '' || str_starts_with($item['publishedAt'], $year))
                && ($query === '' || str_contains(mb_strtolower(implode(' ', [$item['title'], $item['summary'], $cat['label'], $item['sku'] ?? '', $item['productCategory'] ?? ''])), mb_strtolower($query)));
        }));
        usort($items, static fn(array $a, array $b): int => strcmp($b['publishedAt'], $a['publishedAt']) ?: ((int) get_post_meta($a['id'], '_sw_reference_order', true) <=> (int) get_post_meta($b['id'], '_sw_reference_order', true)));
        $totalPages = max(1, (int) ceil(count($items) / 8));
        $page = min(max(1, (int) self::parameter('page', '1')), $totalPages);
        $selected = array_slice($items, ($page - 1) * 8, 8);
        [$dom, $xpath] = self::dom(Website::markup(Website::data()['pages']['/news']));
        $form = '<form method="get" class="news-filters" data-sw-editorial-filters><input type="hidden" name="category" value="' . esc_attr($group) . '"><select name="subcategory" aria-label="Category"><option value="">' . ($group === 'latest' ? 'All Categories' : 'ALL') . '</option>';
        foreach ($allowed as $cat) $form .= '<option value="' . esc_attr($cat['id']) . '"' . selected($category, $cat['id'], false) . '>' . esc_html($cat['label']) . '</option>';
        $form .= '</select><select name="year" aria-label="Year"><option value="">Year</option>';
        foreach ($years as $value) $form .= '<option' . selected($year, $value, false) . '>' . esc_html($value) . '</option>';
        $form .= '</select><div class="news-search"><input type="search" name="q" placeholder="Search" aria-label="Search news" value="' . esc_attr($query) . '"><button type="submit" aria-label="Search news"><span class="news-search-icon" aria-hidden="true"></span></button></div></form><a class="sw-news-reset" data-sw-editorial-reset href="' . esc_url(home_url('/news/')) . '">Reset</a>';
        self::replace($dom, $xpath->query('//*[contains(concat(" ",@class," ")," news-filters ")]')->item(0), $form);
        $cards = '';
        foreach ($selected as $item) $cards .= self::loop($item['post'], $group === 'product' ? 'product' : ($item['categoryId'] === 'brochures' ? 'resource' : 'standard'));
        $results = '<div class="' . ($group === 'product' ? 'news-list' : 'news-grid') . '">' . $cards . '</div>';
        if (!$items) $results .= '<p class="news-empty" role="status">No news matches your filters.</p>';
        if ($items) $results .= self::pagination($page, $totalPages, '/news/');
        self::inner($dom, $xpath->query('//*[@id="news-results"]')->item(0), $results);
        self::features($dom, $xpath);
        foreach ($xpath->query('//nav[contains(concat(" ",@class," ")," anchor-nav ")]//a[@href]') as $link) {
            $linkParams = [];
            parse_str((string) wp_parse_url($link->getAttribute('href'), PHP_URL_QUERY), $linkParams);
            $id = is_string($linkParams['category'] ?? null) ? $linkParams['category'] : 'latest';
            $params = ['category' => $id];
            if ($year) $params['year'] = $year;
            if ($query) $params['q'] = $query;
            $link->setAttribute('href', add_query_arg($params, home_url('/news/')));
            if ($id === $group) { $link->setAttribute('class', trim($link->getAttribute('class') . ' is-active')); $link->setAttribute('aria-current', 'page'); }
            else { $link->removeAttribute('aria-current'); $link->setAttribute('class', str_replace('is-active', '', $link->getAttribute('class'))); }
        }
        return self::main($dom);
    }

    public static function cardShortcode(array|string $attributes = []): string
    {
        $attributes = shortcode_atts(['variant' => 'standard'], $attributes);
        $post = get_post();
        return $post ? self::card($post, (string) $attributes['variant']) : '';
    }

    private static function loop(\WP_Post $post, string $variant): string
    {
        $documents = get_option('superworld_website_documents', []);
        $id = (int) ($documents['loops'][$variant] ?? $documents['templates']['loop-' . $variant] ?? 0);
        if (!$id || !class_exists('\Elementor\Plugin')) return self::card($post, $variant);
        $previous = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $post;
        setup_postdata($post);
        try {
            $document = \Elementor\Plugin::$instance->documents->get($id);
            $html = $document ? $document->get_content() : '';
        } finally {
            $GLOBALS['post'] = $previous;
            if ($previous instanceof \WP_Post) setup_postdata($previous);
        }
        return $html ?: self::card($post, $variant);
    }

    private static function card(\WP_Post $post, string $variant): string
    {
        if ($post->post_type === 'sw_event') {
            $start = (string) get_post_meta($post->ID, 'event_start_datetime', true);
            $startTimestamp = self::eventTimestamp($start);
            if ($variant === 'calendar') return '<div class="event-row"><div class="event-date"><b>' . esc_html($startTimestamp ? strtoupper(wp_date('M', $startTimestamp)) : '') . '</b><span>' . esc_html($startTimestamp ? wp_date('j', $startTimestamp) : '') . '</span></div><div><h3><a href="' . esc_url(get_permalink($post)) . '">' . esc_html($post->post_title) . '</a></h3><p>Booth no : ' . esc_html((string) get_post_meta($post->ID, 'event_booth', true)) . '</p></div></div>';
            return '<article class="event-card news-card"><div class="ph image-cover"><img src="' . esc_url(Website::assetUrl() . '/media/placeholder-310x168.svg') . '" width="310" height="168" alt="' . esc_attr($post->post_title) . '"></div><div class="news-card-body"><h3><a href="' . esc_url(get_permalink($post)) . '">' . esc_html($post->post_title) . '</a></h3><p>' . esc_html($startTimestamp ? wp_date('j F Y', $startTimestamp) : '') . '</p><p>' . esc_html((string) get_post_meta($post->ID, 'event_venue', true)) . '</p></div></article>';
        }
        $item = self::article($post);
        $title = esc_html($item['title']);
        $url = esc_url($item['href']);
        $label = esc_html(self::category($item['categoryId'])['label']);
        $date = esc_html(wp_date('j F Y', strtotime($item['publishedAt'] . ' 12:00:00')));
        $image = get_the_post_thumbnail_url($post, 'large');
        if ($variant === 'home') return '<article class="media-card home-news-card slide"><div class="ph home-news-visual image-cover"><img src="' . esc_url($image ?: Website::assetUrl() . '/media/placeholder-300x220.svg') . '" width="300" height="220" alt="' . esc_attr($item['title']) . '"><span class="home-news-tag">' . $label . '</span></div><div class="home-news-content"><h3>' . $title . '</h3><div class="home-news-footer"><a class="home-news-more" href="' . $url . '">View More<span class="sr-only">: ' . $title . '</span></a><span>' . $date . '</span></div></div></article>';
        if ($variant === 'featured') return '<article class="feature-news"><div class="ph feature-news-visual image-cover"><img src="' . esc_url($image ?: Website::assetUrl() . '/media/placeholder-660x322.svg') . '" width="660" height="322" alt="' . esc_attr($item['title']) . '"><span class="tag">' . $label . '</span></div><div class="feature-news-content"><h2>' . $title . '</h2><p>' . esc_html($item['summary']) . '</p><a class="link-arrow" href="' . $url . '">View More</a></div></article>';
        if ($variant === 'product') {
            $spec = isset($item['sku']) ? '<div class="news-list-specifications"><h3>' . esc_html($item['sku']) . '</h3><p>Dimension Range : ' . esc_html($item['dimensions'] ?? '') . '</p></div>' : '';
            return '<article class="news-list-item" data-news-search-item data-news-category="' . esc_attr($item['categoryId']) . '"><div class="ph news-list-image image-cover"><picture><source media="(max-width:560px)" srcset="' . esc_url(Website::assetUrl() . '/media/placeholder-310x168.svg') . '" width="310" height="168"><img src="' . esc_url($image ?: Website::assetUrl() . '/media/placeholder-300x220.svg') . '" width="248" height="134" alt="' . esc_attr($item['title']) . '"></picture></div><div class="news-list-copy"><h3>' . $title . '</h3><p>' . esc_html($item['summary']) . '</p></div><div class="news-list-meta"><span class="tag">' . esc_html($item['productCategory'] ?? self::category($item['categoryId'])['label']) . '</span>' . $spec . '<small>Release Date : ' . esc_html(wp_date('d/m/Y', strtotime($item['publishedAt']))) . '</small></div><a class="news-list-arrow-link" href="' . $url . '"><span class="news-list-arrow" aria-hidden="true"></span><span class="sr-only">View ' . $title . '</span></a></article>';
        }
        $file = get_post_meta($post->ID, 'news_file', true);
        if ($file === '' || $file === null || $file === false) $file = get_post_meta($post->ID, 'downloadable_file', true);
        if ($variant === 'resource' && $file) {
            $fileUrl = is_numeric($file) ? wp_get_attachment_url((int) $file) : $file;
            if (is_string($fileUrl)) $url = esc_url($fileUrl);
        }
        return '<article class="news-card" data-news-search-item data-news-category="' . esc_attr($item['categoryId']) . '"><div class="ph news-card-visual image-cover"><img src="' . esc_url($image ?: Website::assetUrl() . '/media/placeholder-300x220.svg') . '" width="300" height="220" alt="' . esc_attr($item['title']) . '"><span class="tag">' . $label . '</span></div><div class="news-card-body"><h3>' . $title . '</h3><div class="news-card-footer"><a class="link-arrow" href="' . $url . '">View More<span class="sr-only">: ' . $title . '</span></a><span>' . $date . '</span></div></div></article>';
    }

    public static function singleNews(): string
    {
        $post = get_post();
        if (!$post) return '';
        [$dom, $xpath] = self::dom(Website::markup(Website::data()['pages']['/news/radial-leaded-inductor']));
        $heading = $xpath->query('//h1')->item(0);
        $heroTitle = trim((string) get_post_meta($post->ID, 'hero_title', true));
        if ($heading) $heading->textContent = $heroTitle !== '' ? $heroTitle : $post->post_title;
        $heroPanel = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," hero-panel ") and contains(concat(" ",normalize-space(@class)," ")," compact ")]')->item(0);
        if ($heroPanel) {
            $intro = trim((string) get_post_meta($post->ID, 'hero_intro', true));
            if ($intro === '') $intro = trim((string) $post->post_excerpt);
            $introNode = $xpath->query('.//p', $heroPanel)->item(0);
            if ($introNode) self::inner($dom, $introNode, nl2br(esc_html($intro)));
            $categoryTerms = wp_get_object_terms($post->ID, 'sw_news_category', ['fields' => 'slugs']);
            if (!is_wp_error($categoryTerms) && $categoryTerms) {
                $tag = $xpath->query('.//span[contains(concat(" ",normalize-space(@class)," ")," tag ")]', $heroPanel)->item(0);
                if ($tag) $tag->textContent = self::category((string) $categoryTerms[0])['label'];
            }
        }
        $time = $xpath->query('//time')->item(0);
        if ($time) { $time->textContent = get_the_date('j F Y', $post); $time->setAttribute('datetime', get_the_date('Y-m-d', $post)); }
        $featuredImage = self::newsHeroImage($post);
        $header = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," news-detail-header ")]')->item(0);
        if ($featuredImage !== '' && $header && $header->parentNode) {
            foreach (self::nodes($dom, $featuredImage) as $node) $header->parentNode->insertBefore($node, $header->nextSibling);
        }
        $body = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," news-article-body ")]')->item(0);
        if ($body) {
            $content = $post->post_content;
            if (str_contains($content, 'news-article-body')) self::replace($dom, $body, $content);
            else self::inner($dom, $body, '<div class="container">' . wpautop(wp_kses_post($content)) . '</div>');
        }
        $cta = self::newsCustomCta($post);
        $articleBody = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," news-article-body ")]')->item(0);
        if ($cta !== '' && $articleBody) foreach (self::nodes($dom, $cta) as $node) $articleBody->appendChild($node);
        $table = $xpath->query('//*[@data-a4k-product-table]')->item(0);
        if ($table) {
            self::replace($dom, $table, self::newsProductMarkup($post));
        } elseif (self::newsProductRelation($post) !== null || self::hasExplicitNewsProductPath($post)) {
            $productMarkup = self::newsProductMarkup($post);
            $productContainer = $articleBody
                ? $xpath->query('.//div[contains(concat(" ",normalize-space(@class)," ")," container ")]', $articleBody)->item(0)
                : null;
            $productParent = $productContainer ?: $articleBody;
            if ($productParent) foreach (self::nodes($dom, '<section class="news-related-product">' . $productMarkup . '</section>') as $node) $productParent->appendChild($node);
        }
        $related = '';
        foreach (get_posts(['post_type' => 'sw_news', 'post_status' => 'publish', 'numberposts' => 6, 'post__not_in' => [$post->ID]]) as $entry) $related .= '<div class="slide">' . self::loop($entry, 'standard') . '</div>';
        self::inner($dom, $xpath->query('//section[contains(concat(" ",@class," ")," section-rule ")]//*[contains(concat(" ",@class," ")," carousel-track ")]')->item(0), $related);
        return self::main($dom);
    }

    public static function events(): string
    {
        [$dom, $xpath] = self::dom(Website::markup(Website::data()['pages']['/news/event-calendar']));
        $year = self::parameter('year'); $type = self::parameter('type'); $status = self::parameter('status'); $query = self::parameter('q');
        $statusAliases = ['ongoing' => 'upcoming', 'completed' => 'past', 'auto' => ''];
        $status = $statusAliases[$status] ?? $status;
        if (!in_array($status, ['', 'upcoming', 'past', 'cancelled', 'postponed'], true)) $status = '';
        $posts = get_posts(['post_type' => 'sw_event', 'post_status' => 'publish', 'numberposts' => -1,
            'meta_key' => 'event_start_datetime', 'orderby' => 'meta_value', 'order' => 'ASC']);
        $years = [];
        $now = current_datetime()->format('Y-m-d H:i:s');
        $posts = array_values(array_filter($posts, static function (\WP_Post $post) use ($year, $type, $status, $query, $now, &$years): bool {
            $start = (string) get_post_meta($post->ID, 'event_start_datetime', true);
            $years[] = substr($start, 0, 4);
            return (!$year || str_starts_with($start, $year)) && (!$type || has_term($type, 'sw_event_type', $post))
                && ($status === '' || self::eventStatus($post, $now) === $status)
                && (!$query || str_contains(mb_strtolower($post->post_title . ' ' . get_post_meta($post->ID, 'event_venue', true)), mb_strtolower($query)));
        }));
        $pageCount = max(1, (int) ceil(count($posts) / 8)); $page = min(max(1, (int) self::parameter('sw_page', '1')), $pageCount);
        $rows = '';
        foreach (array_slice($posts, ($page - 1) * 8, 8) as $post) {
            $start = self::eventTimestamp((string) get_post_meta($post->ID, 'event_start_datetime', true));
            $end = self::eventTimestamp((string) get_post_meta($post->ID, 'event_end_datetime', true));
            $url = esc_url(get_permalink($post));
            $registration = esc_url((string) get_post_meta($post->ID, 'event_registration_url', true), ['http', 'https']);
            $expoUrl = self::expoPageUrl($post->ID);
            $eventStatus = self::eventStatus($post, $now);
            $statusLabels = ['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled', 'postponed' => 'Postponed'];
            $statusMarkup = isset($statusLabels[$eventStatus]) ? '<p class="event-status event-status-' . esc_attr($eventStatus) . '">' . esc_html($statusLabels[$eventStatus]) . '</p>' : '';
            $rows .= '<tr data-event-search-item><td data-label="Event"><div class="ph image-cover"><picture><source media="(max-width:1024px)" srcset="' . esc_url(Website::assetUrl() . '/media/placeholder-310x168.svg') . '" width="310" height="168"><img src="' . esc_url(Website::assetUrl() . '/media/placeholder-86x64.svg') . '" width="86" height="64" alt="' . esc_attr($post->post_title) . '"></picture></div><h3 class="news-event-name"><a href="' . $url . '">' . esc_html($post->post_title) . '</a></h3>' . $statusMarkup . '</td><td data-label="Date">' . esc_html(($start ? wp_date('j M (D)', $start) : '') . ' – ' . ($end ? wp_date('j M (D)', $end) : '')) . '</td><td data-label="Location, Booth No"><strong>' . esc_html((string) get_post_meta($post->ID, 'event_venue', true)) . '</strong><br>' . esc_html((string) get_post_meta($post->ID, 'event_booth', true)) . '</td><td data-label="Exhibition website">' . ($registration !== '' ? '<a class="button" href="' . $registration . '" rel="noopener" target="_blank">Exhibition Details</a>' : '<button type="button" disabled aria-label="Exhibition website unavailable">Exhibition Details</button>') . '</td><td data-label="Our Expo Page">' . ( $expoUrl !== '' ? '<a class="button" href="' . esc_url($expoUrl) . '" target="_blank" rel="noopener noreferrer">Expo Details</a>' : '<span class="button" aria-disabled="true" title="Our Expo Page URL has not been provided.">Expo Details</span>') . '<a class="news-event-appointment" href="' . esc_url(EventAppointment::url($post->ID)) . '">Book an Appointment</a></td></tr>';
        }
        self::inner($dom, $xpath->query('//table/tbody')->item(0), $rows);
        $form = '<form class="news-filters event-filters" method="get" data-sw-editorial-filters><select name="year" aria-label="Year"><option value="">Year</option>';
        foreach (array_unique($years) as $value) $form .= '<option' . selected($year, $value, false) . '>' . esc_html($value) . '</option>';
        $form .= '</select><select name="status" aria-label="Event status"><option value="">All events</option>';
        foreach (['upcoming' => 'Upcoming events', 'past' => 'Past events', 'cancelled' => 'Cancelled events', 'postponed' => 'Postponed events'] as $value => $label) {
            $form .= '<option value="' . esc_attr($value) . '"' . selected($status, $value, false) . '>' . esc_html($label) . '</option>';
        }
        $form .= '</select><select name="type" aria-label="Event type"><option value="">All event types</option>';
        foreach (get_terms(['taxonomy' => 'sw_event_type', 'hide_empty' => false]) as $term) $form .= '<option value="' . esc_attr($term->slug) . '"' . selected($type, $term->slug, false) . '>' . esc_html($term->name) . '</option>';
        $form .= '</select><div class="news-search"><input name="q" type="search" placeholder="Search" aria-label="Search events" value="' . esc_attr($query) . '"><button type="submit" aria-label="Search events"><span class="news-search-icon" aria-hidden="true"></span></button></div></form><a data-sw-editorial-reset href="' . esc_url(home_url('/events/calendar/')) . '">Reset</a>';
        self::replace($dom, $xpath->query('//*[contains(concat(" ",@class," ")," news-filters ")]')->item(0), $form);
        $empty = $xpath->query('//*[contains(concat(" ",@class," ")," news-empty ")]')->item(0);
        if ($empty) { if ($posts) $empty->setAttribute('hidden', 'hidden'); else { $empty->removeAttribute('hidden'); $empty->textContent = 'No events match your filters.'; } }
        self::replace($dom, $xpath->query('//*[contains(concat(" ",@class," ")," pagination ")]')->item(0), self::pagination($page, $pageCount, Website::path() . '/', 'sw_page'));
        self::features($dom, $xpath);
        foreach ($xpath->query('//nav[contains(concat(" ",normalize-space(@class)," ")," anchor-nav ")]//a') as $link) {
            $label = mb_strtolower(trim(preg_replace('/\s+/', ' ', $link->textContent) ?? $link->textContent));
            $classes = preg_split('/\s+/', trim($link->getAttribute('class'))) ?: [];
            $classes = array_values(array_filter($classes, static fn(string $class): bool => $class !== '' && $class !== 'is-active'));
            if ($label === 'events & activities') {
                $classes[] = 'is-active';
                $link->setAttribute('aria-current', 'page');
            } else {
                $link->removeAttribute('aria-current');
            }
            $link->setAttribute('class', implode(' ', $classes));
        }
        return self::main($dom);
    }

    /** Featured and calendar sidebars remain attached to actual published records. */
    private static function features(\DOMDocument $dom, \DOMXPath $xpath): void
    {
        $featured = get_posts(['post_type' => 'sw_news', 'post_status' => 'publish', 'numberposts' => -1,
            'meta_key' => 'featured', 'meta_value' => '1', 'orderby' => 'date', 'order' => 'DESC']);
        usort($featured, static function (\WP_Post $left, \WP_Post $right): int {
            $leftPriority = (float) get_post_meta($left->ID, 'priority', true);
            $rightPriority = (float) get_post_meta($right->ID, 'priority', true);
            $priorityOrder = $leftPriority <=> $rightPriority;
            if ($priorityOrder !== 0) return $priorityOrder;
            $dateOrder = strcmp($right->post_date, $left->post_date);
            return $dateOrder !== 0 ? $dateOrder : ($left->ID <=> $right->ID);
        });
        $featured = array_slice($featured, 0, 3);
        $slides = '';
        foreach ($featured as $post) $slides .= '<div class="slide">' . self::loop($post, 'featured') . '</div>';
        self::inner($dom, $xpath->query('//*[contains(concat(" ",@class," ")," news-feature-carousel ")]//*[contains(concat(" ",@class," ")," carousel-track ")]')->item(0), $slides);
        $events = get_posts(['post_type' => 'sw_event', 'post_status' => 'publish', 'numberposts' => 5,
            'meta_key' => 'event_start_datetime', 'orderby' => 'meta_value', 'order' => 'ASC']);
        $cards = '';
        foreach ($events as $event) $cards .= self::loop($event, 'calendar');
        if ($cards === '') $cards = '<p>No events are currently scheduled.</p>';
        self::inner($dom, $xpath->query('//*[contains(concat(" ",@class," ")," event-list ")]')->item(0), $cards);
    }

    public static function homeNews(): string
    {
        $html = '';
        foreach (get_posts(['post_type' => 'sw_news', 'post_status' => 'publish', 'numberposts' => 6]) as $post) $html .= self::loop($post, 'home');
        return $html ?: '<p>No news is currently published.</p>';
    }

    public static function singleEvent(): string
    {
        $post = get_post(); if (!$post) return '';
        $start = self::eventTimestamp((string) get_post_meta($post->ID, 'event_start_datetime', true));
        $end = self::eventTimestamp((string) get_post_meta($post->ID, 'event_end_datetime', true));
        $dateRange = $start && $end ? wp_date('j F Y', $start) . ' – ' . wp_date('j F Y', $end) : ($start ? wp_date('j F Y', $start) : '');
        $status = self::eventStatus($post, current_datetime()->format('Y-m-d H:i:s'));
        $statusLabels = ['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled', 'postponed' => 'Postponed'];
        $statusMarkup = isset($statusLabels[$status]) ? '<p class="event-status event-status-' . esc_attr($status) . '">' . esc_html($statusLabels[$status]) . '</p>' : '';
        $venue = (string) get_post_meta($post->ID, 'event_venue', true);
        $booth = (string) get_post_meta($post->ID, 'event_booth', true);
        $location = trim((string) get_post_meta($post->ID, 'event_location', true));
        $address = trim((string) get_post_meta($post->ID, 'event_address', true));
        $locationMarkup = $location !== '' ? '<p class="event-detail-location"><strong>Location:</strong> ' . esc_html($location) . '</p>' : '';
        $addressMarkup = $address !== '' ? '<address class="event-detail-address">' . nl2br(esc_html($address)) . '</address>' : '';
        $registration = esc_url((string) get_post_meta($post->ID, 'event_registration_url', true), ['http', 'https']);
        $registrationMarkup = $registration !== '' ? '<a class="button" href="' . $registration . '" rel="noopener" target="_blank">Registration Details</a>' : '';
        $galleryValue = get_post_meta($post->ID, 'event_gallery', true);
        $galleryIds = is_array($galleryValue) ? $galleryValue : (is_numeric($galleryValue) ? [$galleryValue] : []);
        $galleryItems = '';
        foreach ($galleryIds as $galleryId) {
            $attachmentId = is_int($galleryId) || (is_string($galleryId) && ctype_digit($galleryId)) ? absint($galleryId) : 0;
            if (!$attachmentId || !wp_attachment_is_image($attachmentId)) continue;
            $image = wp_get_attachment_image($attachmentId, 'large', false, ['loading' => 'lazy']);
            if (is_string($image) && $image !== '') $galleryItems .= '<figure>' . $image . '</figure>';
        }
        $galleryMarkup = $galleryItems !== '' ? '<div class="event-gallery" aria-label="Event gallery">' . $galleryItems . '</div>' : '';
        return '<main id="main-content" class="page-main event-detail-page"><nav class="container crumb"><a href="' . esc_url(home_url('/')) . '">HOME</a> &gt; <a href="' . esc_url(home_url('/events/')) . '">EVENTS</a> &gt; <span>' . esc_html($post->post_title) . '</span></nav><div class="container"><div class="hero-panel"><div><h1>' . esc_html($post->post_title) . '</h1><p>' . esc_html($dateRange) . '</p>' . $statusMarkup . '</div></div><section class="section-sm"><h2>' . esc_html($venue) . '</h2><p>' . esc_html($booth) . '</p>' . $locationMarkup . $addressMarkup . wpautop(wp_kses_post($post->post_content)) . $galleryMarkup . '<div class="cta">' . $registrationMarkup . '<a class="button" href="' . esc_url(EventAppointment::url($post->ID)) . '">Book an Appointment</a><a class="button" href="' . esc_url(home_url('/events/calendar/')) . '">Event Calendar</a></div></section></div></main>';
    }

    private static function eventTimestamp(string $value): ?int
    {
        if ($value === '') return null;
        try {
            return (new \DateTimeImmutable($value, wp_timezone()))->getTimestamp();
        } catch (\Exception) {
            return null;
        }
    }

    private static function parameter(string $key, string $default = ''): string
    {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : $default;
    }

    private static function pagination(int $page, int $pages, string $route, string $pageKey = 'page'): string
    {
        if ($pages < 2) return '';
        $params = [];
        foreach ($_GET as $key => $value) if (is_string($value) && $key !== $pageKey) $params[sanitize_key($key)] = sanitize_text_field(wp_unslash($value));
        $html = '<nav class="pagination" aria-label="Pagination">';
        for ($number = 1; $number <= $pages; ++$number) {
            $html .= '<a href="' . esc_url(add_query_arg(array_merge($params, [$pageKey => $number]), home_url($route))) . '"' . ($number === $page ? ' class="is-active" aria-current="page"' : '') . ' aria-label="Page ' . $number . '">' . $number . '</a>';
        }
        return $html . '</nav>';
    }

    private static function dom(string $html): array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8'); $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD); libxml_clear_errors(); libxml_use_internal_errors($previous);
        return [$dom, new \DOMXPath($dom)];
    }

    private static function nodes(\DOMDocument $target, string $html): array
    {
        [$source] = self::dom('<div id="sw-import">' . $html . '</div>');
        $nodes = []; $wrapper = $source->getElementById('sw-import');
        if ($wrapper) foreach ($wrapper->childNodes as $child) $nodes[] = $target->importNode($child, true);
        return $nodes;
    }

    private static function inner(\DOMDocument $dom, ?\DOMNode $node, string $html): void
    {
        if (!$node) return;
        while ($node->firstChild) $node->removeChild($node->firstChild);
        foreach (self::nodes($dom, $html) as $child) $node->appendChild($child);
    }

    private static function replace(\DOMDocument $dom, ?\DOMNode $node, string $html): void
    {
        if (!$node || !$node->parentNode) return;
        foreach (self::nodes($dom, $html) as $child) $node->parentNode->insertBefore($child, $node);
        $node->parentNode->removeChild($node);
    }

    private static function main(\DOMDocument $dom): string
    {
        $main = $dom->getElementsByTagName('main')->item(0);
        return $main ? Website::markup($dom->saveHTML($main)) : '';
    }
}
