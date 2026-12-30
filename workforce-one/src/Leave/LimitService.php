<?php
namespace WorkforceOne\Leave;

use WorkforceOne\Leave\Data\LeaveAwayQuery;
use WorkforceOne\Leave\Data\LeaveLimitStore;
use WorkforceOne\Platform\AuditLog;

if (!defined('ABSPATH')) exit;

/**
 * The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md). The caller has checked that the feature is on and who may ask.
 *
 * Two people and one last place: whoever saves a leave first locks the rules (lockRules(), the first statement of the transaction), so the second one waits,
 * then counts with the first one's leave in. checkInserted() also proves that the connection, and so the lock, was the same one all along.
 */
final class LimitService
{
    /** @var LeaveLimitStore */
    private $store;
    /** @var LeaveAwayQuery */
    private $away;
    /** @var LimitPorts */
    private $site;
    /** @var AuditLog */
    private $audit;
    /** @var list<array<string,mixed>>|null */
    private $agreed = null;
    /** @var bool */
    private $lost = false;

    public function __construct(LeaveLimitStore $store, LeaveAwayQuery $away, LimitPorts $site, AuditLog $audit)
    {
        $this->store = $store;
        $this->away = $away;
        $this->site = $site;
        $this->audit = $audit;
    }

    /** The person and the leave type the rules are asked about. @param object $emp @param object $type @return array{employee:int,department:int,type:int,unplanned:bool,name:string} */
    public static function me($emp, $type): array
    {
        return ['employee' => (int) $emp->id, 'department' => (int) ($emp->department_id ?? 0), 'type' => (int) $type->id, 'unplanned' => TypeRules::config($type)['kind'] === 'unplanned', 'name' => (string) ($emp->name ?? '')];
    }

    /** @param list<object> $rows @return list<array<string,mixed>> the rows that make sense */
    private static function rules(array $rows): array
    {
        return array_values(array_filter(array_map([LimitRules::class, 'fromRow'], $rows)));
    }

    /** The rules about this person on these days: those that can stop the leave, or (all) every one it counts in. @return list<array<string,mixed>> */
    private static function about(array $me, array $rules, array $days, bool $all): array
    {
        return array_values(array_filter($rules, static function ($r) use ($me, $days, $all) {
            if (!LimitRules::touches($r, $me['department']) || !(LimitRules::stops($r, $me['type'], $me['unplanned']) || ($all && LimitRules::counts($r, $me['type'])))) return false;
            foreach ($days as $d) if (LimitRules::covers($r, $d)) return true;
            return false;
        }));
    }

    /** @return list<string> the days that take a place, from today on */
    private function days(string $start, string $end): array
    {
        $from = max($start, $this->site->today());
        return $from > $end ? [] : LimitRules::days($from, $end, $this->site->workingWeekdays(), $this->site->holidays($from, $end));
    }

    /** Head counts, read only when a share of the people is among the rules. @return array<int,int>|null */
    private function heads(array $rules): ?array
    {
        foreach ($rules as $r) if ($r['kind'] === 'limit' && $r['unit'] === 'percent') return $this->away->heads();
        return [];
    }

    /** The days against the rules, with one read of the leaves. @return array{judged:array<string,array<string,mixed>>,away:array<string,mixed>}|null null: a read failed */
    private function look(array $me, array $days, array $rules, bool $names = false): ?array
    {
        $heads = $this->heads($rules);   // first: the read of the leaves must be the last one, as it says which connection answered (checkInserted())
        $away = $heads === null ? null : $this->away->between($days[0], $days[count($days) - 1], $names);
        if ($away === null || $heads === null) return null;
        return ['judged' => LimitRules::judge($me, $days, $rules, $away['leaves'], $heads), 'away' => $away];
    }

    /* ------------------------------------------------------------------ the employee */

