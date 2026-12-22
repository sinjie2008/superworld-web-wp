<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Api\ProductApiInterface;

/** Anonymous public writes are confined to private draft and submission tables. */
final class Routes
{
    private Repository $repository;
    private Session $session;
    private ProductResolver $products;
    private Attachments $attachments;
    private Notifications $notifications;

    public function __construct(ProductApiInterface $api, ?Repository $repository = null)
    {
        $this->repository = $repository ?? new Repository();
        $this->session = new Session($this->repository);
        $this->products = new ProductResolver($api);
        $this->attachments = new Attachments();
        $this->notifications = new Notifications($this->repository);
    }

    public function register(): void
    {
        add_action('rest_api_init', function (): void {
            foreach (['session' => 'session', 'categories' => 'categories', 'cart' => 'cart', 'event' => 'event'] as $route => $method) {
                register_rest_route('superworld/v1', '/forms/' . $route, [
                    'methods' => $route === 'cart' ? ['GET', 'POST'] : 'GET',
                    'permission_callback' => [$this, 'permission'],
                    'callback' => [$this, $method],
                ]);
            }
            register_rest_route('superworld/v1', '/forms/submit', [
                'methods' => 'POST', 'permission_callback' => [$this, 'permission'], 'callback' => [$this, 'submit'],
            ]);
        });
        add_action('superworld_forms_cleanup', [$this->repository, 'cleanup']);
    }

    public function permission(\WP_REST_Request $request): bool|\WP_Error
    {
        $origin = Session::checkOrigin($request);
        if (is_wp_error($origin)) {
            return $origin;
        }
        if ($request->get_method() !== 'GET') {
            return $this->session->authorize($request);
        }
        return true;
    }

    private function budget(string $operation, int $maximum, int $seconds): bool|\WP_Error
    {
        // REMOTE_ADDR is the direct peer; never trust forwarded headers from arbitrary visitors.
        $address = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
        $allowed = $this->repository->allowRate($address, $operation, $maximum, $seconds);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        if (!$allowed) {
            return new \WP_Error('superworld_form_rate_limit', 'Too many requests. Please wait a few minutes and try again.', ['status' => 429]);
        }
        return true;
    }

    public function session(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $allowed = $this->budget('session', 120, 3600);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $issued = $this->session->issue();
        return is_wp_error($issued) ? $issued : self::response($issued);
    }

    /** Public event data only. Reading a deep link does not require a form session. */
    public function event(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $event = EventAppointment::resolve($request->get_param('event'));
        if (!$event) return new \WP_Error('superworld_event_unavailable', EventAppointment::UNAVAILABLE, ['status' => 404]);

        $dates = [];
        $first = new \DateTimeImmutable($event['event_start'], wp_timezone());
        $last = new \DateTimeImmutable($event['event_end'], wp_timezone());
        foreach (new \DatePeriod($first, new \DateInterval('P1D'), $last, \DatePeriod::INCLUDE_END_DATE) as $day) {
            $dates[] = $day->format('Y-m-d');
        }
        return self::response([
            'slug' => $event['event_slug'], 'title' => $event['event_title'],
            'location' => $event['appointment_location'], 'booth' => $event['event_booth'], 'dates' => $dates,
        ]);
    }

    public function categories(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $allowed = $this->budget('categories', 120, 3600);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $result = $this->products->categories();
        return is_wp_error($result) ? $result : self::response($result);
    }

