<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * The HQ signing keys this version trusts: kid => public key (base64url of 32 bytes). Paste the line that HQ's
 * `wp wfo-hq signing-key create` prints (or its Signing keys page shows). WFO_HQ_TRUSTED_KEYS in wp-config.php replaces
 * the list (tests, or dropping a leaked key without a release). Malformed entries, like the placeholder, are ignored.
 */
final class TrustedKeys
{
    public const SHIPPED = [
        '2026a' => 'PLACEHOLDER-SET-FROM-HQ-SIGNING-KEYS-PAGE',
    ];

    /** @var array<string,string> kid => 32 raw bytes */
    private $keys = [];

    /** @param array<mixed,mixed> $values */
    private function __construct(array $values)
    {
        foreach ($values as $kid => $encoded) {
            $kid = (string) $kid; // PHP turns an all-digit key such as '2027' into an integer
            if (!preg_match('/^[a-z0-9]{1,16}$/D', $kid) || !is_string($encoded)) {
                continue;
            }
            $raw = Base64Url::decode($encoded);
            if ($raw !== null && strlen($raw) === 32) {
                $this->keys[$kid] = $raw;
            }
        }
    }

    /** @param array<mixed,mixed>|null $override the WFO_HQ_TRUSTED_KEYS array, or null to use the shipped list */
    public static function fromValues(?array $override): self
    {
        return new self($override ?? self::SHIPPED);
    }

    /** @return array<string,string> kid => 32 raw bytes */
    public function bytes(): array
    {
        return $this->keys;
    }

    /** @return list<string> */
    public function kids(): array
    {
        return array_map('strval', array_keys($this->keys));
    }
}
