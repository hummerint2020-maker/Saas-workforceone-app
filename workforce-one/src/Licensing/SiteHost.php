<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * A site's host as HQ compares it (HQ's SiteHost): lower case, no trailing dot, no port; "www." is a different host.
 */
final class SiteHost
{
    public static function normalize(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host === '' || strlen($host) > 253 || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D', $host)) {
            return null;
        }
        return $host;
    }

    /** The host of an http(s) address, or null. */
    public static function fromUrl(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? self::normalize($host) : null;
    }
}
