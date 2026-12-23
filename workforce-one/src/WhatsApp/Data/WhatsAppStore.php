<?php
namespace WorkforceOne\WhatsApp\Data;

if (!defined('ABSPATH')) exit;

/**
 * WhatsApp's tables (3.31.178, docs/tasks/whatsapp.md §13.7): who linked which number (sealed, with a keyed hash to find it), the
 * messages waiting or sent (the text is kept only until it is sent), and the received messages already handled (no text at all).
 * Made only when the feature is first turned on; before that every read is empty. Times are UTC.
 */
interface WhatsAppStore
{
    public function exists(): bool;

    /** Makes the tables; with $force also when they exist (adds new columns, keys and the daily table on an upgrade). */
    public function ensureSchema(bool $force = false): bool;

    /** Contacts of these users in any state (one query). @param list<int> $userIds @return array<int,object> by user id */
    public function contactsOf(array $userIds): array;

    /** Adds to the day's counters: "reason|kind" => n, in one statement. @param array<string,int> $counts */
    public function tally(string $day, array $counts): void;

    /** Notification rows since $since grouped by (today, status, reason, gw_status). @return list<object> */
    public function summary(string $since, string $todayStart): array;

    /** Counted reasons since a day, grouped by (today, reason, kind). @return list<object> */
    public function dailySums(string $sinceDay, string $today, string $toDay = ''): array;

    /**
     * One page of the log, newest first; keyset on id (before / after).
     * @param array{from_utc:string,to_utc:string,status?:list<string>,gw?:list<string>,user?:int,kind?:string,before?:int,after?:int} $f
     * @return list<object>
     */
    public function page(array $f, int $limit): array;

    /** Failed messages since a time (the daily alert). */
    public function countFailedSince(string $since): int;

    /** The outbox row of each in-app notification id. @param list<int> $nids @return array<int,object> by nid */
    public function byNids(array $nids): array;

    /** The contact of a WordPress user, or null. */
    public function contactByUser(int $userId): ?object;

    /** The contact with this number hash, or null. */
    public function contactByHash(string $hash): ?object;

    /** Confirmed contacts of these users. @param list<int> $userIds @return array<int,object> by user id */
    public function confirmed(array $userIds): array;

    /** Inserts or updates the user's contact. @param array<string,mixed> $fields */
    public function saveContact(int $userId, array $fields): bool;

    /** Clears this number hash from any other user's contact that is not confirmed (they typed it but never sent START). */
    public function releaseHash(string $hash, int $exceptUser): void;

    /** Every contact, newest first. @return list<object> */
    public function contacts(int $limit): array;

    /** @return array<string,int> state => contacts */
    public function contactCounts(): array;

    /** @param array<string,mixed> $row @return int the new id, 0 on failure */
    public function queue(array $row): int;

    /** Queued messages due by $now, oldest first. @return list<object> */
    public function due(string $now, int $limit): array;

    /** Queued messages of one user (for a summary). @return list<object> */
    public function queuedFor(int $userId): array;

