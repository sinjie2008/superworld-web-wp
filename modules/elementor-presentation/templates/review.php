<?php
declare(strict_types=1);
defined('ABSPATH')||exit;
if(!\Superworld\ElementorNative\Preview::enabled()){status_header(403);exit;}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class('swn-native-review'); ?>>
<?php
wp_body_open();
$showLiveChrome = ($_GET['swn_review_chrome'] ?? null) === 'live';
if ($showLiveChrome) {
    elementor_theme_do_location('header');
} else {
    echo \Superworld\ElementorNative\Preview::render(\Superworld\ElementorNative\Preview::templateSource('header'));
}
echo \Superworld\ElementorNative\Preview::render(\Superworld\ElementorNative\Preview::source());
if ($showLiveChrome) {
    elementor_theme_do_location('footer');
} else {
    echo \Superworld\ElementorNative\Preview::render(\Superworld\ElementorNative\Preview::templateSource('footer'));
}
wp_footer();
?>
</body>
</html>
