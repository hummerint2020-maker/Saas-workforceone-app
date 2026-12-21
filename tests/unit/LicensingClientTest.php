<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Licensing\Base64Url;
use WorkforceOne\Licensing\CheckBody;
use WorkforceOne\Licensing\Client;
use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\Data\Clock;
use WorkforceOne\Licensing\Data\Http;
use WorkforceOne\Licensing\Data\Random;
use WorkforceOne\Licensing\Data\StateStore;
use WorkforceOne\Licensing\Token;

/** Licensing, phase 4: the setup checks, the request body, and every HQ answer (docs/tasks/licensing-observe.md §2.1). */
final class LicensingClientTest extends TestCase
{
    private const NOW = 1798761600;

    /** @var array<int,array<string,mixed>> */
    private $sent = [];
    /** @var array<int,array<string,mixed>> */
    private $answers = [];
    /** @var array<string,mixed> */
    public $state = [];

    private static function pair(): string
    {
        return sodium_crypto_sign_seed_keypair(str_repeat("\x07", 32));
    }

    /** @param array<string,mixed> $over */
    private static function config(array $over = []): Config
    {
        return Config::fromValues(array_merge([
            'url' => 'https://hq.example.com/', 'key' => Base64Url::encode(str_repeat("\x01", 32)), 'key_file' => null,
            'trusted' => ['test1' => Base64Url::encode(sodium_crypto_sign_publickey(self::pair()))], 'allow_http' => false, 'multisite' => false,
            'home' => 'https://Acme.example.com', 'sodium' => true,
        ], $over));
    }

    /** @return array{employees:int, daily_workers:int, plugin_version:string, wp:string, php:string} */
    private static function facts(): array
    {
        return ['employees' => 12, 'daily_workers' => 3, 'plugin_version' => '3.31.197', 'wp' => '6.9', 'php' => '8.3.6'];
    }

    private function client(int $now = self::NOW): Client
    {
        $test = $this;
        $http = new class($test) implements Http {
            private $t;
            public function __construct($t) { $this->t = $t; }
            public function post(string $url, array $headers, string $body): array { return $this->t->answer($url, $headers, $body); }
        };
        $store = new class($test) implements StateStore {
            private $t;
            public function __construct($t) { $this->t = $t; }
            public function load(): array { return $this->t->state; }
            public function update(callable $change): bool
            {
                $next = $change($this->t->state);
                if (!is_array($next)) return false;
                $this->t->state = $next;
                return true;
            }
        };
        $clock = new class($now) implements Clock {
            private $n;
            public function __construct(int $n) { $this->n = $n; }
            public function now(): int { return $this->n; }
        };
        $random = new class() implements Random {
            public function bytes(int $length): string { return str_repeat("\x2a", $length); }
        };
        return new Client($http, $store, $clock, $random);
    }

