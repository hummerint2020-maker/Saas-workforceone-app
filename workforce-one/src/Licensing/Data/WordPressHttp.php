<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

/** wp_remote_post(), HTTPS verified, no redirects, a small answer only. Nothing is logged (the request carries the key). */
final class WordPressHttp implements Http
{
    public function post(string $url, array $headers, string $body): array
    {
        $response = wp_remote_post($url, [
            'timeout'             => 10,
            'redirection'         => 0,
            'sslverify'           => true,
            'limit_response_size' => 16384,
            'httpversion'         => '1.1',
            'headers'             => $headers,
            'body'                => $body,
        ]);
        if (is_wp_error($response)) {
            // The code only: messages can carry the address.
            return ['error' => (string) $response->get_error_code(), 'status' => 0, 'headers' => [], 'body' => ''];
        }
        $out = [];
        foreach (['retry-after', 'date', 'content-type'] as $name) {
            $value = wp_remote_retrieve_header($response, $name);
            $out[$name] = is_array($value) ? (string) reset($value) : (string) $value;
        }
        return ['status' => (int) wp_remote_retrieve_response_code($response), 'headers' => $out, 'body' => (string) wp_remote_retrieve_body($response)];
    }
}