    /** queued → sending; false when another run took it. */
    public function claim(int $id, string $now): bool;

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): bool;

    /** @param list<int> $ids @param array<string,mixed> $fields */
    public function updateMany(array $ids, array $fields): void;

    /** Sent since these times: [person_day, person_hour, site_day, site_minute]. @return array<string,int> */
    public function sentCounts(int $userId, string $day, string $hour, string $minute): array;

    /** Messages whose send may or may not have gone (a timeout), or left "sending" by a run that died. @return list<object> */
    public function unsure(string $staleBefore): array;

    /** Sent messages since $since with the gateway's id (for their delivery status). @return list<object> */
    public function sentSince(string $since): array;

    // W2 (3.31.179): approval prompts and the decisions made by swipe-reply. Every one is empty or false while the table is missing.
    public function tokensReady(): bool;
    /** The W1 tables again (with approve, approve_at, token_id) and the tokens table; when W2 is first switched on. */
    public function ensureTokens(): bool;
    /** @param array<string,mixed> $row @return int its id, or 0 when that (step, user) already has one */
    public function issueToken(array $row): int;
    /** @param array<string,mixed> $fields */
    public function updateToken(int $id, array $fields): void;
    /** The token of the prompt a swipe-reply answers: our sent approval message with one of these gateway ids, to this user. */
    public function tokenByReply(int $userId, array $providerIds): ?object;
    public function tokenById(int $id): ?object;
    /** open → claimed; true for exactly one caller. */
    public function claimToken(int $id, string $now): bool;
    public function voidTokens(int $userId, string $why): void;
    public function voidAllTokens(string $why): void;
    /** @return list<object> */
    public function openTokensFor(array $userIds): array;
    /** "step:user" => true for every token these users had in 90 days (a level is prompted once). @return array<string,bool> */
    public function stepPairs(array $userIds): array;
    public function promptsSince(int $userId, string $since): int;
    public function decisionsSince(int $userId, string $since): int;
    /** Open past their time → expired; a claim older than $crashedBefore → void; rows before $before deleted. */
    public function tidyTokens(string $now, string $crashedBefore, string $before): void;
    /** outbox id => {state, outcome}, for the log. @return array<int,object> */
    public function tokenOutcomes(array $outboxIds): array;
    /** Linked people who turned on approving from WhatsApp. @return list<int> */
    public function approvers(): array;

    /** The kind of our sent message with one of these gateway ids ('' when none): the swipe-reply check (W2). */
    public function kindByProvider(array $ids): string;

    /**
     * The messages still queued for these notifications (an announcement paused, shown again or withdrawn).
     * @param list<int> $nids
     * @param string $status queued | expired
     */
    public function requeueFor(array $nids, string $status, string $reason, string $nextTry, string $expires): void;

    /** Queued messages past their time become expired, with $whyEmpty when they had no reason (or always, with $override). @return int how many */
    public function expire(string $now, string $whyEmpty = 'ttl', bool $override = false): int;

    /** While WhatsApp is off: a send that never finished is marked unknown (and purged after the retention), its text cleared. */
    public function abandon(string $staleBefore): void;

    /** Deletes sent, failed and expired messages and handled received ones older than $before; clears sent texts older than $textBefore. */
    public function purge(string $before, string $textBefore): void;

    /** Claims a received message: true the first time its key is seen. @param array<string,mixed> $row */
    public function claimInbound(string $key, array $row): bool;

    /** @param array<string,mixed> $fields */
    public function updateInbound(string $key, array $fields): void;

    /** Received messages of a kind from a number since $since. */
    public function inboundCount(string $fromHash, string $kind, string $since): int;

    /** @return array<string,int> status => messages since $since */
    public function outboxCounts(string $since): array;

    // ------------------------------------------------------------------ Hidden numbers (3.31.181, docs/tasks/whatsapp-lid.md)

    /** Whether the contacts table has the hidden-number columns (made only when that switch is first turned on). */
    public function lidReady(): bool;

    /** Adds lid_hash, linked_via and the code_hash key to the contacts table. */
    public function ensureLid(): bool;

    /** The contact a hidden WhatsApp id is linked to. */
    public function contactByLid(string $lidHash): ?object;

    /** Contacts waiting for START (never one already confirmed) with this code, not expired before $notBefore (UTC); at most 2 (two means the code is ambiguous). @return list<object> */
    public function contactsByCode(string $codeHash, string $notBefore): array;

    /** Whether another person holds this code, still valid at $now (UTC). */
    public function codeTaken(string $codeHash, string $now, int $exceptUser): bool;

    /** Takes a hidden id away from anyone else who is not confirmed. */
    public function releaseLid(string $lidHash, int $exceptUser): void;

    /** Received messages of a kind since a time, from anyone. */
    public function inboundKindCount(string $kind, string $since): int;

    /** Confirmed people linked by the code alone. */
    public function lidLinkedCount(): int;

    /** User ids of the confirmed people linked by the code alone. @return list<int> */
    public function lidLinkedUsers(): array;
}
