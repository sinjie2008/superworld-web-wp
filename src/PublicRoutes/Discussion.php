<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

/** Enforce discussion policy at read and submission time without rewriting history. */
final class Discussion
{
    public static function register(): void
    {
        $config = Policy::settings();
        $comments = $config['comments'];
        $pings = $config['pings'];
        if (!$comments && !$pings) return;

        add_action('init', static function () use ($comments, $pings): void {
            foreach (get_post_types(['public'=>true]) as $type) {
                if ($comments) remove_post_type_support($type, 'comments');
                if ($pings) remove_post_type_support($type, 'trackbacks');
            }
        }, 100);
        if ($comments) {
            add_filter('comments_open', [self::class, 'closed'], PHP_INT_MAX, 2);
            add_filter('pre_option_default_comment_status', static fn() => 'closed');
        }
        if ($pings) {
            add_filter('pings_open', [self::class, 'closed'], PHP_INT_MAX, 2);
            add_filter('pre_option_default_ping_status', static fn() => 'closed');
            add_filter('pre_option_default_pingback_flag', static fn() => '0');
            remove_action('do_all_pings', 'do_all_pingbacks');
            remove_action('do_all_pings', 'do_all_trackbacks');
            add_filter('wp_headers', static function (array $headers): array {
                unset($headers['X-Pingback']);
                return $headers;
            });
            add_filter('xmlrpc_methods', static function (array $methods): array {
                unset($methods['pingback.ping'], $methods['pingback.extensions.getPingbacks']);
                return $methods;
            });
        }
        add_filter('pre_comment_approved', static function ($approved, array $data) use ($comments, $pings) {
            $blocked = match ($data['comment_type'] ?? '') {
                'pingback', 'trackback' => $pings,
                '', 'comment' => $comments,
                default => false,
            };
            if ($blocked && !self::closed(true, (int) ($data['comment_post_ID'] ?? 0))) {
                return new \WP_Error('comment_closed', 'Discussion is closed.', ['status'=>403]);
            }
            return $approved;
        }, PHP_INT_MAX, 2);
    }

    public static function closed(bool $open, int $id): bool
    {
        $type = $id ? get_post_type_object((string) get_post_type($id)) : null;
        return $open && $type && !$type->public;
    }
}
