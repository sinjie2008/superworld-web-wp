<?php
declare(strict_types=1);

namespace Superworld\Core\Core;

use Superworld\Core\Sync\Connection;
use Superworld\Core\Sync\ResilientApi;
use Superworld\Core\Api\ProductApiInterface;
use Superworld\Core\Controllers\DiagnosticsController;
use Superworld\Core\Elementor\Integration;
use Superworld\Core\Fields\EditorialFields;
use Superworld\Core\PostTypes\EditorialPostTypes;
use Superworld\Core\Rest\CatalogRoutes;
use Superworld\Core\Rest\SpecificationRoutes;
use Superworld\Core\Services\FixtureProductApi;
use Superworld\Core\Shortcodes\CatalogShortcodes;
use Superworld\Core\Shortcodes\ProductComponents;
use Superworld\Core\Shortcodes\SpecificationShortcode;
use Superworld\Core\Shortcodes\FormShortcodes;
use Superworld\Core\Forms\Repository;
use Superworld\Core\Forms\Attachments;
use Superworld\Core\Forms\Routes;
use Superworld\Core\Forms\Admin;
use Superworld\Core\Forms\Privacy;

final class Plugin
{
    public function register(): void
    {
        Installer::maybeUpgrade();
        $database = self::syncAdmin();
        $submissions = new Repository();
        $attachments = new Attachments();
        $forms = get_option(Installer::ERROR) && !Installer::formsReady() ? null : new Admin($submissions, $attachments);
        \Superworld\Core\Website\AdminMenu::register($database, $forms);
        \Superworld\Core\Website\Website::register();
        \Superworld\Core\PublicRoutes\Module::register();
        $database->register();
        $api = self::api();
        $assets = new Assets();
        EditorialPostTypes::register();
        EditorialFields::register();
        Integration::register();
        \Superworld\Core\Elementor\Native\Module::register();
        $assets->registerHooks();
        (new CatalogShortcodes($api, $assets))->register();
        (new ProductComponents($assets))->register();
        (new SpecificationShortcode($assets))->register();
        (new CatalogRoutes($api))->register();
        (new SpecificationRoutes($api))->register();
        (new DiagnosticsController())->register();

        if (!$forms) return;
        (new FormShortcodes($assets))->register();
        (new Routes($api))->register();
        $forms->register();
        (new Privacy($submissions, $attachments))->register();
    }

    public static function api(): ProductApiInterface
    {
        static $instances = [];
        $connection = Connection::active();
        $legacy = $connection->mode === 'legacy';
        if ($legacy && defined('SUPERWORLD_API_MODE') && SUPERWORLD_API_MODE === 'fixture'
            && wp_get_environment_type() !== 'production') {
            $api = new FixtureProductApi(SUPERWORLD_CORE_PATH . 'tests/fixtures/public-api-v1/');
            $filter = apply_filters('superworld_core/api', $api);
            return $filter instanceof ProductApiInterface ? $filter : $api;
        }
        $key = $connection->store()->source() . ':' . $connection->mode . ':' . $connection->timeout . ':' . $connection->cooldown;
        if (!isset($instances[$key])) {
            $client = $connection->client($legacy);
            $filtered = apply_filters('superworld_core/api', $client);
            $instances[$key] = new ResilientApi($filtered instanceof ProductApiInterface ? $filtered : $client,
                $connection->store(), $connection);
        }
        return $instances[$key];
    }

    public static function syncService(): \Superworld\Core\Sync\SyncService
    {
        return new \Superworld\Core\Sync\SyncService(Connection::active());
    }

    public static function syncAdmin(): \Superworld\Core\Sync\Admin
    {
        return new \Superworld\Core\Sync\Admin();
    }
}