    /**
     * The chosen days, for the person who is asking: a state each, never a name or a number. Null: nothing here can stop this leave (or the rules cannot be read:
     * the server decides on Send).
     * @return array{days:array<string,string>,free:int,stop:bool,full:array{day:string,company:bool}|null,closed:array{name:string,from:string,to:string,open:list<int>}|null,nearest:array{start:string,end:string}|null,count:int}|null
     */
    public function strip(array $me, string $start, string $end, string $earliest): ?array
    {
        $rows = $this->store->rows();
        $days = $rows ? $this->days($start, $end) : [];
        $all = $days ? self::rules($rows) : [];
        $rules = self::about($me, $all, $days, false);
        if (!$rules) return null;
        $look = $this->look($me, $days, $rules);
        if ($look === null) return null;
        $out = ['days' => [], 'free' => 0, 'stop' => false, 'full' => null, 'closed' => null, 'nearest' => null, 'count' => 0];
        foreach ($look['judged'] as $day => $j) {
            $out['days'][(string) $day] = $j['state'];
            if ($j['state'] === 'free') { $out['free']++; continue; }
            $out['stop'] = true;
            if ($j['state'] === 'closed' && !$out['closed']) $out['closed'] = ['open' => self::openTypes($me, $all, $days)] + self::closedOn($rules, $j['closed'], (string) $day);
            if ($j['state'] === 'full' && !$out['full']) $out['full'] = ['day' => (string) $day, 'company' => self::companyOnly($rules, $j['over'])];
        }
        $out['count'] = count($this->counted($start, $end));
        if ($out['full']) $out['nearest'] = $this->nearest($me, $start, $end, $out['count'], max($earliest, $this->site->today()), $all);
        return $out;
    }

    /** The planned types that every closed day among these leaves open. @return list<int> */
    private static function openTypes(array $me, array $rules, array $days): array
    {
        $open = null;
        foreach ($rules as $r) {
            if ($r['kind'] !== 'closed' || !LimitRules::touches($r, $me['department']) || !array_filter($days, static function ($d) use ($r) { return LimitRules::covers($r, $d); })) continue;
            $open = $open === null ? $r['types'] : array_values(array_intersect($open, $r['types']));
        }
        return $open ?? [];
    }

    /** @return array{name:string,from:string,to:string,open:list<int>} */
    private static function closedOn(array $rules, int $id, string $day): array
    {
        foreach ($rules as $r) if ($r['id'] === $id) {
            [$from, $to] = LimitRules::occurrence($r, $day);
            return ['name' => $r['name'], 'from' => $from, 'to' => $to, 'open' => $r['types']];
        }
        return ['name' => '', 'from' => $day, 'to' => $day, 'open' => []];
    }

    /** Whether only the whole company's limit is what stops the day. */
    private static function companyOnly(array $rules, array $over): bool
    {
        $dep = [];
        foreach ($rules as $r) $dep[$r['id']] = $r['department'];
        foreach ($over as $o) if ($o['stop'] && !empty($dep[$o['rule']])) return false;
        return true;
    }

    /** The days a leave is counted for (with "company holidays are not leave days" on, without them). @return list<string> */
    private function counted(string $start, string $end): array
    {
        return array_values(WorkingDays::dates($start, $end, $this->site->workingWeekdays(), $this->site->holidaysAreFree() ? $this->site->holidays($start, $end) : []));
    }

    /** @return array{start:string,end:string}|null */
    private function nearest(array $me, string $start, string $end, int $need, string $earliest, array $rules): ?array
    {
        if ($need < 1 || $need > LimitRules::SUGGEST_MAX) return null;
        $low = max($earliest, LimitRules::shift($start, -LimitRules::LOOK_BACK));
        $high = LimitRules::shift($start, LimitRules::LOOK_AHEAD + 7 * LimitRules::SUGGEST_MAX);   // room for the longest one even with one working day a week
        $days = $low > $high ? [] : $this->days($low, $high);
        if (!$days) return null;
        $look = $this->look($me, $days, self::about($me, $rules, $days, false));
        if ($look === null) return null;
        $taken = [];
        foreach ($look['judged'] as $day => $j) if ($j['state'] !== 'free') $taken[(string) $day] = true;
        $own = [];
        foreach ($look['away']['leaves'] as $l) if ($l['employee'] === $me['employee']) $own[] = [$l['start'], $l['end']];
        return LimitRules::nearest($start, $end, $need, $earliest, $this->counted($low, $high), $taken, $own);
    }

    /** Before anything of the request is saved (its files too): the first day that stops it, as the answer's code. '' = go on (the lock decides). */
    public function refusal(array $me, string $start, string $end): string
    {
        $rows = $me['unplanned'] ? [] : $this->store->rows();
        $days = $rows ? $this->days($start, $end) : [];
        $rules = $days ? self::about($me, self::rules($rows), $days, false) : [];
        $look = $rules ? $this->look($me, $days, $rules) : null;
        return $look === null ? '' : self::code(LimitRules::refusal($look['judged']));
    }

    /** limit_full_20270112 | limit_closed_20270112_5 (the row that closes it) | '' */
    private static function code(?array $refusal): string
    {
        return $refusal === null ? '' : 'limit_' . $refusal['code'] . '_' . str_replace('-', '', $refusal['day']) . ($refusal['rule'] ? '_' . $refusal['rule'] : '');
    }

