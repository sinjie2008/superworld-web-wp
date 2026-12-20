<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

final class Turnstile
{
    public const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const DEFAULTS = ['enabled'=>false, 'site'=>'', 'secret'=>'', 'inquiry'=>true, 'support'=>true];

    public static function settings(): array
    {
        $config = get_option('superworld_forms_settings', [])['turnstile'] ?? [];
        return (array) $config + self::DEFAULTS;
    }

    public static function configured(array $config): bool
    {
        return is_string($config['site']) && preg_match('/^[A-Za-z0-9_-]{20,32}$/D', $config['site'])
            && is_string($config['secret']) && preg_match('/^[A-Za-z0-9_-]{33,128}$/D', $config['secret']);
    }

    /** Require a successful challenge with the saved pair before enabling it. */
    public static function sanitize(mixed $input): array
    {
        $old = self::settings();
        if (!is_array($input)) return $old;
        $secret = is_string($input['secret'] ?? null) ? trim($input['secret']) : '';
        $config = [
            'site'=>is_string($input['site'] ?? null) ? trim($input['site']) : '',
            'secret'=>!empty($input['clear']) ? '' : ($secret !== '' ? $secret : $old['secret']),
            'enabled'=>!empty($input['enabled']),
            'support'=>!empty($input['support']),
            'inquiry'=>!empty($input['inquiry']),
        ];
        $error = '';
        if (($config['site'] !== '' && !preg_match('/^[A-Za-z0-9_-]{20,32}$/D', $config['site']))
            || ($config['secret'] !== '' && !preg_match('/^[A-Za-z0-9_-]{33,128}$/D', $config['secret']))) {
            $error = 'Check the Turnstile key format.';
        } elseif ($config['enabled']) {
            if (!self::configured($config) || $config['site'] !== $old['site'] || $config['secret'] !== $old['secret']) {
                $error = 'Save both keys with Turnstile off first. Then complete verification to enable it.';
            } elseif (!$config['inquiry'] && !$config['support']) {
                $error = 'Select at least one form to protect.';
            } elseif (!$old['enabled']) {
                $token = $_POST['cf-turnstile-response'] ?? '';
                $verified = self::verify($config, 'settings', is_string($token) ? wp_unslash($token) : '');
                if (is_wp_error($verified)) $error = $verified->get_error_message();
            }
        }
        if ($error) {
            add_settings_error('superworld_forms_settings', 'turnstile', $error . ' Turnstile settings were kept unchanged.');
            return $old;
        }
        return $config;
    }

    public static function required(string $kind): bool
    {
        $config = self::settings();
        return !empty($config['enabled']) && !empty($config[$kind]);
    }

    public static function client(string $kind): ?array
    {
        if (!self::required($kind)) return null;
        if (is_user_logged_in() && isset($_GET['elementor-preview']) && current_user_can('edit_pages')) return null;
        $config = self::settings();
        if (!self::configured($config)) return ['unavailable'=>true];
        wp_enqueue_script('superworld-turnstile', self::SCRIPT . '?render=explicit', [], null, true);
        return ['sitekey'=>$config['site'], 'action'=>'superworld_' . $kind];
    }

    /** Siteverify consumes a token once. Never retry a failed or indeterminate request. */
    public static function verify(array $config, string $kind, mixed $token): bool|\WP_Error
    {
        $invalid = new \WP_Error('superworld_turnstile_invalid', 'Please complete the security check again.', ['status'=>403]);
        $unavailable = new \WP_Error('superworld_turnstile_unavailable', 'Security verification is unavailable. Please try again later.', ['status'=>503]);
        if (!self::configured($config)) return $unavailable;
        if (!is_string($token) || strlen($token) > 2048 || !preg_match('/^[!-~]+$/D', $token)) return $invalid;
        $response = wp_remote_post(self::VERIFY, [
            'body'=>['secret'=>$config['secret'], 'response'=>$token],
            'timeout'=>6, 'redirection'=>0, 'sslverify'=>true, 'limit_response_size'=>16384,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return $unavailable;
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($result) || !is_bool($result['success'] ?? null)) return $unavailable;
        if (!$result['success']) {
            $codes = $result['error-codes'] ?? [];
            return is_array($codes) && array_intersect(['invalid-input-response','timeout-or-duplicate','missing-input-response'], $codes)
                ? $invalid : $unavailable;
        }
        $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $timestamp = $result['challenge_ts'] ?? '';
        $time = is_string($timestamp) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?Z$/D', $timestamp)
            ? strtotime($timestamp) : false;
        if (!$time || $time < time() - 300 || $time > time() + 30 || $host === ''
            || !is_string($result['hostname'] ?? null) || strcasecmp($host, $result['hostname']) !== 0
            || ($result['action'] ?? null) !== 'superworld_' . $kind) return $invalid;
        return true;
    }
}
