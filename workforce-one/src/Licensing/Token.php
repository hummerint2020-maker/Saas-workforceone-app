<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * HQ's signed licence (format v1): base64url(payload JSON) "." base64url(Ed25519 signature of
 * "wfohq.licence.v1." + base64url(payload)). verify() follows HQ's Token::verify and tools/verify-licence.php:
 * the same checks in the same order, the same reason codes.
 */
final class Token
{
    public const CONTEXT = 'wfohq.licence.v1.';
    public const MAX_IAT_SKEW = 600;
    public const MAX_LENGTH = 8192;

    /**
     * @param array<string,string> $keys kid => 32-byte public key
     * @return array{ok:bool, reason:string, payload:array<string,mixed>}
     */
    public static function verify(string $token, array $keys, string $site, string $nonce, int $now): array
    {
        return self::check($token, $keys, $site, $nonce, $now);
    }

    /**
     * The licence kept in ews_license_state, checked again on every request (phase 5): the same checks, except that
     * iat and exp are not compared with the clock (EffectiveMode decides what an expired licence means). They must
     * still be integers. The stored payload is never trusted: only what this returns.
     *
     * @param array<string,string> $keys kid => 32-byte public key
     * @return array{ok:bool, reason:string, payload:array<string,mixed>}
     */
    public static function verifyStored(string $token, array $keys, string $site, string $nonce): array
    {
        return self::check($token, $keys, $site, $nonce, null);
    }

    /**
     * @param array<string,string> $keys
     * @return array{ok:bool, reason:string, payload:array<string,mixed>}
     */
    private static function check(string $token, array $keys, string $site, string $nonce, ?int $now): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || strlen($token) > self::MAX_LENGTH) {
            return self::refuse('malformed');
        }
        $json = Base64Url::decode($parts[0]);
        $signature = Base64Url::decode($parts[1]);
        if ($json === null || $signature === null || strlen($signature) !== 64) {
            return self::refuse('malformed');
        }
        $payload = json_decode($json, true, 8);
        if (!is_array($payload) || !isset($payload['kid']) || !is_string($payload['kid'])) {
            return self::refuse('malformed');
        }
        $key = $keys[$payload['kid']] ?? null;
        if (!is_string($key) || strlen($key) !== 32) {
            return self::refuse('unknown_kid');
        }
        try {
            $valid = sodium_crypto_sign_verify_detached($signature, self::CONTEXT . $parts[0], $key);
        } catch (\Throwable $e) {
            $valid = false;
        }
        if (!$valid) {
            return self::refuse('bad_signature');
        }
        if (($payload['v'] ?? null) !== 1) {
            return self::refuse('bad_version');
        }
        if (($payload['site'] ?? null) !== $site) {
            return self::refuse('site_mismatch');
        }
        if (!isset($payload['nonce']) || !is_string($payload['nonce']) || !hash_equals($payload['nonce'], $nonce)) {
            return self::refuse('nonce_mismatch');
        }
        if (!isset($payload['iat']) || !is_int($payload['iat']) || ($now !== null && $payload['iat'] > $now + self::MAX_IAT_SKEW)) {
            return self::refuse('iat_future');
        }
        if (!isset($payload['exp']) || !is_int($payload['exp']) || ($now !== null && $payload['exp'] <= $now)) {
            return self::refuse('expired');
        }
        return ['ok' => true, 'reason' => '', 'payload' => $payload];
    }

    /** @return array{ok:bool, reason:string, payload:array<string,mixed>} */
    private static function refuse(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'payload' => []];
    }
}
