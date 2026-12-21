<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * base64url without padding, decoded strictly (HQ's rule, byte for byte): only the alphabet, no padding, and the text
 * must be the one canonical encoding of its bytes, so a changed last character never decodes to the same bytes.
 */
final class Base64Url
{
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]*$/', $text) || strlen($text) % 4 === 1) {
            return null;
        }
        $bytes = base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (4 - strlen($text) % 4) % 4), true);
        if ($bytes === false || self::encode($bytes) !== $text) {
            return null;
        }
        return $bytes;
    }
}
