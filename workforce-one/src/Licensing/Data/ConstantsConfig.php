<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

/**
 * The one place that reads the licensing constants (wp-config.php), the site's home address and the key file.
 * Returns the values Licensing\Config::fromValues() checks.
 */
final class ConstantsConfig
{
    public const MAX_KEY_FILE = 256;

    /** True when the module may run at all: WFO_HQ_URL is a string that is not blank and this is not multisite. */
    public static function switchedOn(): bool
    {
        return defined('WFO_HQ_URL') && is_string(constant('WFO_HQ_URL')) && trim(constant('WFO_HQ_URL')) !== '' && !is_multisite();
    }

    /** @return array<string,mixed> */
    public static function values(): array
    {
        $file = defined('WFO_HQ_LICENSE_KEY_FILE') ? constant('WFO_HQ_LICENSE_KEY_FILE') : null;
        return [
            'url'               => defined('WFO_HQ_URL') ? constant('WFO_HQ_URL') : null,
            'key'               => defined('WFO_HQ_LICENSE_KEY') ? constant('WFO_HQ_LICENSE_KEY') : null,
            'key_file'          => $file,
            'key_file_contents' => is_string($file) && $file !== '' ? self::readKeyFile($file) : null,
            'trusted'           => defined('WFO_HQ_TRUSTED_KEYS') ? constant('WFO_HQ_TRUSTED_KEYS') : null,
            'allow_http'        => defined('WFO_HQ_ALLOW_HTTP') && constant('WFO_HQ_ALLOW_HTTP') === true,
            'enforce'           => defined('WFO_HQ_ENFORCE') && constant('WFO_HQ_ENFORCE') === true,
            'start_mode'        => defined('WFO_HQ_START_MODE') ? constant('WFO_HQ_START_MODE') : null,
            'multisite'         => is_multisite(),
            // The stored address, not home_url(): language plugins filter home_url() per request.
            'home'              => (string) get_option('home'),
            'sodium'            => function_exists('sodium_crypto_sign_verify_detached'),
        ];
    }

    private static function readKeyFile(string $path): ?string
    {
        if (substr($path, 0, 1) !== '/' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = filesize($path);
        if ($size === false || $size > self::MAX_KEY_FILE) {
            return null;
        }
        $contents = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a small local file outside the web root.
        return is_string($contents) ? $contents : null;
    }
}
