<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Licensing\Data\Clock;
use WorkforceOne\Licensing\Data\Http;
use WorkforceOne\Licensing\Data\Random;
use WorkforceOne\Licensing\Data\StateStore;

/**
 * One check with HQ (docs/tasks/licensing-observe.md §2.1): send, verify, store. Observe only: nothing here changes
 * what the site does. The last verified licence survives every failure; an older attempt that finishes late never
 * hides a newer one, and a licence with an older iat never replaces a newer one.
 */
final class Client
{
    public const STATE_VERSION = 1;
    public const MAX_BODY = 8192;

    /** @var Http */ private $http;
    /** @var StateStore */ private $store;
    /** @var Clock */ private $clock;
    /** @var Random */ private $random;

    public function __construct(Http $http, StateStore $store, Clock $clock, Random $random)
    {
        $this->http = $http;
        $this->store = $store;
        $this->clock = $clock;
        $this->random = $random;
    }

    /**
     * @param array{employees:int, daily_workers:int, plugin_version:string, wp:string, php:string} $facts
     * @param string $trigger cron | retry | button
     */
    public function check(Config $config, array $facts, string $trigger): Outcome
    {
        $now = $this->clock->now();
        $blocking = $config->blocking();
        if ($blocking === [] && !CheckBody::pluginVersionOk($facts['plugin_version'])) {
            $blocking = ['bad_plugin_version'];
        }
        if ($blocking !== []) {
            $this->finish($now, $trigger, ['result' => 'config', 'reason' => $blocking[0], 'http' => 0, 'hq_code' => ''], null, null);
            return new Outcome('config', $blocking[0]);
        }

        $nonce = Base64Url::encode($this->random->bytes(16));
        $site = (string) $config->site();
        // Claim the attempt first: a second press within a minute sees it and waits.
        $claim = $this->store->load();
        if ((int) ($claim['attempt_at'] ?? 0) <= $now) {
            $claim['attempt_at'] = $now;
            $claim['trigger'] = $trigger;
            $this->store->save($this->versioned($claim));
        }

        $sent = ['employees' => $facts['employees'], 'daily_workers' => $facts['daily_workers'], 'plugin_version' => $facts['plugin_version']];
        $response = $this->http->post($config->endpoint(), [
            'Authorization' => 'Bearer ' . (string) $config->key(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'text/plain',
        ], CheckBody::build($site, $nonce, $facts['plugin_version'], $facts['employees'], $facts['daily_workers'], $facts['wp'], $facts['php']));

        $previous = $this->store->load();
        $failures = (int) ($previous['failures'] ?? 0);
        $skew = null;
        $date = $response['headers']['date'] ?? '';
        if ($date !== '') {
            $t = strtotime($date);
            $skew = $t !== false ? $t - $now : null;
        }
        $mapped = $this->map($response, $config, $site, $nonce, $now);
        $retryAt = null;
        if ($mapped['result'] === 'ok') {
            $failures = 0;
        } elseif ($mapped['result'] !== 'unverified') {
            $failures++;
            if ($failures === 1 && in_array($mapped['result'], ['network', 'unavailable', 'bad_response'], true)) {
                $retryAt = $now + self::clamp($mapped['retry_after'], 1800, 21600);
            }
        }
        $fields = [
            'result' => $mapped['result'], 'reason' => $mapped['reason'], 'http' => $mapped['http'], 'hq_code' => $mapped['hq_code'],
            'failures' => $failures, 'skew' => $skew, 'sent' => $sent,
        ];
        if ($mapped['result'] === 'rate_limited' || $mapped['result'] === 'unavailable') {
            $fields['retry_until'] = $now + self::clamp($mapped['retry_after'], 60, 86400);
        }
        $this->finish($now, $trigger, $fields, $mapped['licence'], $mapped['licence'] !== null ? ['token' => $mapped['token'], 'nonce' => $nonce] : null);
        return new Outcome($mapped['result'], $mapped['reason'], $retryAt);
    }

    /**
     * @param array{error?:string, status:int, headers:array<string,string>, body:string} $r
     * @return array{result:string, reason:string, http:int, hq_code:string, retry_after:int, licence:?Licence, token:string}
     */
    private function map(array $r, Config $config, string $site, string $nonce, int $now): array
    {
        $out = ['result' => '', 'reason' => '', 'http' => (int) $r['status'], 'hq_code' => '', 'retry_after' => 0, 'licence' => null, 'token' => ''];
        if (isset($r['error'])) {
            $out['result'] = 'network';
            $out['reason'] = preg_match('/^[a-z0-9_]{1,40}$/D', $r['error']) ? $r['error'] : 'error';
            return $out;
        }
        $status = (int) $r['status'];
        $retryAfter = trim((string) ($r['headers']['retry-after'] ?? ''));
        $out['retry_after'] = preg_match('/^\d{1,9}$/D', $retryAfter) ? (int) $retryAfter : 0;
        if ($status === 200) {
            $token = trim($r['body']);
            if (strlen($token) > self::MAX_BODY || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token)) {
                $out['result'] = 'bad_response';
                return $out;
            }
            $verified = Token::verify($token, $config->keys()->bytes(), $site, $nonce, $now);
            if (!$verified['ok']) {
                $out['result'] = 'unverified';
                $out['reason'] = $verified['reason'];
                return $out;
            }
            $licence = Licence::fromArray($verified['payload']);
            if ($licence === null) {
                $out['result'] = 'unverified';
                $out['reason'] = 'bad_payload';
                return $out;
            }
            $out['result'] = 'ok';
            $out['licence'] = $licence;
            $out['token'] = $token;
            return $out;
        }
        $code = '';
        $json = json_decode($r['body'], true, 4);
        if (is_array($json) && isset($json['code']) && is_string($json['code']) && preg_match('/^[a-z_]{1,40}$/D', $json['code'])) {
            $code = $json['code'];
        }
        $out['hq_code'] = $code;
        if ($status >= 300 && $status < 400) {
            $out['result'] = 'redirect';
        } elseif ($status === 401) {
            $out['result'] = 'unauthorized';
        } elseif ($status === 403 && in_array($code, ['site_mismatch', 'https_required'], true)) {
            $out['result'] = $code;
        } elseif ($status === 429) {
            $out['result'] = 'rate_limited';
        } elseif ($status >= 500) {
            $out['result'] = 'unavailable';
        } elseif ($status >= 400) {
            $out['result'] = 'rejected';
        } else {
            $out['result'] = 'bad_response';
        }
        return $out;
    }

