<?php
declare(strict_types=1);

namespace Superworld\Core\Controllers;

use Superworld\Core\Api\CacheService;
use Superworld\Core\Sync\Connection;
use Superworld\Core\Website\AdminMenu;

final class DiagnosticsController
{
    public function register(): void
    {
        add_action('admin_init', [$this, 'checkHealth']);
        // Keep the protected action for existing integrations and already-open forms.
        add_action('admin_post_superworld_cache_clear', [$this, 'clear']);
    }

    public function clear(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'superworld-core'), '', ['response' => 403]);
        }
        check_admin_referer('superworld_cache_clear');
        CacheService::invalidate();
        wp_safe_redirect(AdminMenu::url(AdminMenu::DATABASE, 'api', ['cleared' => 1]));
        exit;
    }

    public function checkHealth(): void
    {
        if (AdminMenu::currentGroup() !== AdminMenu::DATABASE || AdminMenu::tab(AdminMenu::DATABASE) !== 'api'
            || !current_user_can('manage_options')) return;

        if (isset($_POST['superworld_health'])) {
            // Check before admin-header.php sends output, so an invalid nonce returns HTTP 403.
            check_admin_referer('superworld_health');
            $active = Connection::active();
            try {
                // The website client can answer from a local snapshot even during an outage.
                $health = $active->client($active->mode === 'legacy')->request('health');
            } catch (\Throwable) {
                $health = new \WP_Error('superworld_health', __('Could not contact the active API.', 'superworld-core'));
            }
            $failed = is_wp_error($health);
            $message = $failed
                ? sprintf(__('API health check failed. %s', 'superworld-core'), $health->get_error_message())
                : __('API health check passed.', 'superworld-core');
        } elseif (($_GET['cleared'] ?? '') === '1') {
            $failed = false;
            $message = __('Catalog cache invalidated.', 'superworld-core');
        } else {
            return;
        }
        add_action('admin_notices', static function () use ($failed, $message): void {
            wp_admin_notice(esc_html($message), ['type' => $failed ? 'error' : 'success']);
        });
    }
}
