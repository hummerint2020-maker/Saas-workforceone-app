<?php
namespace WorkforceOne\WhatsApp;

if (!defined('ABSPATH')) exit;

/**
 * Linking by the code alone for a WhatsApp that hides its number (3.31.181, docs/tasks/whatsapp-lid.md, owner 2026-12-09): its switch.
 * Off by default. made: the contacts table has its columns (set the first time it is turned on; never undone).
 *
 * Pure: no WordPress calls.
 */
final class LidSettings
{
    public const DEFAULTS = ['on' => 0, 'made' => 0, 'on_at' => 0];

    /** @param mixed $saved @return array{on:int,made:int,on_at:int} */
    public static function get($saved): array
    {
        $s = self::DEFAULTS;
        if (!is_array($saved)) return $s;
        $s['on'] = !empty($saved['on']) ? 1 : 0;
        $s['made'] = !empty($saved['made']) ? 1 : 0;
        $s['on_at'] = max(0, (int) ($saved['on_at'] ?? 0));
        return $s;
    }

    /**
     * The form's value. $was: the saved settings; $now: when it is switched on; $made: the columns exist now.
     * @param array<string,mixed> $post @param array{on:int,made:int,on_at:int} $was @return array{on:int,made:int,on_at:int}
     */
    public static function fromPost(array $post, array $was, int $now, bool $made): array
    {
        $on = !empty($post['wa_lid']) ? 1 : 0;
        return ['on' => $on, 'made' => ($made || !empty($was['made'])) ? 1 : 0, 'on_at' => $on ? (empty($was['on']) ? $now : (int) ($was['on_at'] ?? $now)) : 0];
    }
}
