<?php
declare(strict_types=1);

/** @var array $settings */
/** @var \Superworld\Core\Elementor\Native\Widgets\CommunicationWidget $this */
$systems = is_array($settings['systems'] ?? null) ? $settings['systems'] : [];
$applications = is_array($settings['applications'] ?? null) ? $settings['applications'] : [];
$mappings = is_array($settings['mappings'] ?? null) ? $settings['mappings'] : [];
$seriesRows = is_array($settings['series'] ?? null) ? $settings['series'] : [];
$hotspots = is_array($settings['hotspots'] ?? null) ? $settings['hotspots'] : [];
$rootId = 'swc-comm-' . sanitize_html_class($this->get_id());
$liveRules = [];
$searchAction = $this->action_label($settings, 'search');
$supportAction = $this->action_label($settings, 'support');
foreach ($settings['catalog_family_rules'] ?? [] as $rule) {
    $label = trim((string) ($rule['label'] ?? ''));
    $category = trim((string) ($rule['category'] ?? ''));
    $term = trim((string) ($rule['term'] ?? ''));
    $mode = $rule['mode'] ?? '';
    if ($label === '') {
        continue;
    }
    if ($mode === 'support') {
        $liveRules[$label] = ['support' => true];
    } elseif ($term !== '' && \Superworld\Core\Api\RequestValidator::isPath($category)) {
        $liveRules[$label] = ['category' => $category] + match ($mode) {
            'exact' => ['exact' => preg_split('/\R/u', $term)],
            'numbered' => ['prefix' => $term, 'numbered' => true],
            default => ['prefix' => $term],
        };
    }
}
$keyValue = static fn ($value, string $fallback = ''): string => sanitize_key(is_scalar($value) ? (string) $value : $fallback);
$textValue = static fn ($value, string $fallback = ''): string => is_scalar($value) ? (string) $value : $fallback;
$numberValue = static fn ($value, float $fallback): float => is_numeric($value) ? (float) $value : $fallback;
$uniqueIdentity = static function (array $row, int $index, array &$seen, string $prefix): string {
    $base = sanitize_key(is_string($row['_id'] ?? null) ? $row['_id'] : '') ?: $prefix . '-' . $index;
    $seen[$base] = ($seen[$base] ?? 0) + 1;
    return $base . ($seen[$base] > 1 ? '-' . $seen[$base] : '');
};

