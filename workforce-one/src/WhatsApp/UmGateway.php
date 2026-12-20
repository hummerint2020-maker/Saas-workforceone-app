<?php
namespace WorkforceOne\WhatsApp;

if (!defined('ABSPATH')) exit;

/**
 * Unlimited Messaging (https://unlimitedmessaging.app), the WhatsApp gateway the owner chose (docs/tasks/whatsapp.md §12–13):
 * the requests the plugin makes and how their answers are read. No webhook (Free plan): received messages are listed with
 * GET /message on a schedule. The base URL is fixed, never an administrator's setting; the key goes in the Authorization header only.
 *
 * Pure: no WordPress calls. A request is ['method','url','headers','body','timeout'].
 */
final class UmGateway
{
    public const BASE = 'https://api.unlimitedmessaging.app';
    /** The Free plan's line at the end of every text (it is part of the stored content). */
    public const WATERMARK = 'Sent with UnlimitedMessaging.app';
    public const PAGE = 100;

    /** @return array<string,mixed> */
    public static function sendRequest(string $key, string $accountId, string $to, string $text, bool $transactional): array
    {
        $body = ['recipient' => $to, 'text' => $text, 'priority' => $transactional ? 'transactional' : 'normal'];
        if ($accountId !== '') $body['accountId'] = $accountId;
        return ['method' => 'POST', 'url' => self::BASE . '/message', 'headers' => self::headers($key, true),
            'body' => (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'timeout' => 10];
    }

    /**
     * What a send's answer means. ok: sent (id); unknown: it may have gone (a timeout, or 2xx without an id); final: this message is
     * refused; stop: the whole site stops sending (key, scope, account); retry: try again later.
     * @return array{result:string,id:string,status:string,code:string,retry_after:int}
     */
    public static function sendResult(int $status, string $body, string $retryAfter = ''): array
    {
        $out = ['result' => 'retry', 'id' => '', 'status' => '', 'code' => 'http_' . $status, 'retry_after' => 0];
        if ($status >= 200 && $status < 300) {
            $j = json_decode($body, true);
            $id = is_array($j) && is_string($j['id'] ?? null) ? $j['id'] : '';
            if ($id === '' && is_array($j) && is_array($j['messages'][0] ?? null)) $id = (string) ($j['messages'][0]['id'] ?? '');
            return $id === '' ? ['result' => 'unknown', 'code' => 'no_id'] + $out
                : ['result' => 'ok', 'id' => $id, 'status' => strtoupper((string) ($j['status'] ?? 'PENDING')), 'code' => ''] + $out;
        }
        if ($status === 401) return ['result' => 'stop', 'code' => 'auth'] + $out;
        if ($status === 403) return ['result' => 'stop', 'code' => 'scope'] + $out;
        if ($status === 404) return ['result' => 'stop', 'code' => 'account'] + $out;
        if (in_array($status, [400, 409, 422], true)) return ['result' => 'final'] + $out;
        if ($status === 429) return ['result' => 'stop', 'code' => 'rate', 'retry_after' => max(60, min(3600, (int) $retryAfter))] + $out;
        return $out;   // 5xx and anything else: try again
    }

    /** Received WhatsApp messages of one account from $afterIso on, oldest first. @return array<string,mixed> */
    public static function inboundRequest(string $key, string $accountId, string $afterIso, int $page): array
    {
        $q = ['direction' => 'IN', 'channel' => 'WHATSAPP', 'isGroup' => 'false', 'hasMedia' => 'false', 'after' => $afterIso,
            'sort' => 'asc', 'limit' => self::PAGE, 'page' => max(1, $page)];
        if ($accountId !== '') $q['messagingAccountId'] = $accountId;
        return ['method' => 'GET', 'url' => self::BASE . '/message?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986), 'headers' => self::headers($key, false), 'body' => '', 'timeout' => 15];
    }

    /** Our own sent messages from $afterIso on (status of what we sent; a send that timed out). @return array<string,mixed> */
    public static function outboundRequest(string $key, string $accountId, string $afterIso, string $to = '', string $sort = 'asc', int $page = 1): array
    {
        $q = ['direction' => 'OUT', 'channel' => 'WHATSAPP', 'after' => $afterIso, 'sort' => $sort === 'desc' ? 'desc' : 'asc', 'limit' => self::PAGE, 'page' => max(1, $page)];
        if ($accountId !== '') $q['messagingAccountId'] = $accountId;
        if ($to !== '') $q['interlocutor'] = $to;
        return ['method' => 'GET', 'url' => self::BASE . '/message?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986), 'headers' => self::headers($key, false), 'body' => '', 'timeout' => 15];
    }

    /** @return array<string,mixed> */
    public static function accountsRequest(string $key): array
    {
        return ['method' => 'GET', 'url' => self::BASE . '/account', 'headers' => self::headers($key, false), 'body' => '', 'timeout' => 8];
    }

    /** @return array<string,mixed> */
    public static function accountRequest(string $key, string $accountId): array
    {
        return ['method' => 'GET', 'url' => self::BASE . '/account/' . rawurlencode($accountId), 'headers' => self::headers($key, false), 'body' => '', 'timeout' => 8];
    }

    /**
     * The received messages a page holds, after checking again what the query asked for: 1:1 WhatsApp chats on our account, typed
     * by the other person, not deleted, without media. The sender is the normalised number, or null when WhatsApp hides it.
     * @return array{items:list<array{id:string,from:?string,lid:?string,text:string,at:string,reply_to:string,reply_ext:string}>,pages:int}|null null: not a list
     */
    public static function parseInbound(string $body, string $accountId): ?array
    {
        $j = json_decode($body, true);
        if (!is_array($j) || !is_array($j['data'] ?? null)) return null;
        $items = [];
        foreach ($j['data'] as $m) {
            if (!is_array($m) || !is_string($m['id'] ?? null) || $m['id'] === '') continue;
            if (($m['direction'] ?? '') !== 'IN' || !empty($m['fromMe']) || !empty($m['sentViaUm']) || !empty($m['isGroup'])) continue;
            if (strtoupper((string) ($m['channel'] ?? 'WHATSAPP')) !== 'WHATSAPP' || !empty($m['deletedAt'])) continue;
            if ($accountId !== '' && isset($m['messagingAccountId']) && (string) $m['messagingAccountId'] !== $accountId) continue;
            if (!empty($m['attachments'])) continue;
            $at = (string) ($m['sentAt'] ?? '') ?: (string) ($m['createdAt'] ?? '');
            // reply_to / reply_ext: the message this one answers, when the person swiped it (W2 relies on it; checked first, owner 2026-12-06).
            $from = PhoneNumber::normalise((string) ($m['interlocutor'] ?? ''));
            // lid: the hidden WhatsApp id when there is no number (3.31.181); read only while hidden-number linking is on.
            $items[] = ['id' => $m['id'], 'from' => $from, 'lid' => $from === null ? PhoneNumber::hiddenId((string) ($m['interlocutor'] ?? '')) : null, 'text' => (string) ($m['content'] ?? ''), 'at' => $at,
                'reply_to' => is_scalar($m['replyToMessageId'] ?? null) ? (string) $m['replyToMessageId'] : '', 'reply_ext' => is_scalar($m['replyToExternalId'] ?? null) ? (string) $m['replyToExternalId'] : ''];
        }
        return ['items' => $items, 'pages' => max(1, (int) ($j['totalPages'] ?? 1))];
    }

    /** Our sent messages: id, the number, the gateway's status, and the text without the watermark's hash. @return list<array{id:string,to:?string,status:string,hash:string}>|null */
    public static function parseOutbound(string $body): ?array
    {
        $j = json_decode($body, true);
        if (!is_array($j) || !is_array($j['data'] ?? null)) return null;
        $out = [];
        foreach ($j['data'] as $m) {
            if (!is_array($m) || !is_string($m['id'] ?? null) || ($m['direction'] ?? '') !== 'OUT') continue;
            $out[] = ['id' => $m['id'], 'to' => PhoneNumber::normalise((string) ($m['interlocutor'] ?? '')), 'status' => strtoupper((string) ($m['status'] ?? '')),
                'hash' => hash('sha256', MessageText::stripWatermark((string) ($m['content'] ?? '')))];
        }
        return $out;
    }

    /**
     * One linked WhatsApp account's state. status: ACTIVE, INACTIVE, LINKING, PENDING, BLOCKED, DUPLICATE.
     * @param array<string,mixed> $a @return array{id:string,status:string,phone:string,blocked_until:string,sync:bool,interval:int,name:string}|null
     */
    public static function account(array $a): ?array
    {
        if (!is_string($a['id'] ?? null) || $a['id'] === '') return null;
        $channel = strtoupper((string) ($a['channel'] ?? $a['type'] ?? 'WHATSAPP'));
        if (strpos($channel, 'WHATSAPP') !== 0) return null;
        $phone = PhoneNumber::normalise((string) ($a['phone'] ?? ''));
        return ['id' => $a['id'], 'status' => strtoupper((string) ($a['status'] ?? '')), 'phone' => (string) $phone,
            'blocked_until' => (string) ($a['blockedUntil'] ?? ''), 'sync' => !array_key_exists('syncExternalMessages', $a) || !empty($a['syncExternalMessages']),
            'interval' => (int) ($a['sendIntervalSeconds'] ?? 0), 'name' => substr((string) ($a['name'] ?? ''), 0, 60)];
    }

    /** The WhatsApp accounts of a GET /account answer (a list, or {data: list}). @return list<array<string,mixed>>|null */
    public static function parseAccounts(string $body): ?array
    {
        $j = json_decode($body, true);
        if (!is_array($j)) return null;
        $list = isset($j['data']) && is_array($j['data']) ? $j['data'] : (self::isList($j) ? $j : null);
        if ($list === null) return null;
        $out = [];
        foreach ($list as $a) if (is_array($a) && ($x = self::account($a))) $out[] = $x;
        return $out;
    }

    /** One account (GET /account/{id}). @return array<string,mixed>|null */
    public static function parseAccount(string $body): ?array
    {
        $j = json_decode($body, true);
        if (is_array($j) && isset($j['data']) && is_array($j['data'])) $j = $j['data'];
        return is_array($j) ? self::account($j) : null;
    }

    /** An error text that may be stored: no key, no full number, short. */
    public static function errorText(string $text, string $key): string
    {
        if ($key !== '') $text = str_replace($key, '[key]', $text);
        $text = preg_replace('/\+?\d{9,15}/', '[number]', $text) ?? '';
        return substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, 160);
    }

    /** array_is_list() before PHP 8.1. @param array<mixed> $a */
    private static function isList(array $a): bool
    {
        $i = 0;
        foreach ($a as $k => $_) { if ($k !== $i++) return false; }
        return true;
    }

    /** @return array<string,string> */
    private static function headers(string $key, bool $json): array
    {
        $h = ['Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json'];
        if ($json) $h['Content-Type'] = 'application/json';
        return $h;
    }
}

