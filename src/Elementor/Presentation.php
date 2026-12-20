<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor;

final class Presentation
{
    private const MODULE_PATH = 'modules/elementor-presentation/';
    private const LEGACY_PLUGIN = 'superworld-elementor-native/superworld-elementor-native.php';

    public static function register(): void
    {
        // The previous release owns this request while it is still loaded.
        // A companion directory on disk does not stop Core from running alone.
        $legacyFile = realpath(WP_PLUGIN_DIR . '/' . self::LEGACY_PLUGIN);
        if ($legacyFile !== false && in_array($legacyFile, get_included_files(), true)) {
            return;
        }

        add_filter('pre_delete_post', [self::class, 'protectArchivedDocument'], 10, 2);

        if (!class_exists(\Elementor\Plugin::class)) {
            return;
        }

        spl_autoload_register(self::autoload(...));
        require_once SUPERWORLD_CORE_PATH . self::MODULE_PATH . 'integration.php';
    }

    /** Keep recovery documents in Trash through WordPress's scheduled purge. */
    public static function protectArchivedDocument(mixed $delete, \WP_Post $post): mixed
    {
        if (doing_action('wp_scheduled_delete') && $post->post_status === 'trash'
            && get_post_meta($post->ID, '_swn_cutover_archive', true) === '1') {
            return false;
        }

        return $delete;
    }

    private static function autoload(string $class): void
    {
        $prefix = 'Superworld\\ElementorNative\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $name = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $name) !== 1) {
            return;
        }

        $file = SUPERWORLD_CORE_PATH . self::MODULE_PATH . 'src/' . $name . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
}
