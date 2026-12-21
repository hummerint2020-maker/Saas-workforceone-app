<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Licensing\Base64Url;
use WorkforceOne\Licensing\Licence;
use WorkforceOne\Licensing\SiteHost;
use WorkforceOne\Licensing\Token;
use WorkforceOne\Licensing\TrustedKeys;

/** Licensing, phase 4: the licence check follows HQ's Token::verify and tools/verify-licence.php exactly. */
final class LicensingTokenTest extends TestCase
{
    private const SITE = 'acme.example.com';

    /** @return array<string,mixed> */
    private static function vector(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/licence-v1-vector.json'), true);
    }

    /** @return array{0:string,1:string} [secret key, public key] from a fixed test seed */
    private static function pair(): array
    {
        $pair = sodium_crypto_sign_seed_keypair(str_repeat("\x07", 32));
        return [sodium_crypto_sign_secretkey($pair), sodium_crypto_sign_publickey($pair)];
    }

    /** @param array<string,mixed> $over */
    private static function payload(array $over = []): array
    {
        return array_merge(['v' => 1, 'kid' => 'test1', 'sub' => 'acme', 'site' => self::SITE, 'nonce' => 'KioqKioqKioqKioqKioqKg', 'mode' => 'full', 'status' => 'trial',
            'next_mode' => 'limited', 'next_at' => 1799971200, 'plan' => 'basic', 'plan_version' => 1, 'limits' => ['max_employees' => 25], 'features' => ['breaks' => true],
            'period_end' => null, 'iat' => 1798761600, 'exp' => 1798761600 + 7 * 86400], $over);
    }

    /** @param array<string,mixed> $payload */
    private static function sign(array $payload, ?string $secret = null): string
    {
        $enc = Base64Url::encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        return $enc . '.' . Base64Url::encode(sodium_crypto_sign_detached(Token::CONTEXT . $enc, $secret ?? self::pair()[0]));
    }

    /** @return array<string,string> */
    private static function keys(): array
    {
        return ['test1' => self::pair()[1]];
    }

    public function testAcceptsTheVectorMadeByHqsOwnCode(): void
    {
        $v = self::vector();
        $r = Token::verify($v['token'], ['test1' => (string) Base64Url::decode($v['public_key'])], $v['site'], $v['nonce'], $v['now']);
        $this->assertTrue($r['ok'], $r['reason']);
        $this->assertSame($v['payload'], $r['payload']);
        $this->assertSame(self::pair()[1], Base64Url::decode($v['public_key']), 'the vector uses the published test seed');
        $licence = Licence::fromArray($r['payload']);
        $this->assertNotNull($licence);
        $this->assertSame(['full', 'trial', 'limited', 25], [$licence->mode(), $licence->status(), $licence->nextMode(), $licence->limits()['max_employees']]);
    }

    public function testTheRefusalsOfIssue4(): void
    {
        $now = 1798761600 + 60;
        $token = self::sign(self::payload());
        $nonce = 'KioqKioqKioqKioqKioqKg';
        $this->assertTrue(Token::verify($token, self::keys(), self::SITE, $nonce, $now)['ok']);
        $other = sodium_crypto_sign_keypair();
        $this->assertSame('bad_signature', Token::verify($token, ['test1' => sodium_crypto_sign_publickey($other)], self::SITE, $nonce, $now)['reason'], 'bad signature');
        $this->assertSame('site_mismatch', Token::verify($token, self::keys(), 'other.example.com', $nonce, $now)['reason'], 'another site');
        $this->assertSame('expired', Token::verify($token, self::keys(), self::SITE, $nonce, 1798761600 + 7 * 86400)['reason'], 'expired at exp');
        $this->assertTrue(Token::verify($token, self::keys(), self::SITE, $nonce, 1798761600 + 7 * 86400 - 1)['ok'], 'a second before exp');
        $this->assertSame('iat_future', Token::verify($token, self::keys(), self::SITE, $nonce, 1798761600 - 601)['reason'], 'iat in the future');
        $this->assertTrue(Token::verify($token, self::keys(), self::SITE, $nonce, 1798761600 - 600)['ok'], 'a clock 10 minutes behind');
        $this->assertSame('unknown_kid', Token::verify($token, ['other' => self::pair()[1]], self::SITE, $nonce, $now)['reason'], 'unknown kid');
        $this->assertSame('nonce_mismatch', Token::verify($token, self::keys(), self::SITE, 'AAAAAAAAAAAAAAAAAAAAAA', $now)['reason']);
    }

    public function testEveryChangedCharacterIsRefused(): void
    {
        $token = self::sign(self::payload());
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        for ($i = 0, $n = strlen($token); $i < $n; $i++) {
            if ($token[$i] === '.') continue;
            $changed = $token;
            $changed[$i] = $alphabet[(strpos($alphabet, $token[$i]) + 1) % 64];
            $this->assertFalse(Token::verify($changed, self::keys(), self::SITE, 'KioqKioqKioqKioqKioqKg', 1798761660)['ok'], 'position ' . $i);
        }
    }