    /** The closed days a code is about, for its message: only what touches this person. @return array{name:string,from:string,to:string,open:list<int>}|null */
    public function closedRule(int $id, int $departmentId, string $day): ?array
    {
        foreach (self::rules($this->store->rows() ?? []) as $r) {
            if ($r['id'] === $id && $r['kind'] === 'closed' && LimitRules::touches($r, $departmentId) && LimitRules::covers($r, $day)) return self::closedOn([$r], $r['id'], $day);
        }
        return null;
    }

    /* ------------------------------------------------------------------ saving a leave (the caller owns the transaction) */

    /** Whether the database keeps one connection inside and outside a transaction (a proxy or read replicas may not): without it a leave would never be saved. */
    public function steady(): bool
    {
        return $this->store->steady();
    }

    /** What HR said yes to in the last checkInserted(), as it was under the lock; null: nothing was gone over. @return list<array{day:string,closed:string,over:list<array{department:int,count:int,places:int}>}>|null */
    public function agreed(): ?array
    {
        return $this->agreed;
    }

    /** Whether the last checkInserted() or settle() found that the connection had changed. */
    public function lostConnection(): bool
    {
        return $this->lost;
    }

    /** Read before START TRANSACTION, for checkInserted(). */
    public function connection(): string
    {
        return $this->store->connection();
    }

    /** The first statement of the transaction. @return array{ok:bool,rules:list<array<string,mixed>>,missing:bool} ok false: do not save */
    public function lockRules(): array
    {
        $rows = $this->store->lockRows();
        if ($rows !== null) return ['ok' => true, 'rules' => self::rules($rows), 'missing' => false];
        $missing = !$this->store->exists();   // a restored database: people must still be able to ask for leave
        return ['ok' => $missing, 'rules' => [], 'missing' => $missing];
    }

    /**
     * After the leave was inserted, under the lock. @param list<array<string,mixed>> $rules lockRules() @param string|null $confirmed null: the employee's own request;
     * a text: HR records it, and has already said yes to what this seal stands for ('' = nothing yet)
     * @return string '' = keep it | save | limit_full_Ymd | limit_closed_Ymd | limit_ask (HR must be asked first)
     */
    public function checkInserted(int $leaveId, array $me, string $start, string $end, array $rules, string $connection, ?string $confirmed): string
    {
        $this->agreed = null;
        $this->lost = false;
        if ($me['unplanned']) return '';
        $days = $rules ? $this->days($start, $end) : [];
        $rules = self::about($me, $rules, $days, $confirmed !== null);
        if (!$rules) return '';
        $look = $this->look($me, $days, $rules);
        if ($look === null) return 'save';
        $mine = false;
        foreach ($look['away']['leaves'] as $l) if ($l['id'] === $leaveId) $mine = true;
        if (!$mine || $connection === '' || $look['away']['connection'] !== $connection) {
            // The connection was lost on the way: the transaction and the lock went with it, and what was written since is saved on its own. Take it back.
            $this->lost = true;
            $this->store->undoLeave($leaveId, $me['employee']);
            return 'save';
        }
        if ($confirmed === null) return self::code(LimitRules::refusal($look['judged']));
        $seal = LimitRules::fingerprint($look['judged']);
        if ($seal !== '' && $seal !== $confirmed) return 'limit_ask';
        if ($seal !== '') $this->agreed = self::lines($look['judged'], $rules);
        return '';
    }

    /**
     * The days of the leave just inserted, reserved in the balance, after checkInserted(): never for a leave that is not there any more. A connection lost since
     * the check took the leave with its transaction, and wpdb repeats the statement on a new connection, where it would be saved on its own.
     * @return string '' = reserved | save | balance (too few days left)
     */
    public function reserve(int $leaveId, int $employeeId, int $balanceId, float $days): string
    {
        $done = $this->store->reserveDays($leaveId, $employeeId, $balanceId, $days, $this->site->now());
        if ($done) return '';
        return $done === null || !$this->store->leaveIsThere($leaveId, $employeeId) ? 'save' : 'balance';
    }

    /**
     * The last word on the leave just inserted, whatever its type and rules. Kept: it must be there. Refused: when the connection changed on the way, the
     * caller's ROLLBACK no longer takes the leave back, so it is taken back here. @param string $answer '' = kept, or the refusal @return string the same, or save
     */
    public function settle(int $leaveId, int $employeeId, string $connection, string $answer): string
    {
        if ($answer === '') {
            $there = $this->store->leaveIsThere($leaveId, $employeeId);
            $this->lost = $there === false;
            return $there ? '' : 'save';
        }
        $this->lost = $this->store->connection() !== $connection;
        if (!$this->lost) return $answer;
        $this->store->undoLeave($leaveId, $employeeId);
        return 'save';
    }

