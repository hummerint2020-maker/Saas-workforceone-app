<?php
namespace WorkforceOne\WhatsApp\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for WhatsApp's three tables (3.31.178). */
final class WordPressWhatsAppStore implements WhatsAppStore
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $contacts;
    /** @var string */
    private $outbox;
    /** @var string */
    private $inbound;
    /** @var string */
    private $daily;
    /** @var string */
    private $tokens;
    /** @var bool|null */
    private $exists = null;
    /** @var bool|null */
    private $tokensReady = null;
    /** @var bool|null */
    private $lidReady = null;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->contacts = $db->prefix . 'ews_wa_contacts';
        $this->outbox = $db->prefix . 'ews_wa_outbox';
        $this->inbound = $db->prefix . 'ews_wa_inbound';
        $this->daily = $db->prefix . 'ews_wa_daily';
        $this->tokens = $db->prefix . 'ews_wa_tokens';
    }

    public function exists(): bool
    {
        if ($this->exists === null) {
            $this->exists = true;
            foreach ([$this->contacts, $this->outbox, $this->inbound] as $t) {
                if ((string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $t)) !== $t) { $this->exists = false; break; }
            }
        }
        return $this->exists;
    }

    public function ensureSchema(bool $force = false): bool
    {
        if (!$force && $this->exists()) return true;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->contacts} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
user_id BIGINT UNSIGNED NOT NULL,
number_sealed TEXT NULL,
number_hash CHAR(64) NULL,
state VARCHAR(12) NOT NULL DEFAULT 'pending',
code_hash CHAR(64) NULL,
code_expires DATETIME NULL,
codes_made TINYINT UNSIGNED NOT NULL DEFAULT 0,
codes_since DATETIME NULL,
prefs TEXT NULL,
confirmed_at DATETIME NULL,
last_in_at DATETIME NULL,
undeliverable TINYINT UNSIGNED NOT NULL DEFAULT 0,
approve TINYINT UNSIGNED NOT NULL DEFAULT 0,
approve_at DATETIME NULL,
created_at DATETIME NOT NULL,
updated_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_id (user_id),
UNIQUE KEY number_hash (number_hash),
KEY state (state)
) {$c};");
        dbDelta("CREATE TABLE {$this->outbox} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
user_id BIGINT UNSIGNED NOT NULL,
kind VARCHAR(10) NOT NULL,
category VARCHAR(30) NOT NULL DEFAULT '',
body TEXT NULL,
body_hash CHAR(64) NOT NULL DEFAULT '',
status VARCHAR(10) NOT NULL DEFAULT 'queued',
tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
next_try_at DATETIME NOT NULL,
expires_at DATETIME NOT NULL,
claimed_at DATETIME NULL,
sent_at DATETIME NULL,
provider_id VARCHAR(64) NULL,
gw_status VARCHAR(14) NULL,
error VARCHAR(160) NULL,
reason VARCHAR(16) NOT NULL DEFAULT '',
nid BIGINT UNSIGNED NOT NULL DEFAULT 0,
token_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
created_at DATETIME NOT NULL,
PRIMARY KEY  (id),
KEY status_next (status,next_try_at),
KEY user_created (user_id,created_at),
KEY sent_at (sent_at),
KEY created_sum (created_at,kind,status,reason,gw_status),
KEY status_created (status,created_at),
KEY nid (nid)
) {$c};");
        dbDelta("CREATE TABLE {$this->inbound} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
dedup_key CHAR(64) NOT NULL,
from_hash CHAR(64) NOT NULL DEFAULT '',
kind VARCHAR(10) NOT NULL,
user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
sent_at DATETIME NULL,
created_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY dedup_key (dedup_key),
KEY from_kind (from_hash,kind,created_at),
KEY created_at (created_at)
) {$c};");
        // The log's counters (docs/tasks/whatsapp-log.md): one row per local day, reason and kind.
        dbDelta("CREATE TABLE {$this->daily} (
day DATE NOT NULL,
reason VARCHAR(16) NOT NULL,
category VARCHAR(30) NOT NULL DEFAULT '',
n INT UNSIGNED NOT NULL DEFAULT 0,
PRIMARY KEY  (day,reason,category)
) {$c};");
        // Keys of the first 3.31.178 test builds that the log's keys replace; dbDelta never drops a key (review 13).
        if ($force) {
            $suppress = $this->db->suppress_errors(true);
            foreach ((array) $this->db->get_col("SHOW INDEX FROM {$this->outbox} WHERE Key_name IN ('user_sent','created_at')", 2) as $k) {
                if (in_array($k, ['user_sent', 'created_at'], true)) $this->db->query("ALTER TABLE {$this->outbox} DROP INDEX `$k`");
            }
            $this->db->suppress_errors($suppress);
        }
        $this->exists = null;
        return $this->exists();
    }

    // ------------------------------------------------------------------ W2: approving leave by reply (3.31.179)

    public function tokensReady(): bool
    {
        if ($this->tokensReady === null) $this->tokensReady = $this->exists() && (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->tokens)) === $this->tokens;
        return $this->tokensReady;
    }

    public function ensureTokens(): bool
    {
        // The W1 tables again (they gain approve, approve_at and token_id), then the prompts' table. Only when W2 is first switched on.
        if (!$this->ensureSchema(true)) return false;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->tokens} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
