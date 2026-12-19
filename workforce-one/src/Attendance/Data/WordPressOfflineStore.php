<?php
namespace WorkforceOne\Attendance\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for offline mode's two tables (3.31.183). */
final class WordPressOfflineStore implements OfflineStore
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $devices;
    /** @var string */
    private $presses;
    /** @var bool|null */
    private $exists = null;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->devices = $db->prefix . 'ews_offline_devices';
        $this->presses = $db->prefix . 'ews_offline_presses';
    }

    public function exists(): bool
    {
        if ($this->exists === null) {
            $this->exists = (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->presses)) === $this->presses
                && (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->devices)) === $this->devices;
        }
        return $this->exists;
    }

    public function ensureSchema(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->devices} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
user_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
device_uuid CHAR(36) NOT NULL,
public_key TEXT NOT NULL,
alg VARCHAR(10) NOT NULL DEFAULT 'ES256',
label VARCHAR(190) NOT NULL DEFAULT '',
created_at DATETIME NOT NULL,
last_contact_at DATETIME NULL,
last_contact_doc CHAR(36) NULL,
last_contact_perf BIGINT NULL,
contacts TEXT NULL,
revoked_at DATETIME NULL,
revoked_reason VARCHAR(30) NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_device (user_id,device_uuid),
KEY employee_id (employee_id)
) {$c};");
        dbDelta("CREATE TABLE {$this->presses} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
user_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
device_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
press_uuid CHAR(36) NOT NULL,
event_type VARCHAR(20) NOT NULL DEFAULT '',
press_at DATETIME NULL,
press_unix BIGINT NULL,
work_date DATE NULL,
received_at DATETIME NOT NULL,
delay_s INT NULL,
time_sure TINYINT(1) NOT NULL DEFAULT 0,
anchor_server_ms BIGINT NULL,
anchor_doc CHAR(36) NULL,
press_doc CHAR(36) NULL,
mono_ms BIGINT NULL,
wall_ms BIGINT NULL,
phone_press_ms BIGINT NULL,
phone_upload_ms BIGINT NULL,
latitude DECIMAL(10,7) NULL,
longitude DECIMAL(10,7) NULL,
accuracy FLOAT NULL,
location_ts BIGINT NULL,
distance_meters FLOAT NULL,
location_status VARCHAR(20) NULL,
integrity_status VARCHAR(30) NULL,
integrity_reason VARCHAR(190) NULL,
face VARCHAR(20) NULL,
photo_key VARCHAR(64) NULL,
checks TEXT NULL,
decision VARCHAR(20) NOT NULL DEFAULT 'processing',
reason VARCHAR(40) NOT NULL DEFAULT '',
time_log_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
correction_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
depends_on BIGINT UNSIGNED NOT NULL DEFAULT 0,
ip_address VARCHAR(64) NULL,
device VARCHAR(190) NULL,
created_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_press (user_id,press_uuid),
KEY employee_month (employee_id,decision,work_date),
KEY decision_created (decision,created_at),
KEY correction_id (correction_id),
KEY time_log_id (time_log_id),
KEY received_at (received_at),
KEY depends_on (depends_on)
) {$c};");
        $this->exists = null;
        return $this->exists();
    }

    public function activeDevice(int $userId): ?object
    {
        if (!$userId || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->devices} WHERE user_id=%d AND revoked_at IS NULL ORDER BY id DESC LIMIT 1", $userId));
        return $r ?: null;
    }

    public function device(int $id): ?object
    {
        if (!$id || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->devices} WHERE id=%d", $id));
        return $r ?: null;
    }

    public function registerDevice(int $userId, int $employeeId, string $uuid, string $publicKey, string $label, string $now): int
    {
        if (!$userId || !$this->exists()) return 0;
        $id = (int) $this->db->get_var($this->db->prepare("SELECT id FROM {$this->devices} WHERE user_id=%d AND device_uuid=%s", $userId, $uuid));
        $row = ['employee_id' => $employeeId, 'public_key' => $publicKey, 'label' => substr($label, 0, 190), 'revoked_at' => null, 'revoked_reason' => null];
        if ($id) {
            if ($this->db->update($this->devices, $row, ['id' => $id]) === false) return 0;
        } else {
            if (!$this->db->insert($this->devices, $row + ['user_id' => $userId, 'device_uuid' => $uuid, 'alg' => 'ES256', 'created_at' => $now])) return 0;
            $id = (int) $this->db->insert_id;
        }
        $this->revokeDevices($userId, 'replaced', $now, $id);
        return $id;
    }

    public function revokeDevices(int $userId, string $reason, string $now, int $exceptId = 0): int
    {
        if (!$userId || !$this->exists()) return 0;
        // A new password also ends what phones replaced or logged out earlier still had: their kept presses are no longer taken.
        if ($reason === 'password') $this->db->query($this->db->prepare("UPDATE {$this->devices} SET revoked_reason='password' WHERE user_id=%d AND revoked_reason IN ('replaced','logout')", $userId));
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->devices} SET revoked_at=%s, revoked_reason=%s WHERE user_id=%d AND id<>%d AND revoked_at IS NULL", $now, substr($reason, 0, 30), $userId, $exceptId));
    }

    public function touchDevice(int $id, string $now, string $doc, int $perf, int $serverMs = 0, int $keepMs = 0): void
    {
        if (!$id || !$this->exists()) return;
        $row = ['last_contact_at' => $now, 'last_contact_doc' => substr($doc, 0, 36), 'last_contact_perf' => $perf];
        if ($serverMs > 0) {
            // Every contact within the longest delay is kept (review 3.31.183 #4): "online after the press" looks at all of them.
            $was = json_decode((string) $this->db->get_var($this->db->prepare("SELECT contacts FROM {$this->devices} WHERE id=%d", $id)), true);
            $list = array_values(array_filter(array_map('intval', is_array($was) ? $was : []), function ($m) use ($serverMs, $keepMs) { return $m > $serverMs - max(3600000, $keepMs); }));
            $list[] = $serverMs;
            $row['contacts'] = wp_json_encode(array_slice($list, -400));
        }
        $this->db->update($this->devices, $row, ['id' => $id]);
    }

    public function revokeDevice(int $id, string $reason, string $now): int
    {
        if (!$id || !$this->exists()) return 0;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->devices} SET revoked_at=%s, revoked_reason=%s WHERE id=%d AND revoked_at IS NULL", $now, substr($reason, 0, 30), $id));
    }

    public function counts(): array
    {
        if (!$this->exists()) return ['waiting' => 0, 'phones' => 0];
        return ['waiting' => (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->presses} WHERE decision='waiting'"),
            'phones' => (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->devices} WHERE revoked_at IS NULL")];
    }

    public function claimWaiting(int $id): bool
    {
        if (!$id || !$this->exists()) return false;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->presses} SET decision='processing' WHERE id=%d AND decision='waiting'", $id)) === 1;
    }

    public function reclaim(int $id, string $createdBefore, string $now): bool
    {
        if (!$id || !$this->exists()) return false;
        return (int) $this->db->query($this->db->prepare("UPDATE {$this->presses} SET created_at=%s WHERE id=%d AND decision='processing' AND created_at<%s", $now, $id, $createdBefore)) === 1;
    }

    public function claim(array $row): int
    {
        if (!$this->exists()) return 0;
        $row = array_filter($row + ['decision' => 'processing', 'created_at' => $row['received_at'] ?? gmdate('Y-m-d H:i:s')], function ($v) { return $v !== null; });
        $cols = implode(',', array_keys($row));
        $ph = implode(',', array_map(function ($v) { return is_int($v) ? '%d' : (is_float($v) ? '%f' : '%s'); }, array_values($row)));
        $suppress = $this->db->suppress_errors(true);
        $n = $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->presses} ($cols) VALUES ($ph)", array_values($row)));
        $this->db->suppress_errors($suppress);
        return (int) $n === 1 ? (int) $this->db->insert_id : 0;
    }

    public function pressByUuid(int $userId, string $uuid): ?object
    {
        if (!$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->presses} WHERE user_id=%d AND press_uuid=%s", $userId, $uuid));
        return $r ?: null;
    }

    public function press(int $id): ?object
    {
        if (!$id || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->presses} WHERE id=%d", $id));
        return $r ?: null;
    }

    public function finish(int $id, array $fields): void
    {
        if ($id && $this->exists()) $this->db->update($this->presses, $fields, ['id' => $id]);
    }

    public function autoCount(int $employeeId, string $from, string $to): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->presses} WHERE employee_id=%d AND decision='auto' AND work_date BETWEEN %s AND %s", $employeeId, $from, $to));
    }

    public function waitingFor(int $employeeId, string $workDate): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->presses} WHERE employee_id=%d AND work_date=%s AND decision='waiting' ORDER BY press_unix", $employeeId, $workDate)));
    }

    public function dependents(int $pressId): array
    {
        if (!$pressId || !$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->presses} WHERE depends_on=%d AND decision='waiting'", $pressId)));
    }

    public function expiredWaiting(string $receivedBefore, int $limit): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->presses} WHERE decision='waiting' AND received_at<%s ORDER BY id LIMIT %d", $receivedBefore, max(1, $limit))));
    }

    public function managerPresses(int $employeeId, string $workDate): array
    {
        if (!$this->exists()) return [];
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->presses} WHERE employee_id=%d AND work_date=%s AND decision IN ('manager','waiting') ORDER BY press_unix", $employeeId, $workDate)));
    }

    public function pressesForCorrections(array $correctionIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $correctionIds)));
        if (!$ids || !$this->exists()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->presses} WHERE correction_id IN ($ph) ORDER BY press_unix", $ids)) as $r) $out[(int) $r->correction_id][] = $r;
        return $out;
    }

    public function pressForTimeLog(int $timeLogId): ?object
    {
        if (!$timeLogId || !$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->presses} WHERE time_log_id=%d LIMIT 1", $timeLogId));
        return $r ?: null;
    }

    public function deleteBefore(string $receivedBefore, int $limit): array
    {
        if (!$this->exists()) return [];
        $rows = (array) $this->db->get_results($this->db->prepare("SELECT id,photo_key FROM {$this->presses} WHERE received_at<%s AND decision NOT IN ('processing','waiting') ORDER BY id LIMIT %d", $receivedBefore, max(1, $limit)));
        if (!$rows) return [];
        $ids = array_map(function ($r) { return (int) $r->id; }, $rows);
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $this->db->query($this->db->prepare("DELETE FROM {$this->presses} WHERE id IN ($ph)", $ids));
        return array_values(array_filter(array_map(function ($r) { return (string) $r->photo_key; }, $rows)));
    }
}