    /**
     * Merges this attempt into the stored state: the result only if no newer attempt was recorded meanwhile,
     * the licence only if it is at least as new as the stored one.
     *
     * @param array<string,mixed> $fields
     * @param array{token:string, nonce:string}|null $proof
     */
    private function finish(int $attemptAt, string $trigger, array $fields, ?Licence $licence, ?array $proof): void
    {
        $state = $this->store->load();
        if ((int) ($state['attempt_at'] ?? 0) <= $attemptAt) {
            $state = array_merge($state, $fields, ['attempt_at' => $attemptAt, 'trigger' => $trigger]);
            if (!isset($fields['retry_until'])) {
                unset($state['retry_until']);
            }
        }
        if ($licence !== null && $proof !== null) {
            $stored = isset($state['payload']['iat']) && is_int($state['payload']['iat']) ? $state['payload']['iat'] : PHP_INT_MIN;
            if ($licence->iat() >= $stored) {
                $state['payload'] = $licence->toArray();
                $state['token'] = $proof['token'];
                $state['nonce'] = $proof['nonce'];
                $state['ok_at'] = $attemptAt;
            }
        }
        $this->store->save($this->versioned($state));
    }

    /**
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function versioned(array $state): array
    {
        $state['v'] = self::STATE_VERSION;
        return $state;
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