    public function cart(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $allowed = $this->budget('cart', 360, 3600);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $session = $this->session->current($request->get_method() === 'GET');
        if (is_wp_error($session)) {
            return $session;
        }
        if ($request->get_method() === 'GET') {
            $draft = $this->repository->draft($session['hash']);
            if (is_wp_error($draft)) {
                return $draft;
            }
            if ($draft === null) {
                return Repository::storageError();
            }
            return self::response(['items' => $draft['items']]);
        }
        $body = self::json($request);
        if (is_wp_error($body)) {
            return $body;
        }
        if (!is_string($body['action'] ?? null)
            || !in_array($body['action'], ['merge', 'set', 'adjust', 'remove', 'clear'], true)) {
            return ProductResolver::invalid('Choose a valid cart action.', 'items');
        }
        $action = $body['action'];
        $allowedKeys = $action === 'adjust' ? ['action', 'id', 'delta'] : ['action', 'items', 'id', 'categoryIds', 'rootIds'];
        if (array_diff(array_keys($body), $allowedKeys) !== []) {
            return ProductResolver::invalid('The cart action contains unsupported fields.', 'items');
        }
        foreach (['categoryIds', 'rootIds'] as $contextKey) {
            $values = $body[$contextKey] ?? [];
            if (!is_array($values) || !array_is_list($values) || count($values) > 100) {
                return ProductResolver::invalid('The product category context is invalid.', 'items');
            }
            foreach ($values as $value) {
                if (ProductResolver::positiveInteger($value) === null) {
                    return ProductResolver::invalid('The product category context is invalid.', 'items');
                }
            }
        }
        $items = [];
        if ($action === 'set') {
            if (!is_array($body['items'] ?? null) || !array_is_list($body['items']) || count($body['items']) > 100) {
                return ProductResolver::invalid('Choose valid product quantities.', 'items');
            }
            foreach ($body['items'] as $item) {
                if (!is_array($item) || array_diff(array_keys($item), ['id', 'quantity', 'sku', 'path', 'categoryId', 'categoryIds']) !== []
                    || ProductResolver::positiveInteger($item['id'] ?? null) === null
                    || ProductResolver::positiveInteger($item['quantity'] ?? null, 999999) === null) {
                    return ProductResolver::invalid('Choose valid product quantities.', 'items');
                }
                $id = ProductResolver::positiveInteger($item['id']);
                if (isset($items[$id])) {
                    return ProductResolver::invalid('Choose each product quantity once.', 'items');
                }
                $items[$id] = ProductResolver::positiveInteger($item['quantity'], 999999);
            }
        }
        if ($action === 'merge') {
            if (!is_array($body['items'] ?? null)) {
                return ProductResolver::invalid('Choose valid product items.', 'items');
            }
            $identities = $body['items'];
            foreach ($identities as &$identity) {
                if (is_array($identity) && !isset($identity['categoryIds']) && !isset($identity['categoryId'])
                    && empty($identity['path']) && !empty($body['categoryIds'])) {
                    $identity['categoryIds'] = $body['categoryIds'];
                }
            }
            unset($identity);
            $items = $this->products->resolve($identities);
            if (is_wp_error($items)) {
                return $items;
            }
        }
        $removeId = $action === 'remove' ? ProductResolver::positiveInteger($body['id'] ?? null) : null;
        if ($action === 'remove' && $removeId === null) {
            return ProductResolver::invalid('Choose a valid product to remove.', 'items');
        }
        $adjustId = $action === 'adjust' ? ProductResolver::positiveInteger($body['id'] ?? null) : null;
        $delta = $body['delta'] ?? null;
        if ($action === 'adjust' && ($adjustId === null || !is_int($delta) || !in_array($delta, [-1, 1], true))) {
            return ProductResolver::invalid('Adjust a valid product by one unit.', 'items');
        }
        $saved = $this->repository->mutateDraft($session['hash'], static function (array $current) use ($action, $items, $removeId, $adjustId, $delta): array|\WP_Error {
            if ($action === 'clear') {
                return [];
            }
            if ($action === 'set') {
                $existingIds = array_column($current, null, 'id');
                if (array_diff(array_keys($items), array_keys($existingIds)) !== []) {
                    return new \WP_Error('superworld_cart_item_missing', 'A selected product is no longer in your cart. Refresh the cart and try again.', ['status' => 409]);
                }
                foreach ($current as &$item) {
                    if (isset($items[$item['id']])) {
                        $item['quantity'] = $items[$item['id']];
                    }
                }
                unset($item);
                return $current;
            }
            if ($action === 'adjust') {
                foreach ($current as $index => $item) {
                    if ((int) $item['id'] === $adjustId) {
                        $quantity = min(999999, max(0, (int) $item['quantity'] + $delta));
                        if ($quantity === 0) {
                            unset($current[$index]);
                        } else {
                            $current[$index]['quantity'] = $quantity;
                        }
                        return array_values($current);
                    }
                }
                return new \WP_Error('superworld_cart_item_missing', 'This product is no longer in your cart. Refresh the cart and try again.', ['status' => 409]);
            }
            if ($action === 'remove') {
                return array_values(array_filter($current, static fn(array $item): bool => (int) $item['id'] !== $removeId));
            }
            $existing = array_column($current, null, 'id');
            foreach ($items as $item) {
                $existing[$item['id']] ??= $item; // Previously selected quantities are retained.
            }
            return count($existing) <= 100 ? array_values($existing) : ProductResolver::invalid('The cart can contain up to 100 products.', 'items');
        });
        if (is_wp_error($saved)) {
            return $saved;
        }
        $this->session->touch();
        return self::response(['items' => $saved]);
    }