$renderHotspots = static function (array $rows, ?array $art = null) use ($keyValue, $textValue, $numberValue): void {
    foreach ($rows as $index => $hotspot) {
        $app = $keyValue($hotspot['app_key'] ?? null);
        $label = $textValue($hotspot['label'] ?? null, 'Application Area');
        $x = max(0, min(100, $numberValue($hotspot['x'] ?? null, 50)));
        $y = max(0, min(100, $numberValue($hotspot['y'] ?? null, 50)));
        $number = (string) ($index + 1);
        $side = $keyValue($hotspot['side'] ?? null, 'left') === 'right' ? 'right' : 'left';
        if ($art) {
            // These dimensions describe the editable diagram frame, not the attachment.
            $fit = min(1320 / $art['width'], 583 / $art['height']) * .92;
            $x = round(50 + ($x - 50) * $art['width'] * $fit / 1320, 4);
            $y = round(50 + ($y - 50) * $art['height'] * $fit / 583, 4);
            ?>
            <button class="hotspot-link sw-circuit-marker" type="button" tabindex="-1"
                aria-label="<?php echo esc_attr($number . '. ' . $label); ?>"
                data-open-card="<?php echo esc_attr($app); ?>" data-sw-label="<?php echo esc_attr($label); ?>"
                data-sw-short="<?php echo esc_attr($textValue($hotspot['short_label'] ?? null)); ?>"
                data-sw-callout="<?php echo esc_attr($textValue($hotspot['callout'] ?? null)); ?>"
                style="--sw-marker-x:<?php echo esc_attr((string) $x); ?>%;--sw-marker-y:<?php echo esc_attr((string) $y); ?>%"><?php echo esc_html($number); ?></button>
            <?php
            continue;
        }
        ?>
        <button class="hotspot-link hotspot-<?php echo esc_attr($side); ?>" type="button"
            data-open-card="<?php echo esc_attr($app); ?>" aria-label="Open <?php echo esc_attr($label); ?>"
            style="--hotspot-x:<?php echo esc_attr((string) $x); ?>%;--hotspot-y:<?php echo esc_attr((string) $y); ?>%"><?php echo esc_html($number); ?></button>
        <?php
    }
};
$systemIds = [];
$selectionKeys = [];
$systemIdentities = [];
foreach ($systems as $index => $system) {
    if (!is_array($system)) { continue; }
    $sourceKey = $keyValue($system['key'] ?? null, 'system-' . $index);
    $identity = $uniqueIdentity($system, (int) $index, $systemIds, 'system');
    $selection = $sourceKey !== '' ? $sourceKey : 'system-' . $identity;
    if (isset($selectionKeys[$selection])) { $selection .= '-' . $identity; }
    $candidate = $selection;
    $suffix = 2;
    while (isset($selectionKeys[$selection])) { $selection = $candidate . '-' . $suffix++; }
    $selectionKeys[$selection] = true;
    $systemIdentities[$index] = ['identity' => $identity, 'key' => $sourceKey, 'selection' => $selection];
}
$this->open_root();
?>
<div class="container">
    <?php $this->render_heading($settings, true); ?>
    <div class="communication-explorer" id="superworld_electronics_applications_communication_find_the_right_series_by_communication_system" data-communication-explorer
        <?php
        if ($searchAction !== '') { echo 'data-swn-search-label="' . esc_attr($searchAction) . '" '; }
        if ($supportAction !== '') { echo 'data-swn-support-label="' . esc_attr($supportAction) . '" '; }
        if ($liveRules) : ?>data-sw-application-rules="<?php echo esc_attr(wp_json_encode($liveRules)); ?>"<?php endif; ?>>
        <div class="system-tabs-nav" role="tablist" aria-label="Communication systems">
            <?php foreach ($systems as $index => $system) :
                if (!is_array($system)) { continue; }
                $key = $systemIdentities[$index]['key'];
                $identity = $systemIdentities[$index]['identity'];
                $tabId = $rootId . '-tab-' . $identity;
                $panelId = $rootId . '-panel-' . $identity;
                ?>
                <button class="system-tab-btn" id="<?php echo esc_attr($tabId); ?>" type="button" role="tab" data-system="<?php echo esc_attr($systemIdentities[$index]['selection']); ?>" data-system-key="<?php echo esc_attr($key); ?>" aria-controls="<?php echo esc_attr($panelId); ?>" aria-selected="false" tabindex="-1"><?php echo esc_html(is_scalar($system['title'] ?? null) ? (string) $system['title'] : ''); ?></button>
            <?php endforeach; ?>
        </div>
        <?php foreach ($systems as $index => $system) :
            if (!is_array($system)) { continue; }
            $systemKey = $systemIdentities[$index]['key'];
            $systemIdentity = $systemIdentities[$index]['identity'];
            $panelId = $rootId . '-panel-' . $systemIdentity;
            $image = $this->media_url($system['image'] ?? '');
            $systemTitle = $textValue($system['title'] ?? null);
            $attachmentId = (int) ($system['image']['id'] ?? 0);
            $metadata = ($settings['diagram_callouts'] ?? '') === 'yes' && $attachmentId > 0
                ? wp_get_attachment_metadata($attachmentId)
                : false;
            $useCallouts = !empty($metadata['width']) && !empty($metadata['height']);

            $systemApps = array_values(array_filter($applications, static fn ($app) => $keyValue($app['system_key'] ?? null) === $systemKey));
            $systemHotspots = array_values(array_filter($hotspots, static fn ($hotspot) => $keyValue($hotspot['system_key'] ?? null) === $systemKey));
            ?>
            <section class="system-panel" id="<?php echo esc_attr($panelId); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr($rootId . '-tab-' . $systemIdentity); ?>" data-system-panel="<?php echo esc_attr($systemIdentities[$index]['selection']); ?>" data-system-key="<?php echo esc_attr($systemKey); ?>" hidden>

                <?php if ($useCallouts) : ?>
                    <div class="system-hotspot-stage has-system-image sw-circuit-diagram"
                        data-sw-diagram-key="<?php echo esc_attr($systemTitle . ' component key'); ?>">
                        <div class="system-hotspot-image has-image sw-circuit-art">
                            <?php
                            echo wp_get_attachment_image($attachmentId, 'full', false, ['alt' => $textValue($system['image_alt'] ?? null, 'Application system diagram')]);
                            $renderHotspots($systemHotspots, $metadata);
                            ?>
                        </div>
                    </div>
                <?php else : ?>
                <div class="system-hotspot-stage<?php echo $image !== '' ? ' has-system-image' : ''; ?>">
                    <div class="hotspot-title">Hotspot Image — <?php echo esc_html($systemTitle); ?></div>
                    <div class="system-hotspot-image<?php echo $image !== '' ? ' has-image' : ''; ?>">
                        <?php if ($image !== '') : ?><img src="<?php echo esc_url($image); ?>" alt="<?php echo esc_attr($textValue($system['image_alt'] ?? null, 'Application system diagram')); ?>" loading="lazy" /><?php else : ?><span><?php echo esc_html($systemTitle . ' Application Image Placeholder'); ?></span><?php endif; ?>
                    </div>
                    <?php $renderHotspots($systemHotspots); ?>
                    <p class="hotspot-caption"><?php foreach ($systemHotspots as $hotspotIndex => $hotspot) : ?><?php echo esc_html((string) ($hotspotIndex + 1) . ' ' . $textValue($hotspot['label'] ?? null)); ?><?php echo $hotspotIndex < count($systemHotspots) - 1 ? ' / ' : ''; ?><?php endforeach; ?></p>
                </div>
                <?php endif; ?>
                <div class="accordion-toolbar">
                    <button class="system-action-btn" type="button" data-show-all><?php echo esc_html($this->action_label($settings, 'expand', 'Show All')); ?></button><button class="system-action-btn is-outline" type="button" data-collapse-all><?php echo esc_html($this->action_label($settings, 'collapse', 'Collapse All')); ?></button>
                </div>
                <div class="subapp-list">
                    <?php $appIds = []; foreach ($systemApps as $appIndex => $app) :
                        $appKey = $keyValue($app['key'] ?? null, 'application-' . $appIndex);
                        $appTitle = $textValue($app['title'] ?? null);
                        $appType = $textValue($app['type'] ?? null);
                        $appDescription = $textValue($app['description'] ?? null);
                        $appDesignNeed = $textValue($app['design_need'] ?? null);
                        $appImage = $this->media_url($app['image'] ?? '');
                        $appLink = is_array($app['link'] ?? null) ? $app['link'] : [];
                        $appMappings = array_values(array_filter($mappings, static fn ($mapping) => $keyValue($mapping['system_key'] ?? null) === $systemKey && $keyValue($mapping['app_key'] ?? null) === $appKey));
                        $appIdentity = $uniqueIdentity($app, (int) $appIndex, $appIds, 'application');
                        $cardId = $rootId . '-card-' . $systemIdentity . '-' . $appIdentity;
                        ?>
                        <article class="subapp-card<?php echo $appIndex === 0 ? ' is-open' : ''; ?>" id="<?php echo esc_attr($cardId); ?>" data-subapp-card data-app-key="<?php echo esc_attr($appKey); ?>">
                            <div class="subapp-summary">
                                <button class="subapp-trigger" type="button" aria-expanded="<?php echo $appIndex === 0 ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr($cardId . '-panel'); ?>">
                                    <span class="subapp-no"><?php echo esc_html(str_pad((string) ($appIndex + 1), 2, '0', STR_PAD_LEFT)); ?></span>
                                    <?php if ($appImage !== '') : ?><img class="subapp-image" src="<?php echo esc_url($appImage); ?>" alt="" loading="lazy" /><?php else : ?><span class="subapp-image">IMAGE</span><?php endif; ?>
                                    <span class="subapp-title"><h3><?php echo esc_html($appTitle); ?></h3><?php if ($appType !== '') : ?><small class="subapp-type"><?php echo esc_html($appType); ?></small><?php endif; ?></span>
                                    <span class="subapp-desc"><?php echo esc_html($appDescription); ?></span>
                                </button>
                                <div class="subapp-actions">
                                    <?php if ($liveRules) : ?><a class="system-action-btn bundle-btn" aria-disabled="true"><?php echo esc_html($this->action_label($settings, 'bundle', 'View Bundle')); ?></a>
                                    <?php elseif (!empty($appLink['url'])) : ?><a class="system-action-btn bundle-btn" <?php echo $this->link_attributes($appLink); ?>><?php echo esc_html($this->action_label($settings, 'bundle', 'View Bundle')); ?></a><?php else : ?><span class="system-action-btn bundle-btn" aria-disabled="true"><?php echo esc_html($this->action_label($settings, 'bundle', 'View Bundle')); ?></span><?php endif; ?>
                                    <button class="accordion-icon" type="button" aria-label="Toggle <?php echo esc_attr($appTitle); ?>" aria-expanded="<?php echo $appIndex === 0 ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr($cardId . '-panel'); ?>"><?php echo $appIndex === 0 ? '−' : '+'; ?></button>
                                </div>
                            </div>
                            <div class="subapp-panel<?php echo $appIndex === 0 ? ' is-open' : ''; ?>" id="<?php echo esc_attr($cardId . '-panel'); ?>" <?php echo $appIndex === 0 ? '' : 'hidden'; ?>>
                                <div class="subapp-panel-grid">
                                    <div class="design-block panel-block"><h4>Design Need</h4><p><?php echo esc_html($appDesignNeed); ?></p></div>
                                    <div><h4 class="mapping-title">Component / Series Mapping</h4>
                                    <?php if ($appMappings) : ?>
                                    <div class="mapping-list">
                                        <?php $mappingIds = []; foreach ($appMappings as $mappingIndex => $mapping) :
                                            $mappingKey = $keyValue($mapping['key'] ?? null, $appKey . '-map-' . $mappingIndex);
                                            $mappingIdentity = $uniqueIdentity($mapping, (int) $mappingIndex, $mappingIds, 'mapping');
                                            $component = $textValue($mapping['component'] ?? null);
                                            $mappingDescription = $textValue($mapping['description'] ?? null);
                                            $mappingImage = $this->media_url($mapping['image'] ?? '');
                                            $choices = array_values(array_filter($seriesRows, static fn ($choice) => $keyValue($choice['mapping_key'] ?? null) === $mappingKey));
                                            $choiceIds = [];
                                            $choiceElementIds = [];
                                            foreach ($choices as $choiceIndex => $choice) {
                                                $choiceElementIds[$choiceIndex] = $rootId . '-series-' . $systemIdentity . '-' . $appIdentity . '-' . $mappingIdentity . '-' . $uniqueIdentity($choice, (int) $choiceIndex, $choiceIds, 'series');
                                            }
                                            ?>
                                            <div class="mapping-row" data-mapping-row>
                                                <?php if ($mappingImage !== '') : ?><img class="component-image" src="<?php echo esc_url($mappingImage); ?>" alt="" loading="lazy" /><?php else : ?><div class="component-image-placeholder" aria-hidden="true">IMAGE</div><?php endif; ?>
                                                <div class="component-copy"><div class="component-name"><?php echo esc_html($component); ?></div><div class="component-desc"><?php echo esc_html($mappingDescription); ?></div></div>
                                                <div class="series-chips">
                                                    <?php foreach ($choices as $choiceIndex => $choice) :
                                                        $chipId = $choiceElementIds[$choiceIndex];
                                                        $seriesTitle = $textValue($choice['title'] ?? null);
                                                        $search = $choice['search_url'] ?? '';
                                                        $searchUrl = is_array($search) ? $textValue($search['url'] ?? null) : (is_string($search) ? $search : '');
                                                        ?>
                                                        <button class="series-chip" type="button" data-series-chip aria-expanded="false" aria-controls="<?php echo esc_attr($chipId); ?>" aria-label="Show dimensions for <?php echo esc_attr($seriesTitle); ?>"><?php echo esc_html($seriesTitle); ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                                <?php foreach ($choices as $choiceIndex => $choice) :
                                                        $chipId = $choiceElementIds[$choiceIndex];
                                                        $dimensions = $textValue($choice['dimensions'] ?? null);
                                                        $search = $choice['search_url'] ?? '';
                                                        $searchUrl = is_array($search) ? $textValue($search['url'] ?? null) : (is_string($search) ? $search : '');
                                                        ?>
                                                        <div class="series-detail" id="<?php echo esc_attr($chipId); ?>" data-series-detail hidden>
                                                            <strong>Dimensions Range : LWH(mm)</strong><span><?php echo esc_html($dimensions); ?></span>
                                                            <?php if ($searchUrl !== '') : ?><a <?php echo $this->link_attributes($search); ?>><?php echo esc_html($searchAction !== '' ? $searchAction : 'Search compatible products'); ?></a><?php endif; ?>
                                                        </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else : ?><p class="mapping-empty">No component mappings available.</p><?php endif; ?></div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php $this->close_root(); ?>
