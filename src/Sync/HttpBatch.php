<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

/** Bounded cURL multi transport for manual sync, with the API's fixed HTTP policy. */
final class HttpBatch
{
    public static function request(array $requests): array
    {
        // Honor configured WordPress proxy behavior through the standard transport.
        $proxy = class_exists('WP_HTTP_Proxy') ? new \WP_HTTP_Proxy() : null;
        if (!function_exists('curl_multi_init') || ($proxy !== null && $proxy->is_enabled())) {
            $responses = [];
            foreach ($requests as $key => [$url, $options]) {
                $responses[$key] = !empty($options['superworld_pinned'])
                    ? new \WP_Error('transport', 'Direct cURL transport is required for DNS pinning.')
                    : wp_remote_request($url, $options);
            }
            return $responses;
        }
        $multi = curl_multi_init();
        $handles = [];
        $responses = [];
        $bodies = [];
        $headers = [];
        try {
            foreach ($requests as $key => [$url, $options]) {
                if (($options['reject_unsafe_urls'] && !wp_http_validate_url($url))
                    || (function_exists('_wp_http_get_object') && _wp_http_get_object()->block_request($url))) {
                    $responses[$key] = new \WP_Error('http_request_failed', 'The product service URL is blocked.');
                    continue;
                }
                $pin = null;
                if (!empty($options['superworld_pinned'])) {
                    $pin = Connection::pin($url);
                    if (!$pin) {
                        $responses[$key] = new \WP_Error('network', 'Destination is not authorized.');
                        continue;
                    }
                }
                $pre = function_exists('apply_filters') ? apply_filters('pre_http_request', false, $options, $url) : false;
                if ($pre !== false) {
                    $responses[$key] = $pre;
                    continue;
                }
                $handle = curl_init($url);
                $handles[$key] = $handle;
                $bodies[$key] = '';
                $headers[$key] = [];
                $outgoing = [];
                foreach ($options['headers'] as $name => $value) {
                    $outgoing[] = $name . ': ' . $value;
                }
                $curlOptions = [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_MAXREDIRS => 0, CURLOPT_TIMEOUT => $options['timeout'],
                    CURLOPT_CONNECTTIMEOUT => $options['timeout'], CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_CUSTOMREQUEST => $options['method'], CURLOPT_HTTPHEADER => $outgoing,
                    CURLOPT_HTTP_CONTENT_DECODING => false,
                    CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers, $key): int {
                        if (str_starts_with($line, 'HTTP/')) {
                            $headers[$key] = [];
                        } elseif (str_contains($line, ':')) {
                            [$name, $value] = explode(':', $line, 2);
                            $name = strtolower(trim($name));
                            $headers[$key][$name] = isset($headers[$key][$name])
                                ? $headers[$key][$name] . ', ' . trim($value) : trim($value);
                        }
                        return strlen($line);
                    },
                    CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$bodies, $key, $options): int {
                        $remaining = $options['limit_response_size'] - strlen($bodies[$key]);
                        if (strlen($chunk) > $remaining) {
                            return 0;
                        }
                        $bodies[$key] .= $chunk;
                        return strlen($chunk);
                    }];
                if ($pin) {
                    $curlOptions[CURLOPT_RESOLVE] = [$pin];
                    $curlOptions[CURLOPT_PROXY] = '';
                    $curlOptions[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
                }
                if (defined('ABSPATH') && defined('WPINC')) {
                    $curlOptions[CURLOPT_CAINFO] = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
                }
                if (isset($options['body'])) {
                    $curlOptions[CURLOPT_POSTFIELDS] = $options['body'];
                }
                curl_setopt_array($handle, $curlOptions);
                curl_multi_add_handle($multi, $handle);
            }
            do {
                $code = curl_multi_exec($multi, $running);
                if ($running > 0 && $code === CURLM_OK) {
                    if (curl_multi_select($multi, 0.5) === -1) {
                        usleep(1000);
                    }
                }
            } while ($running > 0 && $code === CURLM_OK);
            // Multi transfers report their individual completion codes through the message queue.
            $completed = [];
            while ($info = curl_multi_info_read($multi)) {
                $completed[spl_object_id($info['handle'])] = $info['result'];
            }
            foreach ($handles as $key => $handle) {
                $error = $completed[spl_object_id($handle)] ?? CURLE_FAILED_INIT;
                $responses[$key] = $error !== CURLE_OK || $code !== CURLM_OK
                    ? new \WP_Error('http_request_failed_' . $error, 'The product service request failed.')
                    : ['headers' => $headers[$key], 'body' => $bodies[$key], 'cookies' => [],
                        'response' => ['code' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'message' => '']];
            }
        } finally {
            foreach ($handles as $handle) {
                curl_multi_remove_handle($multi, $handle);
            }
            curl_multi_close($multi);
        }
        return $responses;
    }
}