    public function submit(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $length = (string) $request->get_header('content-length');
        if (($length !== '' && (!ctype_digit($length) || (int) $length > Attachments::MAX_BYTES + 131072))
            || strlen($request->get_body()) > Attachments::MAX_BYTES + 131072) {
            return new \WP_Error('superworld_form_size', 'This submission is too large. Attachments must not exceed 6 MB.', ['status' => 413]);
        }
        $session = $this->session->current(false);
        if (is_wp_error($session)) {
            return $session;
        }
        $payload = $this->payload($request);
        if (is_wp_error($payload)) {
            return $payload;
        }
        if (($payload['website_confirm'] ?? '') !== '') {
            return ProductResolver::invalid('This request could not be accepted. Please reload the form.', 'website_confirm');
        }
        $elapsed = $this->session->validateElapsed($request, $payload['startedAt'] ?? null);
        if (is_wp_error($elapsed)) {
            return $elapsed;
        }
        $kind = $payload['kind'] ?? null;
        $key = $payload['idempotencyKey'] ?? null;
        $type = $kind === 'inquiry' ? 'inquiry' : FormConfig::normalize($payload['type'] ?? null);
        if (!in_array($kind, ['inquiry', 'support'], true) || !is_string($type)
            || !is_string($key) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $key) !== 1
            || !is_array($payload['fields'] ?? null) || !is_array($payload['categories'] ?? [])) {
            return ProductResolver::invalid('Please check the form details and submit again.', 'form');
        }
        $valid = FormConfig::validate($kind, $type, $payload['fields'], $payload['categories'] ?? []);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $files = $request->get_file_params();
        if (array_diff(array_keys($files), ['attachment']) !== [] || (isset($files['attachment']) && !is_array($files['attachment']))) {
            return ProductResolver::invalid('Choose one valid attachment.', 'attachment');
        }
        // Inactive inquiry attachments are rejected instead of silently retaining data.
        if ($kind === 'inquiry' && isset($files['attachment']) && ($files['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            return ProductResolver::invalid('Attachments are available in the support form.', 'attachment');
        }
        $file = $this->attachments->validate($files['attachment'] ?? null);
        if (is_wp_error($file)) {
            return $file;
        }
        $hashData = ['kind' => $kind, 'type' => $type, 'fields' => $valid['fields'], 'categories' => $valid['categories'], 'attachment' => $file['sha256'] ?? null];
        self::sortKeys($hashData);
        $requestHash = hash('sha256', Repository::encode($hashData));
        $existing = $this->repository->byIdempotency($session['hash'], strtolower($key));
        if (is_wp_error($existing)) {
            return $existing;
        }
        if (Turnstile::required($kind)) {
            // Rate-limit calls to Siteverify as well as new submissions. A retry
            // uses a fresh challenge with the same request identity.
            $budget = $this->budget('turnstile', 30, 3600);
            if (is_wp_error($budget)) return $budget;
            $verified = Turnstile::verify(Turnstile::settings(), $kind, $payload['turnstileToken'] ?? null);
            if (is_wp_error($verified)) return $verified;
        }
        if ($existing !== null) {
            return hash_equals($existing['request_hash'], $requestHash)
                ? self::success($existing, true)
                : new \WP_Error('superworld_form_idempotency', 'This request key was already used with different details. Please start a new request.', ['status' => 409]);
        }
        $allowed = $this->budget('submit', 10, 3600);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        $allowed = $this->repository->allowRate($session['hash'], 'session-submit', 5, 3600);
        if (is_wp_error($allowed)) {
            return $allowed;
        }
        if (!$allowed) {
            return new \WP_Error('superworld_form_rate_limit', 'Too many submissions. Please wait before submitting another request.', ['status' => 429]);
        }
        $categories = $this->products->validateCategories($valid['categories']);
        if (is_wp_error($categories)) {
            return $categories;
        }
        $draft = null;
        $items = [];
        if ($kind === 'inquiry') {
            $current = $this->repository->draft($session['hash']);
            if (is_wp_error($current)) {
                return $current;
            }
            if ($current === null || $current['items'] === []) {
                return ProductResolver::invalid('Add at least one product before submitting your inquiry.', 'items');
            }
            $draft = $current['items'];
            $identities = array_map(static fn(array $item): array => array_intersect_key($item, array_flip(['id', 'sku', 'path', 'categoryId', 'quantity'])), $draft);
            $items = $this->products->resolve($identities);
            if (is_wp_error($items)) {
                return $items;
            }
        }
        $stored = $this->attachments->store($file);
        if (is_wp_error($stored)) {
            return $stored;
        }
        $saved = $this->repository->save([
            'session_hash' => $session['hash'], 'idempotency_key' => strtolower($key), 'request_hash' => $requestHash,
            'kind' => $kind, 'type' => $type, 'fields' => $valid['fields'], 'categories' => $categories,
            'attachments' => $stored === [] ? [] : [$stored],
        ], $items, $draft);
        if (is_wp_error($saved)) {
            if ($stored !== []) {
                $this->attachments->delete($stored);
            }
            return $saved;
        }
        if ($saved['duplicate'] && $stored !== []) {
            $this->attachments->delete($stored);
        }
        if (!$saved['duplicate']) {
            $this->notifications->send($saved['submission']);
        }
        $this->session->touch();
        return self::success($saved['submission'], $saved['duplicate']);
    }

    private function payload(\WP_REST_Request $request): array|\WP_Error
    {
        if ($request->is_json_content_type()) {
            $payload = self::json($request);
        } else {
            $parameters = $request->get_body_params();
            if (array_diff(array_keys($parameters), ['payload']) !== [] || !is_string($parameters['payload'] ?? null)
                || strlen($parameters['payload']) > 65536) {
                return ProductResolver::invalid('The form payload is invalid or too large.', 'form');
            }
            try {
                $payload = json_decode($parameters['payload'], true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                return ProductResolver::invalid('The form payload must contain valid JSON.', 'form');
            }
        }
        if (is_wp_error($payload)) {
            return $payload;
        }
        if (!is_array($payload) || array_is_list($payload)
            || array_diff(array_keys($payload), ['kind', 'type', 'idempotencyKey', 'fields', 'categories', 'website_confirm', 'startedAt', 'turnstileToken']) !== []) {
            return ProductResolver::invalid('The form payload contains unsupported fields.', 'form');
        }
        return $payload;
    }

    private static function json(\WP_REST_Request $request): array|\WP_Error
    {
        if (!$request->is_json_content_type() || strlen($request->get_body()) > 65536) {
            return new \WP_Error('superworld_form_payload', 'Use a bounded JSON form request.', ['status' => 415]);
        }
        try {
            $data = json_decode($request->get_body(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return ProductResolver::invalid('The request must contain valid JSON.', 'form');
        }
        return is_array($data) && !array_is_list($data) ? $data : ProductResolver::invalid('The request must be an object.', 'form');
    }

    private static function sortKeys(array &$value): void
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as &$item) {
            if (is_array($item)) {
                self::sortKeys($item);
            }
        }
        unset($item);
    }

    private static function success(array $submission, bool $duplicate): \WP_REST_Response
    {
        return self::response([
            'reference' => $submission['reference'], 'kind' => $submission['kind'], 'type' => $submission['type'],
            'duplicate' => $duplicate, 'message' => 'Thank you. Your request has been received.',
        ]);
    }

    private static function response(array $data): \WP_REST_Response
    {
        return new \WP_REST_Response(['success' => true, 'data' => $data], 200, [
            'Cache-Control' => 'no-store, private, max-age=0', 'Vary' => 'Cookie', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
