<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * Checks an ECDSA P-256 / SHA-256 signature made by the browser's WebCrypto (3.31.183, offline mode): WebCrypto gives the raw r||s
 * (64 bytes), OpenSSL wants DER. The public key is the SPKI the browser exported, base64.
 *
 * Pure (PHP's openssl only): no WordPress calls.
 */
final class EcdsaVerify
{
    /** A raw 64-byte r||s signature as DER, or '' when it is not one. */
    public static function rawToDer(string $raw): string
    {
        if (strlen($raw) !== 64) return '';
        $int = function (string $b): string {
            $b = ltrim($b, "\x00");
            if ($b === '') $b = "\x00";
            if (ord($b[0]) & 0x80) $b = "\x00" . $b;
            return "\x02" . chr(strlen($b)) . $b;
        };
        $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32, 32));
        return "\x30" . chr(strlen($seq)) . $seq;
    }

    /** An SPKI public key (base64, as exported) as PEM, or '' when it is not base64 of a plausible length. */
    public static function spkiPem(string $spkiB64): string
    {
        $der = base64_decode($spkiB64, true);
        if ($der === false || strlen($der) < 80 || strlen($der) > 200) return '';
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** Whether $sigRawB64 (base64 r||s) signs $data with the key. */
    public static function verify(string $data, string $sigRawB64, string $spkiB64): bool
    {
        if (!function_exists('openssl_verify')) return false;
        $raw = base64_decode($sigRawB64, true);
        $der = $raw === false ? '' : self::rawToDer($raw);
        $pem = self::spkiPem($spkiB64);
        if ($der === '' || $pem === '') return false;
        $key = openssl_pkey_get_public($pem);
        if ($key === false) return false;
        return openssl_verify($data, $der, $key, OPENSSL_ALGO_SHA256) === 1;
    }
}
