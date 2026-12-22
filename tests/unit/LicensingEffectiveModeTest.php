<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Licensing\Base64Url;
use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\EffectiveMode;
use WorkforceOne\Licensing\Token;

/** Licensing, phase 5: the effective mode (docs/tasks/licensing-enforce.md §3), every rule and its boundaries. */
final class LicensingEffectiveModeTest extends TestCase
{
    private const NOW = 1798761600;
    private const NONCE = 'KioqKioqKioqKioqKioqKg';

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
            'home' => 'https://acme.example.com', 'sodium' => true, 'enforce' => true,
        ], $over));
    }

    /** @param array<string,mixed> $over */
    private static function token(array $over = []): string
    {
        $payload = array_merge(['v' => 1, 'kid' => 'test1', 'sub' => 'acme', 'site' => 'acme.example.com', 'nonce' => self::NONCE, 'mode' => 'full', 'status' => 'active',
            'next_mode' => null, 'next_at' => null, 'plan' => 'basic', 'plan_version' => 1, 'limits' => ['max_employees' => 25, 'max_daily_workers' => 10],
            'features' => ['breaks' => true], 'period_end' => '2027-01-31', 'iat' => self::NOW - 100, 'exp' => self::NOW + 7 * 86400], $over);
        $enc = Base64Url::encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        return $enc . '.' . Base64Url::encode(sodium_crypto_sign_detached(Token::CONTEXT . $enc, sodium_crypto_sign_secretkey(self::pair())));
    }

    /** @param array<string,mixed> $over @return array<string,mixed> */
    private static function state(array $over = []): array
    {
        return ['v' => 1, 'token' => self::token($over), 'nonce' => self::NONCE, 'payload' => ['mode' => 'full'], 'since' => self::NOW - 86400];
    }

    /** @param array<string,mixed> $state @return array{0:string,1:string,2:bool} */
    private static function decide(array $state, int $now = self::NOW, ?Config $config = null): array
    {
        $e = EffectiveMode::decide($config ?? self::config(), $state, $now);
        return [$e->mode, $e->reason, $e->enforced];
    }

    public function testAVerifiedLicenceGivesItsMode(): void
    {
        foreach (['full', 'limited', 'blocked', 'setup'] as $mode) {
            $this->assertSame([$mode, 'licence', true], self::decide(self::state(['mode' => $mode])));
        }
        $e = EffectiveMode::decide(self::config(), self::state(), self::NOW);
        $this->assertSame(25, $e->limit('max_employees'));
        $this->assertSame(self::NOW + 7 * 86400, $e->changesAt, 'a full licence changes by itself at its exp');
        $this->assertSame(['full', 'full'], [$e->applied(), $e->reported()]);
    }

    public function testObservingComputesButAppliesNothing(): void
    {
        $e = EffectiveMode::decide(self::config(['enforce' => null]), self::state(['mode' => 'blocked']), self::NOW);
        $this->assertSame(['blocked', false, 'full', 'none'], [$e->mode, $e->enforced, $e->applied(), $e->reported()]);
        $this->assertNull($e->limit('max_employees'), 'no limit while observing');
        $this->assertFalse(self::config(['enforce' => 'yes'])->enforce(), 'only true switches it on');
    }

    public function testNoTrustedKeyEnforcesNothing(): void
    {
        $this->assertSame(['full', 'no_trusted_keys', false], self::decide(self::state(['mode' => 'blocked']), self::NOW, self::config(['trusted' => []])));
    }

    public function testNextModeAppliesAtNextAtOffline(): void
    {
        $state = self::state(['mode' => 'full', 'status' => 'past_due', 'next_mode' => 'limited', 'next_at' => self::NOW + 10]);
        $this->assertSame(['full', 'licence', true], self::decide($state, self::NOW + 9));
        $this->assertSame(['limited', 'scheduled', true], self::decide($state, self::NOW + 10), 'inclusive');
        $e = EffectiveMode::decide(self::config(), $state, self::NOW);
        $this->assertSame([self::NOW + 10, 'limited', self::NOW + 10], [$e->changesAt, $e->nextMode, $e->nextAt]);
    }

    public function testAnOutageNeverStopsAttendance(): void
    {
        $exp = self::NOW + 100;
        $this->assertSame(['full', 'licence', true], self::decide(self::state(['exp' => $exp]), $exp - 1));
        $this->assertSame(['limited', 'unconfirmed', true], self::decide(self::state(['exp' => $exp]), $exp), 'full past exp: limited, not blocked');
        $this->assertSame(['blocked', 'licence', true], self::decide(self::state(['mode' => 'blocked', 'exp' => $exp]), $exp + 9999), 'an outage never softens a suspension');
        $this->assertTrue(EffectiveMode::decide(self::config(), self::state(['mode' => 'blocked', 'exp' => $exp]), $exp)->expired);
        // limited with blocked next, during an outage: blocked at next_at
        $state = self::state(['mode' => 'limited', 'next_mode' => 'blocked', 'next_at' => $exp + 50, 'exp' => $exp]);
        $this->assertSame(['limited', 'licence', true], self::decide($state, $exp + 49));
        $this->assertSame(['blocked', 'scheduled', true], self::decide($state, $exp + 50));
        // full with limited next after exp: limited (unconfirmed) at exp already
        $state = self::state(['mode' => 'full', 'next_mode' => 'limited', 'next_at' => $exp + 50, 'exp' => $exp]);
        $this->assertSame(['limited', 'unconfirmed', true], self::decide($state, $exp));
    }

    public function testTheStoredPayloadIsNeverTrusted(): void
    {
        $state = self::state(['mode' => 'limited']);
        $state['payload'] = ['mode' => 'full'];
        $this->assertSame('limited', self::decide($state)[0], 'only the signed token counts');
        $state['token'] = substr($state['token'], 0, -2) . (substr($state['token'], -2, 1) === 'A' ? 'BA' : 'AA');
        $this->assertSame(['limited', 'unverified', true], self::decide($state), 'a changed token: limited, never blocked');
        $state = self::state();
        $state['nonce'] = 'AAAAAAAAAAAAAAAAAAAAAA';
        $this->assertSame(['limited', 'unverified', true], self::decide($state));
        $this->assertSame('nonce_mismatch', EffectiveMode::decide(self::config(), $state, self::NOW)->detail);
        $this->assertSame('site_mismatch', EffectiveMode::decide(self::config(['home' => 'https://other.example.com']), self::state(), self::NOW)->detail, 'site moved');
        $this->assertSame('unknown_kid', EffectiveMode::decide(self::config(), self::state(['kid' => 'gone']), self::NOW)->detail);
        $this->assertSame('bad_payload', EffectiveMode::decide(self::config(), self::state(['mode' => 'god']), self::NOW)->detail);
    }

    public function testNoLicenceYet(): void
    {
        $since = self::NOW - 100;
        $this->assertSame(['full', 'first_wait', true], self::decide(['enforce_since' => $since]));
        $this->assertSame(['full', 'first_wait', true], self::decide([]), 'just switched on');
        $this->assertSame($since + EffectiveMode::FIRST_WAIT, EffectiveMode::decide(self::config(), ['enforce_since' => $since], self::NOW)->changesAt);
        $this->assertSame(['limited', 'first_overdue', true], self::decide(['enforce_since' => $since], $since + EffectiveMode::FIRST_WAIT));
        $this->assertSame(['full', 'first_wait', true], self::decide(['since' => self::NOW - 30 * 86400, 'enforce_since' => $since]), 'weeks of observing do not use up the 7 days');
        $this->assertSame(['full', 'first_wait', true], self::decide(['since' => self::NOW - 30 * 86400]), 'enforcing just switched on after observing');
        $this->assertSame(['limited', 'first_overdue', false], self::decide(['since' => self::NOW - 30 * 86400], self::NOW, self::config(['enforce' => false])), 'observing counts from the first check');
        $this->assertSame(['setup', 'awaiting_setup', true], self::decide(['enforce_since' => $since], self::NOW, self::config(['start_mode' => 'setup'])));
        $this->assertSame('full', self::config(['start_mode' => 'blocked'])->startMode(), 'only setup is accepted');
        $this->assertSame(['full', 'licence', true], self::decide(self::state(), self::NOW, self::config(['start_mode' => 'setup'])), 'the first licence ends setup');
    }

    public function testVerifyStoredIgnoresTheClockOnly(): void
    {
        $keys = ['test1' => sodium_crypto_sign_publickey(self::pair())];
        $old = self::token(['iat' => 1000, 'exp' => 2000]);
        $this->assertTrue(Token::verifyStored($old, $keys, 'acme.example.com', self::NONCE)['ok']);
        $this->assertSame('expired', Token::verify($old, $keys, 'acme.example.com', self::NONCE, self::NOW)['reason'], 'verify() keeps its time checks');
        $this->assertSame('malformed', Token::verifyStored('x', $keys, 'acme.example.com', self::NONCE)['reason']);
        $noExp = self::token(['exp' => 'soon']);
        $this->assertSame('expired', Token::verifyStored($noExp, $keys, 'acme.example.com', self::NONCE)['reason'], 'exp must still be an integer');
    }
}
