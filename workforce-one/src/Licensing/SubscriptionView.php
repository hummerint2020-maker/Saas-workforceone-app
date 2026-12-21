<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * What the Subscription page shows (mockup docs/mockups/subscription/), worked out from the stored state: no WordPress here.
 * The template turns codes into words.
 */
final class SubscriptionView
{
    /** One press of "Ask HQ now" a minute, and none while HQ's Retry-After holds. */
    public const BUTTON_GAP = 60;
    public const SKEW_WARNING = 300;

    /** Results and the status chip they get. */
    private const TONES = [
        'ok' => 'ok', 'unverified' => 'warn',
        'unauthorized' => 'bad', 'site_mismatch' => 'bad', 'https_required' => 'bad', 'rejected' => 'bad', 'redirect' => 'bad',
        'network' => 'down', 'unavailable' => 'down', 'rate_limited' => 'down', 'bad_response' => 'down', 'internal' => 'down',
        'config' => 'config',
    ];

    /**
     * Whether a press may ask HQ now. @param array<string,mixed> $state
     * @return array{allowed:bool, until:int}
     */
    public static function canAsk(array $state, int $now): array
    {
        $until = max((int) ($state['attempt_at'] ?? 0) + self::BUTTON_GAP, (int) ($state['retry_until'] ?? 0));
        return ['allowed' => $until <= $now, 'until' => $until];
    }

    /**
     * @param array<string,mixed> $state ews_license_state
     * @param array<string,bool> $localFeatures this site's switch for each feature HQ named
     * @return array<string,mixed>
     */
    public static function build(array $state, Config $config, int $employeesNow, int $workersNow, array $localFeatures, int $now): array
    {
        $result = isset($state['result']) && is_string($state['result']) ? $state['result'] : '';
        $tone = $config->blocking() !== [] ? 'config' : (self::TONES[$result] ?? 'idle');

        $licence = null;
        $limits = [];
        $features = [];
        $featuresMatching = 0;
        $payload = isset($state['payload']) && is_array($state['payload']) ? Licence::fromArray($state['payload']) : null;
        if ($payload !== null) {
            $licence = [
                'mode' => $payload->mode(), 'status' => $payload->status(), 'plan' => $payload->plan(), 'plan_version' => $payload->planVersion(),
                'period_end' => $payload->periodEnd(), 'next_mode' => $payload->nextMode(), 'next_at' => $payload->nextAt(), 'exp' => $payload->exp(),
                'expired' => $payload->exp() <= $now, 'ok_at' => (int) ($state['ok_at'] ?? 0),
            ];
            $counts = ['max_employees' => $employeesNow, 'max_daily_workers' => $workersNow];
            foreach ($payload->limits() as $key => $limit) {
                if (!isset($counts[$key])) continue;
                $limits[] = ['key' => $key, 'limit' => $limit, 'now' => $counts[$key], 'over' => $counts[$key] > $limit];
            }
            foreach ($payload->features() as $name => $allowed) {
                $site = !empty($localFeatures[$name]);
                if ($site === $allowed) {
                    $featuresMatching++;
                    continue;
                }
                $features[] = ['name' => $name, 'plan' => $allowed, 'site' => $site];
            }
        }

        $skew = isset($state['skew']) && is_int($state['skew']) ? $state['skew'] : null;
        $sent = isset($state['sent']) && is_array($state['sent']) ? $state['sent'] : null;
        $ask = self::canAsk($state, $now);
        $endpoint = $config->endpoint();
        $parts = $endpoint !== '' ? parse_url($endpoint) : false;
        return [
            'tone'      => $tone,
            'result'    => $result,
            'reason'    => isset($state['reason']) && is_string($state['reason']) ? $state['reason'] : '',
            'hq_code'   => isset($state['hq_code']) && is_string($state['hq_code']) ? $state['hq_code'] : '',
            'http'      => (int) ($state['http'] ?? 0),
            'attempt_at' => (int) ($state['attempt_at'] ?? 0),
            'trigger'   => isset($state['trigger']) && is_string($state['trigger']) ? $state['trigger'] : '',
            'failures'  => (int) ($state['failures'] ?? 0),
            'retry_until' => (int) ($state['retry_until'] ?? 0) > $now ? (int) $state['retry_until'] : 0,
            'skew'      => $skew !== null && abs($skew) > self::SKEW_WARNING ? $skew : null,
            'sent'      => $sent,
            'licence'   => $licence,
            'limits'    => $limits,
            'features'  => $features,
            'features_matching' => $featuresMatching,
            'can_ask'   => $ask['allowed'] && $config->blocking() === [],
            'ask_until' => $ask['allowed'] ? 0 : $ask['until'],
            'hq'        => is_array($parts) ? ((string) ($parts['host'] ?? '') . (string) ($parts['path'] ?? '')) : '',
            'key_prefix' => $config->keyPrefix(),
            'key_source' => $config->keySource(),
            'kids'      => $config->keys()->kids(),
            'problems'  => $config->problems(),
            'test_mode' => $config->insecureTestMode(),
        ];
    }
}
