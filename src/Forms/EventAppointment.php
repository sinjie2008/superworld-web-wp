<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Shortcodes\ProductComponents;

/** The location option carries only an identifier. All display and saved values come from the CPT. */
final class EventAppointment
{
    public const UNAVAILABLE = 'This event is unavailable or has ended. Please choose an upcoming event from the calendar.';

    public static function url(int $id, string $destination = '', bool $detailLink = false): string
    {
        [$url, $fragment] = array_pad(explode('#', $destination, 2), 2, null);
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        if ($detailLink) {
            parse_str($query, $params);
            if (FormConfig::normalize($params['type'] ?? null) !== 'book-appointment') return $destination;
        }

        $base = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        // Elementor may store a site-relative link or an installation-prefixed path.
        if ($path !== '' && !str_starts_with($path, '//') && !wp_parse_url($path, PHP_URL_SCHEME)
            && !str_starts_with($path, $base . '/')) {
            $path = home_url('/' . ltrim($path, '/'));
        }
        // Validate the destination independently of query values that redirect sanitization can change.
        $path = ProductComponents::localUrl(wp_validate_redirect($path, ''), '');
        if ($path === '') {
            if ($detailLink) return $destination; // Leave external exhibition links alone.
            $path = home_url('/support/');
            $query = '';
            $fragment = null;
        }

        // Keep repeated keys, dotted names and their original encoding intact.
        $args = [];
        foreach (explode('&', $query) as $part) {
            $key = urldecode(explode('=', $part, 2)[0]);
            if ($part !== '' && !preg_match('/^(?:event|type)(?:\[|$)/', $key)) $args[] = $part;
        }
        $args[] = 'type=book-appointment';
        $post = get_post($id);
        if ($post && $post->post_type === 'sw_event' && $post->post_status === 'publish') {
            $args[] = 'event=' . rawurlencode(rawurldecode($post->post_name));
        }
        return $path . '?' . implode('&', $args) . ($fragment === null ? '' : '#' . $fragment);
    }

    /** Return a public, currently bookable record or the same failure for every unavailable event. */
    public static function resolve(mixed $slug): ?array
    {
        if (!is_string($slug) || strlen($slug) > 200 || !preg_match('/\A[\pL\pM\pN_-]+\z/u', $slug)) return null;
        $post = get_page_by_path($slug, OBJECT, ['sw_event']);
        if (!$post || $post->post_type !== 'sw_event' || $post->post_status !== 'publish'
            || $post->post_password !== '' || rawurldecode($post->post_name) !== $slug) return null;

        $meta = static function (string $key) use ($post): string {
            $value = get_post_meta($post->ID, 'event_' . $key, true);
            return is_scalar($value) ? trim((string) $value) : '';
        };
        if (in_array($meta('status'), ['past', 'completed', 'cancelled', 'postponed'], true)) return null;
        $start = self::date($meta('start_datetime'));
        $end = self::date($meta('end_datetime'), true);
        if (!$start || !$end || $end < $start || $end < current_datetime()) return null;

        $title = sanitize_text_field($post->post_title);
        if ($title === '') return null;
        $place = '';
        foreach (['venue', 'location', 'address'] as $key) {
            $part = sanitize_text_field($meta($key));
            if ($part === '' || stripos($place, $part) !== false) continue;
            $place = $place === '' || stripos($part, $place) !== false ? $part : $place . ', ' . $part;
        }
        return [
            'event_id' => $post->ID, 'event_slug' => $slug, 'event_title' => $title,
            'appointment_location' => $place, 'event_booth' => sanitize_text_field($meta('booth')),
            'event_start' => $start->format('Y-m-d'), 'event_end' => $end->format('Y-m-d'),
        ];
    }

    private static function date(string $raw, bool $end = false): ?\DateTimeImmutable
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?\z/', $raw)) return null;
        if (strlen($raw) === 10) $raw .= $end ? ' 23:59:59' : ' 00:00:00';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, wp_timezone());
        return $date && $date->format('Y-m-d H:i:s') === $raw ? $date : null;
    }
}