    public function testShapeAndVersion(): void
    {
        $now = 1798761660;
        $nonce = 'KioqKioqKioqKioqKioqKg';
        $this->assertSame('bad_version', Token::verify(self::sign(self::payload(['v' => 2])), self::keys(), self::SITE, $nonce, $now)['reason']);
        $this->assertSame('bad_version', Token::verify(self::sign(self::payload(['v' => '1'])), self::keys(), self::SITE, $nonce, $now)['reason']);
        $this->assertSame('iat_future', Token::verify(self::sign(self::payload(['iat' => '1798761600'])), self::keys(), self::SITE, $nonce, $now)['reason'], 'iat as a string');
        $missingExp = self::payload();
        unset($missingExp['exp']);
        $this->assertSame('expired', Token::verify(self::sign($missingExp), self::keys(), self::SITE, $nonce, $now)['reason']);
        $this->assertSame('malformed', Token::verify(self::sign(self::payload(['kid' => 7])), self::keys(), self::SITE, $nonce, $now)['reason'], 'kid not a string');
        $token = self::sign(self::payload());
        foreach (['', 'abc', $token . '.x', str_replace('.', '', $token), $token . '=', str_repeat('A', 8193) . '.A'] as $bad) {
            $this->assertSame('malformed', Token::verify($bad, self::keys(), self::SITE, $nonce, $now)['reason']);
        }
        [$p] = explode('.', $token);
        $this->assertSame('malformed', Token::verify($p . '.' . Base64Url::encode(str_repeat("\0", 63)), self::keys(), self::SITE, $nonce, $now)['reason'], 'a short signature');
        $bare = $p . '.' . Base64Url::encode(sodium_crypto_sign_detached($p, self::pair()[0]));
        $this->assertSame('bad_signature', Token::verify($bare, self::keys(), self::SITE, $nonce, $now)['reason'], 'no context prefix, no licence');
        $deep = self::payload(['limits' => ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g' => 1]]]]]]]]);
        $this->assertSame('malformed', Token::verify(self::sign($deep), self::keys(), self::SITE, $nonce, $now)['reason'], 'JSON nested deeper than 8');
    }

    public function testLicenceShape(): void
    {
        $this->assertNotNull(Licence::fromArray(self::payload(['extra' => 'ignored'])));
        foreach ([['mode' => 'god'], ['status' => 'Trial'], ['next_mode' => 'limited', 'next_at' => null], ['plan' => ''], ['plan_version' => '1'],
                  ['limits' => ['max_employees' => -1]], ['limits' => [25]], ['features' => ['breaks' => 1]], ['period_end' => '31/01/2027'], ['sub' => null]] as $bad) {
            $this->assertNull(Licence::fromArray(self::payload($bad)), (string) json_encode($bad));
        }
        $this->assertNotNull(Licence::fromArray(self::payload(['next_mode' => null, 'next_at' => null, 'limits' => [], 'features' => []])));
    }

    public function testBase64UrlIsStrict(): void
    {
        foreach (['', "\0", random_bytes(16), random_bytes(32)] as $bytes) {
            $this->assertSame($bytes, Base64Url::decode(Base64Url::encode($bytes)));
        }
        foreach (['ab+c', 'abc=', 'abcde', 'ab/c'] as $bad) {
            $this->assertNull(Base64Url::decode($bad), $bad);
        }
        $text = Base64Url::encode(str_repeat("\xAB", 16));
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $sibling = $text;
        $sibling[21] = $alphabet[strpos($alphabet, $text[21]) ^ 1];
        $this->assertNull(Base64Url::decode($sibling), 'changed unused bits are refused');
    }

    public function testSiteHostMatchesHq(): void
    {
        $this->assertSame('acme.example.com', SiteHost::normalize('ACME.example.com.'));
        $this->assertSame('acme.example.com', SiteHost::fromUrl('https://acme.example.com:8443/wp'));
        $this->assertSame('www.acme.example.com', SiteHost::fromUrl('https://www.acme.example.com'));
        $this->assertNull(SiteHost::normalize('acme.example.com:443'));
        $this->assertNull(SiteHost::normalize('-bad.example.com'));
        $this->assertNull(SiteHost::fromUrl('not a url'));
    }

    public function testTrustedKeys(): void
    {
        $shipped = TrustedKeys::fromValues(null)->kids();
        if (strpos(TrustedKeys::SHIPPED['2026a'] ?? '', 'PLACEHOLDER') === 0) {
            $this->assertSame([], $shipped, 'until HQ\'s real key is pasted, the placeholder is ignored');
        } else {
            $this->assertSame(array_keys(TrustedKeys::SHIPPED), $shipped, 'every shipped key is well formed');
        }
        $pub = Base64Url::encode(self::pair()[1]);
        $keys = TrustedKeys::fromValues(['test1' => $pub, 'BAD' => $pub, 'short' => 'abc', '2027' => $pub, '' => $pub]);
        $this->assertSame(['test1', '2027'], $keys->kids(), 'the override replaces the list, malformed entries dropped, an all-digit kid kept');
        $this->assertSame(self::pair()[1], $keys->bytes()['test1']);
    }
}