    /** @param array<string,string> $headers @return array<string,mixed> */
    public function answer(string $url, array $headers, string $body): array
    {
        $this->sent[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
        $next = array_shift($this->answers);
        if (is_callable($next)) {
            $next = $next(json_decode($body, true));
        }
        return $next + ['status' => 0, 'headers' => [], 'body' => ''];
    }

    /** A token for this request, as HQ would sign it. @param array<string,mixed> $over */
    private static function signedFor(array $request, array $over = []): string
    {
        $payload = array_merge(['v' => 1, 'kid' => 'test1', 'sub' => 'acme', 'site' => $request['site'], 'nonce' => $request['nonce'], 'mode' => 'full', 'status' => 'active',
            'next_mode' => 'limited', 'next_at' => self::NOW + 40 * 86400, 'plan' => 'basic', 'plan_version' => 1, 'limits' => ['max_employees' => 25, 'max_daily_workers' => 10],
            'features' => ['breaks' => true], 'period_end' => '2027-01-31', 'iat' => self::NOW, 'exp' => self::NOW + 7 * 86400], $over);
        $enc = Base64Url::encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        return $enc . '.' . Base64Url::encode(sodium_crypto_sign_detached(Token::CONTEXT . $enc, sodium_crypto_sign_secretkey(self::pair())));
    }

    private function okAnswer(array $over = []): callable
    {
        return static function (array $request) use ($over): array {
            return ['status' => 200, 'headers' => ['content-type' => 'text/plain; charset=utf-8'], 'body' => self::signedFor($request, $over)];
        };
    }

    public function testConfig(): void
    {
        $c = self::config();
        $this->assertTrue($c->enabled());
        $this->assertSame([], $c->problems());
        $this->assertSame('https://hq.example.com/wp-json/wfo-hq/v1/license/check', $c->endpoint());
        $this->assertSame('acme.example.com', $c->site());
        $this->assertSame('AQEBAQEB', $c->keyPrefix());
        $this->assertSame('constant', $c->keySource());
        $this->assertFalse(self::config(['url' => ''])->enabled(), 'off without WFO_HQ_URL');
        $this->assertFalse(self::config(['multisite' => true])->enabled(), 'off on multisite');
        foreach ([[['url' => 'http://hq.example.com'], 'http_url'], [['url' => 'https://u:p@hq.example.com'], 'bad_url'], [['url' => 'https://hq.example.com/?x=1'], 'bad_url'],
                  [['url' => 'ftp://hq.example.com'], 'bad_url'], [['key' => 'short'], 'bad_key'], [['key' => Base64Url::encode(str_repeat("\x01", 31))], 'bad_key'],
                  [['key' => null], 'no_key'], [['key_file' => '/x/key', 'key_file_contents' => 'x'], 'key_twice'], [['key' => null, 'key_file' => '/x/key'], 'key_file_unreadable'],
                  [['home' => ''], 'bad_site_host'], [['sodium' => false], 'no_sodium']] as [$over, $problem]) {
            $this->assertContains($problem, self::config($over)->blocking(), (string) json_encode($over));
        }
        $file = self::config(['key' => null, 'key_file' => '/x/key', 'key_file_contents' => Base64Url::encode(str_repeat("\x02", 32)) . "\n"]);
        $this->assertSame([[], 'file'], [$file->blocking(), $file->keySource()], 'a key file with a trailing newline');
        $this->assertSame([], self::config(['url' => 'http://hq.test', 'allow_http' => true])->blocking(), 'http only with the test switch');
        $noKeys = self::config(['trusted' => []]);
        $this->assertSame(['no_trusted_keys'], $noKeys->problems());
        $this->assertSame([], $noKeys->blocking(), 'no trusted keys warns but still checks in (HQ records it)');
    }

    public function testCheckBody(): void
    {
        $body = json_decode(CheckBody::build('acme.example.com', 'KioqKioqKioqKioqKioqKg', '3.31.197', 2000000, -5, '6.9-RC1', CheckBody::cleanPhp(8, 3, 6)), true);
        $this->assertSame(['site', 'nonce', 'plugin_version', 'employees', 'daily_workers', 'mode_applied', 'wp', 'php'], array_keys($body));
        $this->assertSame([1000000, 0, 'none', '8.3.6'], [$body['employees'], $body['daily_workers'], $body['mode_applied'], $body['php']]);
        $this->assertArrayNotHasKey('wp', json_decode(CheckBody::build('a.b', 'n', '3.31.197', 1, 1, '6.9 beta <x>', '8.3.6'), true), 'a WordPress version HQ would refuse is left out');
        $this->assertSame(0, preg_match(CheckBody::PLATFORM_VERSION, '8.3.6-1+ubuntu22.04.1+deb.sury.org+1'), 'why PHP is sent in its clean form');
        $this->assertTrue(CheckBody::pluginVersionOk('3.31.197'));
        $this->assertFalse(CheckBody::pluginVersionOk('3.31'));
    }

    public function testAGoodAnswerIsVerifiedAndKept(): void
    {
        $this->answers = [$this->okAnswer()];
        $outcome = $this->client()->check(self::config(), self::facts(), 'cron');
        $this->assertSame(['ok', '', null], [$outcome->result, $outcome->reason, $outcome->retryAt]);
        $sent = $this->sent[0];
        $this->assertSame('https://hq.example.com/wp-json/wfo-hq/v1/license/check', $sent['url']);
        $this->assertSame('Bearer ' . Base64Url::encode(str_repeat("\x01", 32)), $sent['headers']['Authorization']);
        $this->assertSame(['acme.example.com', 'KioqKioqKioqKioqKioqKg', 12, 3, 'none'], [$sent['body']['site'], $sent['body']['nonce'], $sent['body']['employees'], $sent['body']['daily_workers'], $sent['body']['mode_applied']]);
        $this->assertSame(['ok', 1, self::NOW, 'full', 0], [$this->state['result'], $this->state['v'], $this->state['ok_at'], $this->state['payload']['mode'], $this->state['failures']]);
        $this->assertSame('KioqKioqKioqKioqKioqKg', $this->state['nonce'], 'the nonce is kept with the token (phase 5 checks it again)');
        $this->assertArrayNotHasKey('key', $this->state);
        $this->assertStringNotContainsString(Base64Url::encode(str_repeat("\x01", 32)), (string) json_encode($this->state), 'the licence key is stored nowhere');
    }

    /** @return array<string,array{0:array<string,mixed>,1:string,2:string,3:bool}> answer, result, reason or hq code, retry */
    private function failures(): array
    {
        return [
            '401'            => [['status' => 401, 'body' => '{"code":"unauthorized","message":"Unauthorized.","data":{"status":401}}'], 'unauthorized', 'unauthorized', false],
            '403 site'       => [['status' => 403, 'body' => '{"code":"site_mismatch","message":"x"}'], 'site_mismatch', 'site_mismatch', false],
            '403 https'      => [['status' => 403, 'body' => '{"code":"https_required"}'], 'https_required', 'https_required', false],
            '400'            => [['status' => 400, 'body' => '{"code":"request_invalid","message":"Missing or invalid field: wp"}'], 'rejected', 'request_invalid', false],
            '429'            => [['status' => 429, 'headers' => ['retry-after' => '600'], 'body' => '{"code":"rate_limited"}'], 'rate_limited', 'rate_limited', false],
            '503'            => [['status' => 503, 'headers' => ['retry-after' => '300'], 'body' => '{"code":"unavailable"}'], 'unavailable', 'unavailable', true],
            '500 html'       => [['status' => 500, 'body' => '<html>'], 'unavailable', '', true],
            'network'        => [['error' => 'http_request_failed'], 'network', 'http_request_failed', true],
            'redirect'       => [['status' => 302, 'headers' => [], 'body' => ''], 'redirect', '', false],
            'json token'     => [['status' => 200, 'body' => '"aaa.bbb"'], 'bad_response', '', true],
            'odd code'       => [['status' => 403, 'body' => '{"code":"<script>"}'], 'rejected', '', false],
        ];
    }

    public function testEveryFailureIsRecordedAndTheLastGoodLicenceKept(): void
    {
        foreach ($this->failures() as $name => [$answer, $result, $code, $retry]) {
            $this->state = [];
            $this->answers = [$this->okAnswer(), $answer];
            $this->client(self::NOW)->check(self::config(), self::facts(), 'cron');
            $outcome = $this->client(self::NOW + 3600)->check(self::config(), self::facts(), 'cron');
            $this->assertSame($result, $outcome->result, $name);
            $this->assertSame($result, $this->state['result'], $name);
            $this->assertSame($code, $result === 'network' ? $this->state['reason'] : $this->state['hq_code'], $name);
            $this->assertSame('full', $this->state['payload']['mode'] ?? null, $name . ': the last good licence survives');
            $this->assertSame(self::NOW, $this->state['ok_at'], $name);
            $this->assertSame(1, $this->state['failures'], $name);
            $this->assertSame($retry, $outcome->retryAt !== null, $name . ': one retry only after a network or HQ failure');
            $this->assertStringNotContainsString('Missing or invalid', (string) json_encode($this->state), $name . ': HQ\'s message is never stored');
        }
    }

    public function testRetryAndRateLimitTimes(): void
    {
        $this->answers = [['status' => 503, 'headers' => ['retry-after' => '300']], ['status' => 503, 'headers' => ['retry-after' => '99999999']]];
        $first = $this->client()->check(self::config(), self::facts(), 'cron');
        $this->assertSame(self::NOW + 1800, $first->retryAt, 'at least 30 minutes');
        $this->assertSame(self::NOW + 300, $this->state['retry_until'], 'HQ\'s Retry-After holds the button');
        $second = $this->client(self::NOW + 1800)->check(self::config(), self::facts(), 'retry');
        $this->assertNull($second->retryAt, 'the second failure in a row waits for the 12-hour check');
        $this->assertSame(2, $this->state['failures']);
        $this->assertSame(self::NOW + 1800 + 86400, $this->state['retry_until'], 'at most a day');
        $this->answers = [$this->okAnswer()];
        $this->assertSame('wait', $this->client(self::NOW + 7200)->check(self::config(), self::facts(), 'button')->result, 'the button waits while HQ\'s Retry-After holds');
        $this->client(self::NOW + 7200)->check(self::config(), self::facts(), 'cron');
        $this->assertSame([0, 'cron'], [$this->state['failures'], $this->state['trigger']]);
        $this->assertArrayNotHasKey('retry_until', $this->state, 'a success clears the wait');
    }

    public function testRefusedTokens(): void
    {
        foreach ([['site' => 'other.example.com'], ['nonce' => 'AAAAAAAAAAAAAAAAAAAAAA'], ['exp' => self::NOW], ['iat' => self::NOW + 601], ['kid' => 'nope'], ['mode' => 'god']] as $over) {
            $this->state = [];
            $this->answers = [$this->okAnswer($over)];
            $outcome = $this->client()->check(self::config(), self::facts(), 'cron');
            $this->assertSame('unverified', $outcome->result, (string) json_encode($over));
            $this->assertArrayNotHasKey('payload', $this->state, 'nothing unverified is kept');
        }
        $this->assertSame('bad_payload', $outcome->reason);
    }

    public function testSetupProblemsSendNothing(): void
    {
        $outcome = $this->client()->check(self::config(['key' => 'short']), self::facts(), 'button');
        $this->assertSame(['config', 'bad_key'], [$outcome->result, $outcome->reason]);
        $this->assertSame([], $this->sent);
        $facts = self::facts();
        $facts['plugin_version'] = '3.31';
        $this->assertSame('bad_plugin_version', $this->client()->check(self::config(), $facts, 'cron')->reason);
        $this->assertSame([], $this->sent);
    }

    public function testAnOlderAttemptOrLicenceNeverWins(): void
    {
        $this->answers = [$this->okAnswer(['iat' => self::NOW + 100, 'exp' => self::NOW + 700000])];
        $this->client(self::NOW + 100)->check(self::config(), self::facts(), 'button');
        // A slower check that started earlier finishes now, with an older licence.
        $this->answers = [function (array $request): array {
            $this->state['attempt_at'] = self::NOW + 100; // the newer attempt recorded meanwhile
            return ['status' => 200, 'body' => self::signedFor($request, ['iat' => self::NOW - 10, 'mode' => 'limited'])];
        }];
        $this->client(self::NOW)->check(self::config(), self::facts(), 'cron');
        $this->assertSame('full', $this->state['payload']['mode'], 'the newer licence stays');
        $this->assertSame([self::NOW + 100, 'button'], [$this->state['attempt_at'], $this->state['trigger']], 'the newer attempt stays the last one shown');
    }

    public function testAPressRacingAnotherWaitsInsideTheClaim(): void
    {
        $this->state = ['attempt_at' => self::NOW - 10, 'result' => 'ok'];
        $outcome = $this->client()->check(self::config(), self::facts(), 'button');
        $this->assertSame('wait', $outcome->result);
        $this->assertSame([], $this->sent, 'HQ is not asked twice');
        $this->assertSame(self::NOW - 10, $this->state['attempt_at']);
    }

    public function testAStoredAttemptFarAheadIsStale(): void
    {
        // The clock ran an hour fast during a check, then was corrected.
        $this->state = ['attempt_at' => self::NOW + 3600, 'result' => 'ok', 'failures' => 0];
        $this->answers = [['status' => 503], ['status' => 503]];
        $first = $this->client()->check(self::config(), self::facts(), 'cron');
        $this->assertSame([self::NOW, 'unavailable', 1], [$this->state['attempt_at'], $this->state['result'], $this->state['failures']], 'recorded, not hidden by the stale time');
        $this->assertNotNull($first->retryAt);
        $this->assertNull($this->client(self::NOW + 1800)->check(self::config(), self::facts(), 'retry')->retryAt, 'one retry only');
        $this->assertSame(2, $this->state['failures']);
    }

    public function testANotRecordedAttemptSchedulesNoRetry(): void
    {
        $this->answers = [function (array $request): array {
            $this->state['attempt_at'] = self::NOW + 100; // a newer attempt recorded meanwhile
            return ['status' => 503];
        }];
        $this->assertNull($this->client()->check(self::config(), self::facts(), 'cron')->retryAt);
    }

    public function testABlankAddressSendsNothing(): void
    {
        $outcome = $this->client()->check(self::config(['url' => '   ']), self::facts(), 'cron');
        $this->assertSame(['config', 'bad_url'], [$outcome->result, $outcome->reason]);
        $this->assertSame([], $this->sent);
    }

    public function testAConfigResultClearsWhatTheLastCheckSent(): void
    {
        $this->state = ['attempt_at' => self::NOW - 100, 'sent' => ['employees' => 1], 'skew' => 900, 'failures' => 1];
        $this->client()->check(self::config(['key' => 'short']), self::facts(), 'cron');
        $this->assertArrayNotHasKey('sent', $this->state);
        $this->assertArrayNotHasKey('skew', $this->state);
        $this->assertSame(1, $this->state['failures'], 'a setup problem is not an HQ failure');
    }
}
