<?php
/** Run using: wp eval-file apply-elementor.php DOCUMENT_ID [check|apply] */
if (!function_exists('get_post_meta')) {
    throw new RuntimeException('Run through WordPress WP-CLI.');
}
$id = filter_var($args[0] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$mode = $args[1] ?? 'check';
if (!$id || !in_array($mode, ['check','apply'], true)) { throw new RuntimeException('Expected a positive Elementor document ID and check or apply.'); }
$before = get_post_meta($id, '_elementor_data', true);
$nodes = json_decode($before, true, 512, JSON_THROW_ON_ERROR);
$found = 0;
$changed = 0;
$walk = static function (array &$children) use (&$walk, &$found, &$changed): void {
    foreach ($children as &$node) {
        $image = $node['settings']['image']['value']['src']['value'] ?? [];
        if (($image['name'] ?? '') === 'swn-product-image' && ($image['settings']['field']['value'] ?? '') === 'catalog-hero-desktop') {
            $found++;
            $path = $image['settings']['prefer_fallback_for_category']['value'] ?? '';
            if ($path !== '' && $path !== 'general-products/magnetic-components') {
                throw new RuntimeException('Found an override for a different category; nothing changed.');
            }
            if ($path !== '') {
                unset($node['settings']['image']['value']['src']['value']['settings']['prefer_fallback_for_category']);
                $changed++;
            }
        }
        if (!empty($node['elements'])) $walk($node['elements']);
    }
};
$walk($nodes);
if ($found !== 1) throw new RuntimeException('Expected exactly one desktop catalog image binding; nothing changed.');
if (!$changed) { echo "No Magnetic Components override remains.\n"; return; }
if ($mode === 'check') { echo "Pending: clear only the Magnetic Components desktop image override.\n"; return; }
$backup = tempnam(sys_get_temp_dir(), 'swn-elementor-');
if (!$backup || file_put_contents($backup, $before, LOCK_EX) !== strlen($before)) throw new RuntimeException('Cannot save document backup.');
if (!update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($nodes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), $before)) {
    throw new RuntimeException('Document update failed or document changed concurrently. Backup: ' . $backup);
}
delete_post_meta($id, '_elementor_element_cache');
clean_post_cache($id);
echo 'Desktop override cleared. Backup: ' . $backup . PHP_EOL;
