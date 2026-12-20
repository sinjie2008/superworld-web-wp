<?php
defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1>Public Route Management</h1>
    <?php if (isset($_GET['updated'])): ?><div class="notice notice-success is-dismissible"><p>Settings saved.</p></div><?php endif; ?>
    <?php self::form($tab, $config, 'master'); ?>
        <p><strong>Master Switch</strong> &nbsp;
        <label><input type="checkbox" name="enabled" <?php checked($config['enabled']); ?>> Enable restrictions and redirects</label>
        <?php submit_button('Apply', 'secondary', 'submit', false); ?></p>
        <p class="description">Switching off keeps all saved rules. Noindex, discussion settings, forms and the sitemap remain active.</p>
    </form>
    <nav class="nav-tab-wrapper" aria-label="Public Route Management">
        <?php foreach (self::TABS as $id => $label): ?>
            <a class="nav-tab <?php echo $tab === $id ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::url($id)); ?>"><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($tab === 'settings'): ?>
        <h2>Discussion and site status</h2>
        <?php self::form($tab, $config, 'settings'); ?>
            <p><label><input type="checkbox" name="comments" <?php checked($config['comments']); ?>> Disable Comments</label></p>
            <p><label><input type="checkbox" name="pings" <?php checked($config['pings']); ?>> Disable Pingbacks &amp; Trackbacks</label></p>
            <p class="description">Applies to existing and new public content. Turning a switch off restores native discussion controls.</p>
            <?php submit_button('Save Settings'); ?>
        </form>
        <p><strong>Public registration</strong> &nbsp; <?php echo get_option('users_can_register') ? 'Enabled' : 'Disabled'; ?> · <a href="<?php echo esc_url(admin_url('options-general.php')); ?>">General Settings</a></p>
        <p><strong>WordPress Sitemap</strong> &nbsp; <?php if (wp_sitemaps_get_server()->sitemaps_enabled()): ?>
            <a href="<?php echo esc_url(get_sitemap_url('index')); ?>">Enabled</a>
        <?php else: ?>Disabled<?php endif; ?></p>
        <p><strong>Catalogue sitemap</strong> &nbsp;
        <?php if (isset(wp_get_sitemap_providers()['superworld'])): ?>
            <a href="<?php echo esc_url(get_sitemap_url('superworld')); ?>">Registered</a>
        <?php else: ?>Inactive<?php endif; ?></p>
    <?php else:
        $redirect = $tab === 'redirects';
        $rule = $config[$tab][$edit] ?? ['enabled'=>true];
        $label = $redirect ? 'Redirect' : 'Route';
    ?>
        <h2><?php echo esc_html(($edit ? 'Edit ' : 'Add ') . $label); ?></h2>
        <?php self::form($tab, $config, 'save', $edit); ?>
            <p><label>Source <input class="regular-text" type="text" name="source" placeholder="/path/" value="<?php echo esc_attr($edit); ?>" required></label>
            <?php if ($redirect): ?>
                <label>301 destination <input class="regular-text" type="text" name="destination" placeholder="/final-path/" value="<?php echo esc_attr($rule['destination'] ?? ''); ?>" required></label>
            <?php else: ?>
                <label>Action <select name="decision"><option value="allow">Allow</option><option value="404" <?php selected($rule['action'] ?? '', '404'); ?>>404</option></select></label>
                <label><input type="checkbox" name="noindex" <?php checked(!empty($rule['noindex'])); ?>> Noindex</label>
            <?php endif; ?>
            <label><input type="checkbox" name="enabled" <?php checked($rule['enabled']); ?>> Enabled</label></p>
            <p class="description"><?php echo $redirect ? 'Use exact site paths. Choose a final destination that returns HTTP 200 without another redirect.' : 'Use /path/ for an exact match or /path/* for descendants. Allow keeps WordPress permissions and publication status.'; ?></p>
            <p><?php submit_button($edit ? 'Save Changes' : 'Add ' . $label, 'primary', 'submit', false); ?>
            <?php if ($edit): ?><a href="<?php echo esc_url(self::url($tab)); ?>">Cancel</a><?php endif; ?></p>
        </form>
        <form method="get">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE); ?>">
            <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
            <p><input type="search" name="s" aria-label="Search rules" value="<?php echo esc_attr($search); ?>">
            <?php submit_button('Search ' . self::TABS[$tab], 'secondary', 'submit', false); ?></p>
        </form>
        <table class="widefat striped">
            <thead><tr><th>Source</th><th><?php echo $redirect ? '301 destination' : 'Action'; ?></th><th>Status</th><th>Manage</th></tr></thead>
            <tbody>
            <?php $found = false;
            foreach ($config[$tab] as $key => $item):
                $value = $redirect ? $item['destination'] : ucfirst($item['action']) . ($item['noindex'] ? ' · Noindex' : '');
                if ($search && stripos($key . ' ' . $value, $search) === false) continue;
                $found = true; ?>
                <tr><td><code><?php echo esc_html($key); ?></code></td><td><?php echo esc_html($value); ?></td><td><?php echo $item['enabled'] ? 'Enabled' : 'Disabled'; ?></td>
                <td><?php self::form($tab, $config, '', $key); ?>
                    <a class="button" href="<?php echo esc_url(self::url($tab, ['edit'=>rawurlencode($key)])); ?>">Edit</a>
                    <button class="button" name="operation" value="toggle"><?php echo $item['enabled'] ? 'Disable' : 'Enable'; ?></button>
                    <button class="button-link-delete" name="operation" value="remove">Remove</button>
                </form></td></tr>
            <?php endforeach;
            if (!$found): ?><tr><td colspan="4">No matching rules.</td></tr><?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <h2>Route Tester</h2>
    <form method="get">
        <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE); ?>">
        <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
        <label>Public path <input type="text" name="test" class="regular-text" value="<?php echo esc_attr($test); ?>" placeholder="/path/" required></label>
        <?php submit_button('Test Route', 'secondary', 'submit', false); ?>
    </form>
    <?php if ($test !== ''): ?>
        <div class="card"><?php foreach (self::test($test, $config) as $name => $value): ?>
            <p><strong><?php echo esc_html($name); ?></strong> &nbsp; <?php echo esc_html((string) $value); ?></p>
        <?php endforeach; ?></div>
    <?php endif; ?>
</div>
