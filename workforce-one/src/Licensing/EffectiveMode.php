<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * Which mode the site applies now (docs/tasks/licensing-enforce.md §3). Pure: the stored state, the setup, the clock.
 * The stored payload is never trusted; the stored token is verified again. An HQ outage never stops attendance:
 * a full licence past its exp gives limited, never blocked, and a licence that cannot be verified gives limited.
 */
final class EffectiveMode
{
    /** An existing company switched on with no licence yet stays full this long. */
    public const FIRST_WAIT = 604800;

    public const MODES = ['full', 'limited', 'blocked', 'setup'];

    /** @param array<string,mixed> $state ews_license_state */
    public static function decide(Config $config, array $state, int $now): Effective
    {
        $enforce = $config->enforce();
        if ($config->keys()->kids() === []) {
            return new Effective('full', 'no_trusted_keys', false);
        }
        $token = isset($state['token']) && is_string($state['token']) ? $state['token'] : '';
        if ($token === '') {
            if ($config->startMode() === 'setup') {
                return new Effective('setup', 'awaiting_setup', $enforce);
            }
            // While enforcing, the 7 days count from the first request that enforced (enforce_since), so weeks of observing
            // before WFO_HQ_ENFORCE was set do not use them up; while observing, from the first check (since).
            $key = $enforce ? 'enforce_since' : 'since';
            $since = isset($state[$key]) && is_int($state[$key]) ? $state[$key] : $now;
            $until = $since + self::FIRST_WAIT;
            return $now < $until ? new Effective('full', 'first_wait', $enforce, null, '', $until)
                                 : new Effective('limited', 'first_overdue', $enforce);
        }
        $nonce = isset($state['nonce']) && is_string($state['nonce']) ? $state['nonce'] : '';
        $checked = Token::verifyStored($token, $config->keys()->bytes(), (string) $config->site(), $nonce);
        $licence = $checked['ok'] ? Licence::fromArray($checked['payload']) : null;
        if ($licence === null) {
            return new Effective('limited', 'unverified', $enforce, null, $checked['ok'] ? 'bad_payload' : $checked['reason']);
        }

        $mode = $licence->mode();
        $reason = 'licence';
        $nextMode = $licence->nextMode();
        $nextAt = $licence->nextAt();
        if ($nextMode !== null && $nextAt !== null && $now >= $nextAt) {
            $mode = $nextMode;
            $reason = 'scheduled';
            $nextMode = null;
            $nextAt = null;
        }
        $expired = $now >= $licence->exp();
        if ($expired && $mode === 'full') {
            $mode = 'limited';
            $reason = 'unconfirmed';
        }
        $changes = [];
        if ($nextAt !== null) $changes[] = $nextAt;
        if (!$expired && $mode === 'full') $changes[] = $licence->exp();
        return new Effective($mode, $reason, $enforce, $licence, '', $changes !== [] ? min($changes) : null, $nextMode, $nextAt, $expired);
    }
}