user_id BIGINT UNSIGNED NOT NULL,
number_hash CHAR(64) NOT NULL DEFAULT '',
entity_type VARCHAR(30) NOT NULL,
entity_id BIGINT UNSIGNED NOT NULL,
approval_request_id BIGINT UNSIGNED NOT NULL,
step_id BIGINT UNSIGNED NOT NULL,
state VARCHAR(10) NOT NULL DEFAULT 'open',
outcome VARCHAR(16) NOT NULL DEFAULT '',
outbox_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
expires_at DATETIME NOT NULL,
created_at DATETIME NOT NULL,
claimed_at DATETIME NULL,
used_at DATETIME NULL,
PRIMARY KEY  (id),
UNIQUE KEY step_user (step_id,user_id),
KEY state_exp (state,expires_at),
KEY user_created (user_id,created_at),
KEY outbox_id (outbox_id)
) {$c};");
        $this->tokensReady = null;
        return $this->tokensReady();
    }

    public function issueToken(array $row): int
    {
        if (!$this->tokensReady()) return 0;
        $row += ['state' => 'open', 'created_at' => gmdate('Y-m-d H:i:s')];
        $cols = implode(',', array_keys($row));
        $ph = implode(',', array_map(function ($v) { return is_int($v) ? '%d' : '%s'; }, array_values($row)));
        $suppress = $this->db->suppress_errors(true);
        $n = $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->tokens} ($cols) VALUES ($ph)", array_values($row)));
        $this->db->suppress_errors($suppress);
        return (int) $n === 1 ? (int) $this->db->insert_id : 0;
    }

    public function updateToken(int $id, array $fields): void
    {
        if ($this->tokensReady()) $this->db->update($this->tokens, $fields, ['id' => $id]);
    }

    public function tokenByReply(int $userId, array $providerIds): ?object
    {
        $ids = array_values(array_filter(array_map('strval', $providerIds), 'strlen'));
        if (!$userId || !$ids || !$this->tokensReady()) return null;
        $ph = implode(',', array_fill(0, count($ids), '%s'));
        $r = $this->db->get_row($this->db->prepare("SELECT t.* FROM {$this->outbox} o JOIN {$this->tokens} t ON t.id=o.token_id
            WHERE o.provider_id IN ($ph) AND o.user_id=%d AND o.kind='approval' ORDER BY o.id DESC LIMIT 1", array_merge($ids, [$userId])));
        return $r ?: null;
    }

    public function tokenById(int $id): ?object
    {
        if (!$this->tokensReady()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->tokens} WHERE id=%d", $id));
        return $r ?: null;
    }

    public function claimToken(int $id, string $now): bool
    {
        if (!$this->tokensReady()) return false;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->tokens} SET state='claimed', claimed_at=%s WHERE id=%d AND state='open'", $now, $id)) === 1;
    }

    public function voidTokens(int $userId, string $why): void
    {
        if ($this->tokensReady()) $this->db->query($this->db->prepare("UPDATE {$this->tokens} SET state='void', outcome=%s WHERE user_id=%d AND state='open'", substr($why, 0, 16), $userId));
    }

    public function voidAllTokens(string $why): void
    {
        if ($this->tokensReady()) $this->db->query($this->db->prepare("UPDATE {$this->tokens} SET state='void', outcome=%s WHERE state='open'", substr($why, 0, 16)));
    }

    public function openTokensFor(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids || !$this->tokensReady()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->tokens} WHERE state='open' AND user_id IN ($ph) LIMIT 500", $ids)));
    }

    public function stepPairs(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids || !$this->tokensReady()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT step_id,user_id FROM {$this->tokens} WHERE user_id IN ($ph) AND created_at>=%s", array_merge($ids, [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]))) as $r) $out[(int) $r->step_id . ':' . (int) $r->user_id] = true;
        return $out;
    }

    public function promptsSince(int $userId, string $since): int
    {
        if (!$this->tokensReady()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->tokens} WHERE user_id=%d AND created_at>=%s AND outbox_id>0", $userId, $since));
    }

    public function decisionsSince(int $userId, string $since): int
    {
        if (!$this->tokensReady()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->tokens} WHERE user_id=%d AND state='used' AND used_at>=%s", $userId, $since));
    }

    public function tidyTokens(string $now, string $crashedBefore, string $before): void
    {
        if (!$this->tokensReady()) return;
        $this->db->query($this->db->prepare("UPDATE {$this->tokens} SET state='expired', outcome='expired' WHERE state='open' AND expires_at<=%s", $now));
        $this->db->query($this->db->prepare("UPDATE {$this->tokens} SET state='void', outcome='crashed' WHERE state='claimed' AND claimed_at<%s", $crashedBefore));
        $this->db->query($this->db->prepare("DELETE FROM {$this->tokens} WHERE created_at<%s", $before));
    }

    public function tokenOutcomes(array $outboxIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $outboxIds))));
        if (!$ids || !$this->tokensReady()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT outbox_id,state,outcome FROM {$this->tokens} WHERE outbox_id IN ($ph)", $ids)) as $r) $out[(int) $r->outbox_id] = $r;
        return $out;
    }

    public function approvers(): array
    {
        if (!$this->exists()) return [];
        $suppress = $this->db->suppress_errors(true);
        $ids = (array) $this->db->get_col("SELECT user_id FROM {$this->contacts} WHERE approve=1 AND state='confirmed' LIMIT 500");
        $this->db->suppress_errors($suppress);
        return array_map('intval', $ids);
    }

    public function contactsOf(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids || !$this->exists()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->contacts} WHERE user_id IN ($ph)", $ids)) as $r) $out[(int) $r->user_id] = $r;
        return $out;
    }

    public function tally(string $day, array $counts): void
    {
        if (!$counts || !$this->exists()) return;
        $suppress = $this->db->suppress_errors(true);
        if (defined('DB_ENGINE') && DB_ENGINE === 'sqlite') {
            foreach ($counts as $key => $n) {
                [$reason, $category] = array_pad(explode('|', (string) $key, 2), 2, '');
                $where = ['day' => $day, 'reason' => substr($reason, 0, 16), 'category' => substr($category, 0, 30)];
                if (!$this->db->query($this->db->prepare("UPDATE {$this->daily} SET n=n+%d WHERE day=%s AND reason=%s AND category=%s", (int) $n, $where['day'], $where['reason'], $where['category'])))
                    if (!$this->db->insert($this->daily, $where + ['n' => (int) $n]))
                        $this->db->query($this->db->prepare("UPDATE {$this->daily} SET n=n+%d WHERE day=%s AND reason=%s AND category=%s", (int) $n, $where['day'], $where['reason'], $where['category']));
            }
        } else {
            $values = [];$args = [];
            foreach ($counts as $key => $n) {
                [$reason, $category] = array_pad(explode('|', (string) $key, 2), 2, '');
                $values[] = '(%s,%s,%s,%d)';
                array_push($args, $day, substr($reason, 0, 16), substr($category, 0, 30), (int) $n);
            }
            $this->db->query($this->db->prepare("INSERT INTO {$this->daily} (day,reason,category,n) VALUES " . implode(',', $values) . " ON DUPLICATE KEY UPDATE n=n+VALUES(n)", $args));
        }
        $this->db->suppress_errors($suppress);
    }

    public function summary(string $since, string $todayStart): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare(
            "SELECT created_at>=%s AS today, status, reason, gw_status, COUNT(*) n FROM {$this->outbox} WHERE created_at>=%s GROUP BY today,status,reason,gw_status", $todayStart, $since)));
    }

    public function dailySums(string $sinceDay, string $today, string $toDay = ''): array
    {
        if (!$this->exists()) return [];
        $suppress = $this->db->suppress_errors(true);
        $rows = (array) $this->db->get_results($this->db->prepare("SELECT day>=%s AS today, reason, category, SUM(n) n FROM {$this->daily} WHERE day>=%s AND day<=%s GROUP BY today,reason,category", $today, $sinceDay, $toDay !== '' ? $toDay : '9999-12-31'));
        $this->db->suppress_errors($suppress);
        return array_values($rows);
    }

    public function page(array $f, int $limit): array
    {
        if (!$this->exists()) return [];
        $where = ['created_at>=%s', 'created_at<%s'];
        $args = [$f['from_utc'], $f['to_utc']];
        if (!empty($f['status'])) { $where[] = 'status IN (' . implode(',', array_fill(0, count($f['status']), '%s')) . ')'; array_push($args, ...$f['status']); }
        if (!empty($f['gw'])) { $where[] = 'gw_status IN (' . implode(',', array_fill(0, count($f['gw']), '%s')) . ')'; array_push($args, ...$f['gw']); }
        if (!empty($f['user'])) { $where[] = 'user_id=%d'; $args[] = (int) $f['user']; }
        if (!empty($f['kind'])) { $where[] = 'category=%s'; $args[] = (string) $f['kind']; }
        $order = 'DESC';
        if (!empty($f['before'])) { $where[] = 'id<%d'; $args[] = (int) $f['before']; }
        elseif (!empty($f['after'])) { $where[] = 'id>%d'; $args[] = (int) $f['after']; $order = 'ASC'; }
        $args[] = max(1, min(501, $limit));
        $rows = (array) $this->db->get_results($this->db->prepare(
            "SELECT id,user_id,kind,category,status,reason,gw_status,error,tries,next_try_at,sent_at,created_at,nid FROM {$this->outbox} WHERE " . implode(' AND ', $where) . " ORDER BY id $order LIMIT %d", $args));
        return $order === 'ASC' ? array_reverse($rows) : array_values($rows);
    }

    public function countFailedSince(string $since): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->outbox} WHERE status='failed' AND created_at>=%s", $since));
    }

    public function byNids(array $nids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $nids))));
        if (!$ids || !$this->exists()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT id,user_id,kind,category,status,reason,gw_status,error,next_try_at,created_at,nid FROM {$this->outbox} WHERE nid IN ($ph) ORDER BY id ASC", $ids)) as $r) $out[(int) $r->nid] = $r;
        return $out;
    }

    public function contactByUser(int $userId): ?object
    {
        if (!$userId || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->contacts} WHERE user_id=%d", $userId));
        return $r ?: null;
    }

    public function contactByHash(string $hash): ?object
    {
        if ($hash === '' || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->contacts} WHERE number_hash=%s", $hash));
        return $r ?: null;
    }

    public function confirmed(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$ids || !$this->exists()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->contacts} WHERE state='confirmed' AND user_id IN ($ph)", $ids)) as $r) $out[(int) $r->user_id] = $r;
        return $out;
    }

    public function saveContact(int $userId, array $fields): bool
    {
        if (!$userId || !$this->exists()) return false;
        $fields['updated_at'] = gmdate('Y-m-d H:i:s');
        if ($this->contactByUser($userId)) return $this->db->update($this->contacts, $fields, ['user_id' => $userId]) !== false;
        return (bool) $this->db->insert($this->contacts, $fields + ['user_id' => $userId, 'created_at' => $fields['updated_at']]);
    }

    public function releaseHash(string $hash, int $exceptUser): void
    {
        if ($hash === '' || !$this->exists()) return;
        $this->db->query($this->db->prepare("UPDATE {$this->contacts} SET number_hash=NULL, number_sealed=NULL, state='off', code_hash=NULL WHERE number_hash=%s AND user_id<>%d AND state<>'confirmed'", $hash, $exceptUser));
    }

    public function contacts(int $limit): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->contacts} WHERE state<>'off' ORDER BY updated_at DESC LIMIT %d", max(1, $limit))));
    }

    public function contactCounts(): array
    {
        if (!$this->exists()) return [];
        $out = [];
        foreach ((array) $this->db->get_results("SELECT state, COUNT(*) n FROM {$this->contacts} GROUP BY state") as $r) $out[(string) $r->state] = (int) $r->n;
        return $out;
    }

    public function queue(array $row): int
    {
        if (!$this->exists()) return 0;
        $now = gmdate('Y-m-d H:i:s');
        $ok = $this->db->insert($this->outbox, $row + ['status' => 'queued', 'tries' => 0, 'next_try_at' => $now, 'created_at' => $now]);
        return $ok ? (int) $this->db->insert_id : 0;
    }

    public function due(string $now, int $limit): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->outbox} WHERE status='queued' AND next_try_at<=%s AND expires_at>%s ORDER BY id ASC LIMIT %d", $now, $now, max(1, $limit))));
    }

    public function queuedFor(int $userId): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->outbox} WHERE status='queued' AND user_id=%d ORDER BY id ASC LIMIT 50", $userId)));
    }

    public function claim(int $id, string $now): bool
    {
        if (!$this->exists()) return false;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->outbox} SET status='sending', claimed_at=%s, tries=tries+1 WHERE id=%d AND status='queued'", $now, $id)) === 1;
    }

    public function update(int $id, array $fields): bool
    {
        return $this->exists() && $this->db->update($this->outbox, $fields, ['id' => $id]) !== false;
    }

    public function updateMany(array $ids, array $fields): void
    {
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) if ($id) $this->update($id, $fields);
    }

    public function sentCounts(int $userId, string $day, string $hour, string $minute): array
    {
        $z = ['person_day' => 0, 'person_hour' => 0, 'site_day' => 0, 'site_minute' => 0];
        if (!$this->exists()) return $z;
        // The Sign In / Out reminders are outside the daily limits both ways: never held by them, never counted in them (owner, 2026-12-06).
        $timely = "(kind='approval' OR (kind='notify' AND category IN ('" . implode("','", array_map('esc_sql', array_keys(\WorkforceOne\WhatsApp\WhatsAppSettings::TIMELY))) . "')))";
        $r = $this->db->get_row($this->db->prepare(
            "SELECT SUM(user_id=%d AND sent_at>=%s AND NOT $timely) pd, SUM(user_id=%d AND sent_at>=%s) ph, SUM(sent_at>=%s AND NOT $timely) sd, SUM(sent_at>=%s) sm FROM {$this->outbox} WHERE sent_at>=%s AND status IN ('sent','unknown')",
            $userId, $day, $userId, $hour, $day, $minute, min($day, $hour, $minute)));
        if (!$r) return $z;
        return ['person_day' => (int) $r->pd, 'person_hour' => (int) $r->ph, 'site_day' => (int) $r->sd, 'site_minute' => (int) $r->sm];
    }

    public function unsure(string $staleBefore): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->outbox} WHERE status='unknown' OR (status='sending' AND claimed_at<%s) ORDER BY id ASC LIMIT 50", $staleBefore)));
    }

    public function sentSince(string $since): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT id,user_id,provider_id,gw_status FROM {$this->outbox} WHERE status='sent' AND sent_at>=%s AND provider_id IS NOT NULL ORDER BY id DESC LIMIT 500", $since)));
    }

    public function requeueFor(array $nids, string $status, string $reason, string $nextTry, string $expires): void
    {
        if (!$this->exists()) return;
        foreach (array_chunk(array_values(array_filter(array_map('intval', $nids))), 500) as $c) $this->db->query($this->db->prepare(
            "UPDATE {$this->outbox} SET status=%s,reason=%s,next_try_at=%s,expires_at=%s,body=IF(%s='expired',NULL,body) WHERE status='queued' AND nid IN (" . implode(',', $c) . ')', $status, $reason, $nextTry, $expires, $status));
    }

    public function expire(string $now, string $whyEmpty = 'ttl', bool $override = false): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->outbox} SET status='expired', body=NULL, reason=CASE WHEN reason='' OR %d=1 THEN %s ELSE reason END WHERE status='queued' AND expires_at<=%s", $override ? 1 : 0, $whyEmpty, $now));
    }

    public function abandon(string $staleBefore): void
    {
        if ($this->exists()) $this->db->query($this->db->prepare("UPDATE {$this->outbox} SET status='unknown', body=NULL WHERE status='sending' AND claimed_at<%s", $staleBefore));
    }

    public function purge(string $before, string $textBefore): void
    {
        if (!$this->exists()) return;
        // Every finished row, and a send never resolved (review 5), goes after the retention; texts after a day.
        $this->db->query($this->db->prepare("DELETE FROM {$this->outbox} WHERE status IN ('sent','failed','expired','merged','unknown') AND created_at<%s", $before));
        $this->db->query($this->db->prepare("UPDATE {$this->outbox} SET body=NULL WHERE status IN ('sent','failed','expired','merged') AND body IS NOT NULL AND created_at<%s", $textBefore));
        $this->db->query($this->db->prepare("DELETE FROM {$this->inbound} WHERE created_at<%s", $before));
        $suppress = $this->db->suppress_errors(true);
        $this->db->query($this->db->prepare("DELETE FROM {$this->daily} WHERE day<%s", substr($before, 0, 10)));
        $this->db->suppress_errors($suppress);
    }

    public function claimInbound(string $key, array $row): bool
    {
        if (!$this->exists()) return false;
        $row = array_filter(['dedup_key' => $key] + $row + ['created_at' => gmdate('Y-m-d H:i:s')], function ($v) { return $v !== null; });
        $cols = implode(',', array_keys($row));
        $ph = implode(',', array_map(function ($v) { return is_int($v) ? '%d' : '%s'; }, array_values($row)));
        $suppress = $this->db->suppress_errors(true);
        $n = $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->inbound} ($cols) VALUES ($ph)", array_values($row)));
        $this->db->suppress_errors($suppress);
        return (int) $n === 1;
    }

    public function updateInbound(string $key, array $fields): void
    {
        if ($this->exists()) $this->db->update($this->inbound, $fields, ['dedup_key' => $key]);
    }

    public function inboundCount(string $fromHash, string $kind, string $since): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->inbound} WHERE from_hash=%s AND kind=%s AND created_at>=%s", $fromHash, $kind, $since));
    }

    public function kindByProvider(array $ids): string
    {
        $ids = array_values(array_filter(array_map('strval', $ids), 'strlen'));
        if (!$ids || !$this->exists()) return '';
        $ph = implode(',', array_fill(0, count($ids), '%s'));
        return (string) $this->db->get_var($this->db->prepare("SELECT kind FROM {$this->outbox} WHERE provider_id IN ($ph) ORDER BY id DESC LIMIT 1", $ids));
    }

    public function outboxCounts(string $since): array
    {
        if (!$this->exists()) return [];
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT status, COUNT(*) n FROM {$this->outbox} WHERE created_at>=%s OR status='queued' GROUP BY status", $since)) as $r) $out[(string) $r->status] = (int) $r->n;
        return $out;
    }

    // ------------------------------------------------------------------ Hidden numbers (3.31.181, docs/tasks/whatsapp-lid.md)

    public function lidReady(): bool
    {
        if ($this->lidReady === null) $this->lidReady = $this->exists() && (string) $this->db->get_var($this->db->prepare("SHOW COLUMNS FROM {$this->contacts} LIKE %s", 'lid_hash')) === 'lid_hash';
        return $this->lidReady;
    }

    public function ensureLid(): bool
    {
        // Only when the hidden-numbers switch is first turned on; never part of the contacts' CREATE TABLE, so W1 and W2 upgrades leave it out.
        if (!$this->ensureSchema(true)) return false;
        $this->lidReady = null;
        // One statement each, as the other column upgrades here do (review: the SQLite integration translates these, not combined clauses).
        $have = array_map('strval', (array) $this->db->get_col("SHOW COLUMNS FROM {$this->contacts}", 0));
        if (!in_array('lid_hash', $have, true)) $this->db->query("ALTER TABLE {$this->contacts} ADD COLUMN lid_hash CHAR(64) NULL");
        if (!in_array('linked_via', $have, true)) $this->db->query("ALTER TABLE {$this->contacts} ADD COLUMN linked_via VARCHAR(6) NULL");
        $this->lidReady = null;
        $keys = (array) $this->db->get_col("SHOW INDEX FROM {$this->contacts}", 2);
        if ($this->lidReady() && !in_array('lid_hash', $keys, true)) $this->db->query("CREATE UNIQUE INDEX lid_hash ON {$this->contacts} (lid_hash)");
        if ($this->lidReady() && !in_array('code_hash', $keys, true)) $this->db->query("CREATE INDEX code_hash ON {$this->contacts} (code_hash)");
        $keys = (array) $this->db->get_col("SHOW INDEX FROM {$this->contacts}", 2);
        return $this->lidReady() && in_array('lid_hash', $keys, true);
    }

    public function contactByLid(string $lidHash): ?object
    {
        if ($lidHash === '' || !$this->lidReady()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->contacts} WHERE lid_hash=%s", $lidHash));
        return $r ?: null;
    }

    public function contactsByCode(string $codeHash, string $notBefore): array
    {
        if ($codeHash === '' || !$this->lidReady()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->contacts} WHERE code_hash=%s AND code_expires>=%s AND state='pending' AND number_hash IS NOT NULL LIMIT 2", $codeHash, $notBefore)));
    }

    public function codeTaken(string $codeHash, string $now, int $exceptUser): bool
    {
        if ($codeHash === '' || !$this->lidReady()) return false;
        return (bool) $this->db->get_var($this->db->prepare("SELECT 1 FROM {$this->contacts} WHERE code_hash=%s AND code_expires>=%s AND user_id<>%d LIMIT 1", $codeHash, $now, $exceptUser));
    }

    public function releaseLid(string $lidHash, int $exceptUser): void
    {
        if ($lidHash === '' || !$this->lidReady()) return;
        $this->db->query($this->db->prepare("UPDATE {$this->contacts} SET lid_hash=NULL, linked_via=NULL WHERE lid_hash=%s AND user_id<>%d AND state<>'confirmed'", $lidHash, $exceptUser));
    }

    public function inboundKindCount(string $kind, string $since): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->inbound} WHERE created_at>=%s AND kind=%s", $since, $kind));
    }

    public function lidLinkedCount(): int
    {
        if (!$this->lidReady()) return 0;
        return (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->contacts} WHERE state='confirmed' AND linked_via='lid'");
    }

    public function lidLinkedUsers(): array
    {
        if (!$this->lidReady()) return [];
        return array_map('intval', (array) $this->db->get_col("SELECT user_id FROM {$this->contacts} WHERE state='confirmed' AND linked_via='lid'"));
    }
}
