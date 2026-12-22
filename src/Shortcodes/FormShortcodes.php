<?php
declare(strict_types=1);

namespace Superworld\Core\Shortcodes;

use Superworld\Core\Core\Assets;
use Superworld\Core\Core\ComponentKeys;
use Superworld\Core\Core\Template;
use Superworld\Core\Forms\FormConfig;
use Superworld\Core\Forms\Turnstile;

/** Forms use the same scoped, independently mountable islands as the product catalog. */
final class FormShortcodes
{
    public function __construct(private Assets $assets) {}

    public function register(): void
    {
        add_shortcode('superworld_inquiry_cart', [$this, 'inquiry']);
        add_shortcode('superworld_support_form', [$this, 'support']);
    }

    public function inquiry(array|string $attributes = []): string
    {
        return $this->render('inquiry', $attributes);
    }

    public function support(array|string $attributes = []): string
    {
        return $this->render('support', $attributes);
    }

    private function render(string $kind, array|string $attributes): string
    {
        $atts = shortcode_atts(['key' => $kind, 'type' => 'general-inquiry', 'image_placeholder' => '', 'mobile_placeholder' => ''], $attributes, 'superworld_' . ($kind === 'inquiry' ? 'inquiry_cart' : 'support_form'));
        $baseKey = is_string($atts['key']) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['key']) ? $atts['key'] : $kind;
        $key = ComponentKeys::allocate($baseKey);
        $urls = [];
        foreach (['session', 'categories', 'cart', 'submit'] as $operation) {
            $urls[$operation] = rest_url('superworld/v1/forms/' . $operation);
        }
        if ($kind === 'support') $urls['event'] = rest_url('superworld/v1/forms/event');
        $type = FormConfig::normalizeType($atts['type']) ?? 'general-inquiry';
        $config = [
            'kind' => $kind,
            'key' => $key,
            'queryPrefix' => 'swf_' . $key . '_',
            'initialType' => $type,
            'urls' => $urls,
            'formConfig' => FormConfig::clientConfig(),
            'searchUrl' => home_url('/tools/spec-search/'),
            'attachmentMaxBytes' => 6 * 1024 * 1024,
            'imagePlaceholder' => ProductComponents::localUrl($atts['image_placeholder'], ''),
            'mobilePlaceholder' => ProductComponents::localUrl($atts['mobile_placeholder'], ''),
        ];
        if (is_array($attributes) && is_array($attributes['button_labels'] ?? null) && $attributes['button_labels']) {
            $config['buttonLabels'] = $attributes['button_labels'];
        }
        if ($kind === 'inquiry' && is_array($attributes) && !empty($attributes['search_url'])) {
            $config['searchUrl'] = ProductComponents::localUrl($attributes['search_url'], $config['searchUrl']);
        }
        $challenge = Turnstile::client($kind);
        if ($challenge !== null) $config['turnstile'] = $challenge;
        $this->assets->forms();
        return Template::render($kind === 'inquiry' ? 'inquiry-cart' : 'support-form', [
            'instance' => 'swf-' . wp_generate_uuid4(),
            'config' => $config,
            'type' => $type,
            'types' => FormConfig::types(),
        ]);
    }
}