    /* ------------------------------------------------------------------ HR records a leave */

    /** What HR is asked about: the days over a limit and the closed ones. @return array{seal:string,days:list<array{day:string,closed:string,over:list<array{department:int,count:int,places:int}>}>}|null */
    public function concerns(array $me, string $start, string $end): ?array
    {
        $rows = $me['unplanned'] ? [] : $this->store->rows();
        $days = $rows ? $this->days($start, $end) : [];
        $rules = $days ? self::about($me, self::rules($rows), $days, true) : [];
        $look = $rules ? $this->look($me, $days, $rules) : null;
        $seal = $look === null ? '' : LimitRules::fingerprint($look['judged']);
        if ($seal === '') return null;
        return ['seal' => $seal, 'days' => self::lines($look['judged'], $rules)];
    }

    /** The days over a limit and the closed ones, with their numbers. @return list<array{day:string,closed:string,over:list<array{department:int,count:int,places:int}>}> */
    private static function lines(array $judged, array $rules): array
    {
        $byId = [];
        foreach ($rules as $r) $byId[$r['id']] = $r;
        $out = [];
        foreach ($judged as $day => $j) {
            if (!$j['closed'] && !$j['over']) continue;
            $out[] = ['day' => (string) $day, 'closed' => $j['closed'] ? $byId[$j['closed']]['name'] : '',
                'over' => array_map(static function ($o) use ($byId) { return ['department' => $byId[$o['rule']]['department'], 'count' => $o['count'], 'places' => $o['places']]; }, $j['over'])];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ the approver */

    /**
     * "Away on these days" for the leaves a person may decide, all of them with the same few reads.
     * @param array<int|string,array{employee:int,department:int,type:int,unplanned:bool,name:string,start:string,end:string}> $leaves
     * @return array<int|string,array<string,mixed>> key => LimitBoard::build(); a leave no rule is about has none
     */
    public function boards(array $leaves): array
    {
        $rules = $leaves ? self::rules($this->store->rows() ?? []) : [];
        if (!$rules) return [];
        $from = $this->site->today();
        $starts = array_column($leaves, 'start');
        $ends = array_column($leaves, 'end');
        $low = max($from, (string) min($starts));
        $high = (string) max($ends);
        if ($high < $low) return [];
        $weekdays = $this->site->workingWeekdays();
        $holidays = $this->site->holidays($low, $high);
        $ask = [];
        $used = [];
        foreach ($leaves as $k => $l) {
            $days = LimitRules::days($l['start'], $l['end'], $weekdays, $holidays, $from);
            $about = $days ? self::about($l, $rules, $days, true) : [];
            if (!$about) continue;
            $ask[$k] = [$days, $about];
            $used = array_merge($used, $about);
        }
        if (!$ask) return [];
        $away = $this->away->between(min(array_column(array_column($ask, 0), 0)), max(array_map(static function ($a) { return $a[0][count($a[0]) - 1]; }, $ask)), true);
        $heads = $this->heads($used);
        if ($away === null || $heads === null) return [];
        $out = [];
        foreach ($ask as $k => [$days, $about]) {
            $board = LimitBoard::build($leaves[$k], LimitRules::judge($leaves[$k], $days, $about, $away['leaves'], $heads), $about, $away['leaves']);
            if ($board) $out[$k] = $board;
        }
        return $out;
    }

    /* ------------------------------------------------------------------ the lists (HR) */

    public function ensureSchema(): bool
    {
        return $this->store->ensureSchema();
    }

    /** The leave types, active or not. @return list<object> */
    public function types(): array
    {
        return $this->away->types();
    }

    /** @return array{ok:bool,rows:list<object>,heads:array<int,int>} */
    public function lists(): array
    {
        $rows = $this->store->rows();
        return ['ok' => $rows !== null, 'rows' => $rows ?? [], 'heads' => $rows === null ? [] : ($this->away->heads() ?? [])];
    }

    /**
     * @param array<string,mixed> $rule LimitRules::fromPost() @param array{departments:array<int,string>,types:array<int,string>} $labels for the Audit Log
     * @return string '' | stale | many | db
     */
    public function save(int $id, int $rev, array $rule, array $labels): string
    {
        $rows = $this->store->rows();
        if ($rows === null) return 'db';
        $now = $this->site->now();
        $by = $this->site->actorId();
        $row = ['kind' => $rule['kind'], 'name' => $rule['name'], 'department_id' => $rule['department'], 'amount' => $rule['amount'], 'unit' => $rule['unit'],
            'start_on' => $rule['start'] === '' ? null : $rule['start'], 'end_on' => $rule['end'] === '' ? null : $rule['end'], 'yearly' => $rule['yearly'] ? 1 : 0,
            'leave_types' => implode(',', $rule['types']), 'action' => $rule['action'], 'updated_by' => $by, 'updated_at' => $now];
        $what = $rule['kind'] === 'closed' ? 'leave_closed' : 'leave_limit';
        if (!$id) {
            if (count($rows) >= LimitRules::MAX_ROWS) return 'many';
            $new = $this->store->insert($row + ['created_by' => $by, 'created_at' => $now]);
            if (!$new) return 'db';
            $this->audit->record($what . '_added', 'leave_limit', $new, self::describe($rule, $labels));
            return '';
        }
        $old = null;
        foreach ($rows as $r) if ((int) $r->id === $id && (string) $r->kind === $rule['kind']) $old = $r;
        if (!$old) return 'stale';
        $done = $this->store->update($id, $rev, $row);
        if ($done === null) return 'db';
        if (!$done) return 'stale';
        $was = LimitRules::fromRow($old);
        $this->audit->record($what . '_updated', 'leave_limit', $id, ($was ? self::describe($was, $labels) : 'a row that made no sense') . ' → ' . self::describe($rule, $labels));
        return '';
    }

    /**
     * The number and what happens over it, changed in the list. A row nobody touched is left alone (was: what the page showed), nothing is saved when a value is
     * wrong, and a row someone else changed meanwhile does not hold back the others. @param array<int,array<string,mixed>> $edits id => rev, was, amount, unit, over
     * @return array{saved:int,error:string}
     */
    public function saveRows(array $edits, array $labels): array
    {
        $todo = [];
        foreach ($this->store->rows() ?? [] as $r) {
            $e = $edits[(int) $r->id] ?? null;
            if ((string) $r->kind !== 'limit' || !is_array($e)) continue;
            $text = static function (string $k) use ($e): string { return isset($e[$k]) && is_scalar($e[$k]) ? trim((string) $e[$k]) : ''; };
            if ($text('amount') . '|' . $text('unit') . '|' . $text('over') === $text('was')) continue;
            $new = (array) $r;
            $new['amount'] = ctype_digit($text('amount')) && strlen($text('amount')) < 6 ? (int) $text('amount') : 0;
            $new['unit'] = $text('unit');
            $new['action'] = $text('over');
            $rule = LimitRules::fromRow($new);
            if (!$rule) return ['saved' => 0, 'error' => 'amount'];
            $todo[] = [(int) $r->id, (int) $text('rev'), $rule];
        }
        $out = ['saved' => 0, 'error' => ''];
        foreach ($todo as [$id, $rev, $rule]) {
            $error = $this->save($id, $rev, $rule, $labels);
            if ($error === '') $out['saved']++;
            else $out['error'] = $error;
        }
        return $out;
    }

    /** @return string '' | stale | db */
    public function delete(int $id, int $rev, array $labels): string
    {
        $old = null;
        foreach ($this->store->rows() ?? [] as $r) if ((int) $r->id === $id) $old = $r;
        if (!$old) return 'stale';
        $done = $this->store->delete($id, $rev);
        if (!$done) return $done === null ? 'db' : 'stale';
        $was = LimitRules::fromRow($old);
        $this->audit->record(((string) $old->kind === 'closed' ? 'leave_closed' : 'leave_limit') . '_deleted', 'leave_limit', $id, $was ? self::describe($was, $labels) : 'a row that made no sense');
        return '';
    }

    /** One line for the Audit Log. */
    private static function describe(array $rule, array $labels): string
    {
        $who = $rule['department'] ? ($labels['departments'][$rule['department']] ?? '#' . $rule['department']) : 'Whole company';
        $when = $rule['start'] === '' ? 'all year' : $rule['start'] . ' to ' . $rule['end'] . ($rule['yearly'] ? ', every year' : '');
        $types = implode(', ', array_map(static function ($t) use ($labels) { return $labels['types'][$t] ?? '#' . $t; }, $rule['types']));
        if ($rule['kind'] === 'closed') return $rule['name'] . ' · ' . $who . ' · ' . $when . ($types !== '' ? ' · still allowed: ' . $types : '');
        return $who . ' · ' . $rule['amount'] . ($rule['unit'] === 'percent' ? '%' : ' people') . ' · ' . $when . ' · ' . ($types !== '' ? $types : 'all planned') . ' · ' . ($rule['action'] === 'stop' ? 'stop' : 'warn only');
    }
}
