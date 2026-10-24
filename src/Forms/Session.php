<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Anonymous CSRF credentials are bound to a private, opaque first-party cookie. */
final class Session
{
    public const COOKIE = 'superworld_inquiry_session';
    private ?array $current = null;

    public function __construct(private Repository $repository) {}

    public function current(bool $create = true): array|\WP_Error
    {
        if ($this->current !== null) {
            return $this->current;
        }
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        $valid = is_string($cookie) && preg_match('/\A[a-f0-9]{64}\z/D', $cookie) === 1;
        if ($valid) {
            $hash = hash('sha256', $cookie);
            $draft = $this->repository->draft($hash);
            if (is_wp_error($draft)) {
                return $draft;
            }
            if ($draft !== null) {
                return $this->current = ['hash' => $hash, 'cookie' => $cookie, 'draft' => $draft];
            }
        }
        if (!$create) {
            return self::expired();
        }
        $cookie = bin2hex(random_bytes(32));
        $hash = hash('sha256', $cookie);
        $created = $this->repository->createDraft($hash);
        if (is_wp_error($created)) {
            return $created;
        }
        if (!$this->setCookie($cookie)) {
            return new \WP_Error('superworld_form_cookie', 'Your browser session could not be started. Please reload the page.', ['status' => 503]);
        }
        $_COOKIE[self::COOKIE] = $cookie;
        return $this->current = ['hash' => $hash, 'cookie' => $cookie, 'draft' => ['items' => []]];
    }

    public function issue(): array|\WP_Error
    {
        $session = $this->current();
        if (is_wp_error($session)) {
            return $session;
        }
        $issued = (int) floor(microtime(true) * 1000);
        return ['token' => $issued . '.' . hash_hmac('sha256', $session['hash'] . '|' . $issued, wp_salt('nonce')), 'startedAt' => $issued];
    }

    public function authorize(\WP_REST_Request $request): bool|\WP_Error
    {
        $origin = self::checkOrigin($request);
        if (is_wp_error($origin)) {
            return $origin;
        }
        $session = $this->current(false);
        if (is_wp_error($session)) {
            return $session;
        }
        $token = (string) $request->get_header('x-sw-form-token');
        if (preg_match('/\A([0-9]{13})\.([a-f0-9]{64})\z/D', $token, $match) !== 1) {
            return self::expired();
        }
        $issued = (int) $match[1];
        $age = (int) floor(microtime(true) * 1000) - $issued;
        $expected = hash_hmac('sha256', $session['hash'] . '|' . $issued, wp_salt('nonce'));
        if ($age < -30000 || $age > DAY_IN_SECONDS * 1000 || !hash_equals($expected, $match[2])) {
            return self::expired();
        }
        return true;
    }

    public function validateElapsed(\WP_REST_Request $request, mixed $startedAt): bool|\WP_Error
    {
        $token = (string) $request->get_header('x-sw-form-token');
        $issued = explode('.', $token, 2)[0];
        if ((!is_int($startedAt) && !is_float($startedAt)) || (string) (int) $startedAt !== $issued) {
            return self::expired();
        }
        if ((int) floor(microtime(true) * 1000) - (int) $issued < 2000) {
            return new \WP_Error('superworld_form_too_fast', 'Please review your details before submitting.', ['status' => 422]);
        }
        return true;
    }

    public function touch(): bool
    {
        $session = $this->current(false);
        return !is_wp_error($session) && $this->setCookie($session['cookie']);
    }

    private function setCookie(string $token): bool
    {
        if (headers_sent()) {
            return false;
        }
        $homePath = wp_parse_url(home_url('/'), PHP_URL_PATH);
        return setcookie(self::COOKIE, $token, [
            'expires' => time() + 30 * DAY_IN_SECONDS,
            'path' => is_string($homePath) && $homePath !== '' ? $homePath : '/',
            'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }

    public static function checkOrigin(\WP_REST_Request $request): bool|\WP_Error
    {
        $site = strtolower((string) $request->get_header('sec-fetch-site'));
        if ($site === 'cross-site') {
            return self::originError();
        }
        $origin = (string) $request->get_header('origin');
        if ($origin !== '' && self::origin($origin) !== self::origin(home_url('/'))) {
            return self::originError();
        }
        // Some older clients omit Origin. A valid session-bound token is still mandatory on writes.
        return true;
    }

    private static function origin(string $url): ?string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        return $scheme . '://' . strtolower($parts['host']) . ':' . ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }

    private static function originError(): \WP_Error
    {
        return new \WP_Error('superworld_form_origin', 'Please submit this form from this website.', ['status' => 403]);
    }

    private static function expired(): \WP_Error
    {
        return new \WP_Error('superworld_form_session', 'Your form session expired. Please refresh the form and try again.', ['status' => 403]);
    }
}
