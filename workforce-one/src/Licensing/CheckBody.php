<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * The JSON body of a check, in the shape HQ validates (HQ's CheckRequest). One field HQ refuses gets the whole check a 400,
 * so values are cleaned here: PHP as MAJOR.MINOR.RELEASE, wp only when it matches HQ's pattern.
 */
final class CheckBody
{
    /** HQ's patterns (wfo-hq/src/Licensing/Domain/CheckRequest.php). */
    public const PLUGIN_VERSION = '/^\d{1,3}\.\d{1,3}\.\d{1,4}(?:[-+][0-9A-Za-z.-]{1,20})?$/D';
    public const PLATFORM_VERSION = '/^\d{1,2}\.\d{1,2}(?:\.\d{1,3})?(?:[-+.~][0-9A-Za-z.~-]{1,30})?$/D';
    public const MAX_COUNT = 1000000;

    /** Phase 4 applies nothing: "the site has never applied a licence". */
    public const MODE_APPLIED = 'none';

    public static function pluginVersionOk(string $version): bool
    {
        return (bool) preg_match(self::PLUGIN_VERSION, $version);
    }

    /** "8.3.6-1+ubuntu22.04.1+deb.sury.org+1" → "8.3.6". */
    public static function cleanPhp(int $major, int $minor, int $release): string
    {
        return $major . '.' . $minor . '.' . $release;
    }

    /** What HQ accepts as mode_applied: "none" while observing (phase 4), the applied mode while enforcing (phase 5). */
    public const APPLIED = ['none', 'full', 'limited', 'blocked', 'setup'];

    public static function build(string $site, string $nonce, string $pluginVersion, int $employees, int $dailyWorkers, string $wp, string $php, string $modeApplied = self::MODE_APPLIED): string
    {
        $body = [
            'site'           => $site,
            'nonce'          => $nonce,
            'plugin_version' => $pluginVersion,
            'employees'      => max(0, min(self::MAX_COUNT, $employees)),
            'daily_workers'  => max(0, min(self::MAX_COUNT, $dailyWorkers)),
            'mode_applied'   => in_array($modeApplied, self::APPLIED, true) ? $modeApplied : self::MODE_APPLIED,
        ];
        if (preg_match(self::PLATFORM_VERSION, $wp)) {
            $body['wp'] = $wp;
        }
        if (preg_match(self::PLATFORM_VERSION, $php)) {
            $body['php'] = $php;
        }
        return (string) json_encode($body, JSON_UNESCAPED_SLASHES);
    }
}
