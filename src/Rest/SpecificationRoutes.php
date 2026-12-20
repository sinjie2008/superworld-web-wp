<?php
declare(strict_types=1);

namespace Superworld\Core\Rest;

use Superworld\Core\Api\ProductApiInterface;
use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Api\ApiError;
use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Sync\ResilientApi;

/** Public, read-only search operations. POST describes criteria, never a mutation. */
final class SpecificationRoutes
{
    private const ROUTES = [
        'root-categories' => ['spec_roots', 'GET'],
        'product-categories' => ['spec_groups', 'GET'],
        'facets' => ['spec_facets', 'POST'],
        'products' => ['spec_products', 'POST'],
    ];

    public function __construct(private ProductApiInterface $api) {}

    public function register(): void
    {
        add_action('rest_api_init', function (): void {
            foreach (self::ROUTES as $route => [$operation, $method]) {
                register_rest_route('superworld/v1', '/spec-search/' . $route, [
                    'methods' => $method,
                    'permission_callback' => '__return_true',
                    'callback' => fn(\WP_REST_Request $request) => $this->dispatch($operation, $request),
                ]);
            }
        });
    }

    public function dispatch(string $operation, \WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (strlen($request->get_body()) > 65536) {
            return new \WP_Error('superworld_invalid_request', 'Search criteria are too large.', ['status' => 413]);
        }
        if (in_array($operation, ['spec_facets', 'spec_products'], true)) {
            if (!$request->is_json_content_type()) {
                return new \WP_Error('superworld_invalid_request', 'JSON search criteria are required.', ['status' => 415]);
            }
            try {
                $args = json_decode($request->get_body(), true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                return new \WP_Error('superworld_invalid_request', 'Valid JSON search criteria are required.', ['status' => 400]);
            }
            if (!is_array($args) || !is_object(json_decode($request->get_body()))) {
                return new \WP_Error('superworld_invalid_request', 'Search criteria must be an object.', ['status' => 422]);
            }
            // Do not let query/body parameter merging smuggle criteria into POST.
            $query = $request->get_query_params();
            foreach (['rest_route', '_locale'] as $key) {
                unset($query[$key]);
            }
            if ($query !== []) {
                return new \WP_Error('superworld_invalid_request', 'Use the JSON body for search criteria.', ['status' => 422]);
            }
        } else {
            $args = $request->get_query_params();
            foreach (['rest_route', '_locale', 'context', '_fields', '_embed', '_envelope'] as $key) {
                unset($args[$key]);
            }
        }
        $valid = RequestValidator::validate($operation, $args);
        if (is_wp_error($valid)) {
            return $valid;
        }
        if (!RateBudget::allow()) {
            return new \WP_Error('superworld_rate_limit', 'Catalog request budget reached. Please try again shortly.', ['status' => 429]);
        }
        $result = $this->api->request($operation, $valid);
        if (!is_wp_error($result) && $operation === 'spec_products') {
            foreach ($result['items'] as &$item) {
                $item['seriesImage'] = AssetUrl::managed($item['seriesImage']);
                $item['pdfDownload'] = AssetUrl::resolve($item['pdfDownload']);
            }
            unset($item);
        }
        return is_wp_error($result) ? $result : new \WP_REST_Response([
            'success' => true, 'data' => $result, 'correlationId' => ApiError::correlationId(),
        ], 200, ['Cache-Control' => 'no-store',
            'X-Superworld-Catalog-Revision' => $this->api instanceof ResilientApi ? $this->api->revision() : 'custom',
            'X-Superworld-Catalog-Source' => $this->api instanceof ResilientApi && $this->api->usingSnapshot() ? 'snapshot' : 'upstream']);
    }
}
