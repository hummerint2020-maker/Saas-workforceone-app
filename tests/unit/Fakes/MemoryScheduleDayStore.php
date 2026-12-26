<?php
namespace WorkforceOne\Tests\Fakes;

use WorkforceOne\Schedule\Data\ScheduleDayStore;

/** ScheduleDayStore in memory, for the Schedule services' unit tests. $failInsert / $failUpdate / $raceRow act out the database. */
final class MemoryScheduleDayStore implements ScheduleDayStore
{
    /** @var array<int,object> */
    public $rows = [];
    /** @var array<int,object> */
    public $calendar = [];
    public $failInsert = false;
    public $failUpdate = false;
    /** @var object|null a row another manager inserts just before ours (the UNIQUE key race) */
    public $raceRow = null;
    /** @var string|null a status another manager saves between our read and our UPDATE */
    public $raceStatus = null;
    public $error = '';
    private $next = 1;

    public function add(int $employeeId, string $date, string $status, string $note = ''): int
    {
        $id = $this->next++;
        $this->rows[$id] = (object) ['id' => (string) $id, 'employee_id' => (string) $employeeId, 'work_date' => $date, 'status' => $status, 'note' => $note];
        return $id;
    }

    /** A read clears the last error, as wpdb::flush() does before every query. */
    private function of(int $e, string $d): ?object
    {
        $this->error = '';
        foreach ($this->rows as $r) if ((int) $r->employee_id === $e && $r->work_date === $d) return $r;
        return null;
    }

    public function find(int $employeeId, string $date): ?object { return $this->of($employeeId, $date); }

    public function findStatusNote(int $employeeId, string $date): ?object
    {
        $r = $this->of($employeeId, $date);
        return $r ? (object) ['id' => $r->id, 'status' => $r->status, 'note' => $r->note] : null;
    }

    public function findStatusNoteById(int $id): ?object
    {
        $this->error = '';
        return isset($this->rows[$id]) ? (object) ['id' => $this->rows[$id]->id, 'status' => $this->rows[$id]->status, 'note' => $this->rows[$id]->note] : null;
    }

    public function idOf(int $employeeId, string $date): ?string { $r = $this->of($employeeId, $date); return $r ? (string) $r->id : null; }

    public function statusOf(int $id): ?string { $this->error = ''; return isset($this->rows[$id]) ? (string) $this->rows[$id]->status : null; }

    public function noteOf(int $id): ?string { $this->error = ''; return isset($this->rows[$id]) ? (string) $this->rows[$id]->note : null; }

    public function insert(array $row): int
    {
        if ($this->raceRow) { $this->rows[(int) $this->raceRow->id] = $this->raceRow; $this->raceRow = null; $this->error = 'Duplicate entry'; return 0; }
        if ($this->failInsert) { $this->error = 'disk full'; return 0; }
        $this->error = '';
        $id = $this->next++;
        $this->rows[$id] = (object) (['id' => (string) $id] + $row);
        return $id;
    }

    public function update(array $row, int $id)
    {
        if ($this->failUpdate) { $this->error = 'lock wait timeout'; return false; }
        foreach ($row as $k => $v) $this->rows[$id]->$k = $v;
        return 1;
    }

    public function deleteDay(int $employeeId, string $date)
    {
        if ($this->failUpdate) { $this->error = 'lock wait timeout'; return false; }
        $n = 0;
        foreach ($this->rows as $id => $r) if ((int) $r->employee_id === $employeeId && (string) $r->work_date === $date) { unset($this->rows[$id]); $n++; }
        return $n;
    }

    public function updateStatusIf(int $id, string $expected, string $status, string $note, int $by, string $at)
    {
        if ($this->failUpdate) { $this->error = 'lock wait timeout'; return false; }
        if ($this->raceStatus !== null) { $this->rows[$id]->status = $this->raceStatus; $this->raceStatus = null; }
        if (!isset($this->rows[$id]) || $this->rows[$id]->status !== $expected) return 0;
        if ($this->rows[$id]->status === $status && $this->rows[$id]->note === $note) return 0;   // MySQL: no row changed
        $this->rows[$id]->status = $status; $this->rows[$id]->note = $note; $this->rows[$id]->updated_by = $by; $this->rows[$id]->updated_at = $at;
        return 1;
    }

    public function updateIf(int $id, int $employeeId, string $date, string $expected, string $status, bool $setBranch, int $locationId, int $by, string $at)
    {
        if ($this->failUpdate) { $this->error = 'lock wait timeout'; return false; }
        if ($this->raceStatus !== null && isset($this->rows[$id])) { $this->rows[$id]->status = $this->raceStatus; $this->raceStatus = null; }
        $r = $this->rows[$id] ?? null;
        if (!$r || (int) $r->employee_id !== $employeeId || $r->work_date !== $date || $r->status !== $expected) return 0;
        $loc = $setBranch ? ($locationId ?: null) : ($r->location_id ?? null);
        if ($r->status === $status && ($r->location_id ?? null) == $loc) return 0;   // MySQL: no row changed
        $r->status = $status; $r->location_id = $loc; $r->updated_by = $by; $r->updated_at = $at;
        return 1;
    }

    public function lastError(): string { return $this->error; }

    public function rowsBetween(string $from, string $to): array
    {
        return array_values(array_filter($this->rows, function ($r) use ($from, $to) { return $r->work_date >= $from && $r->work_date <= $to; }));
    }

    public function changedSince(string $from, string $to, string $since): array
    {
        $out = [];
        foreach ($this->rowsBetween($from, $to) as $r) if ((string) ($r->updated_at ?? '') >= $since) $out[(int) $r->employee_id] = (int) $r->employee_id;
        return array_values($out);
    }

    public function rowsOnDates(array $dates): array
    {
        $out = array_values(array_filter($this->rows, function ($r) use ($dates) { return in_array($r->work_date, $dates, true); }));
        usort($out, function ($a, $b) { return strcmp($a->work_date, $b->work_date); });
        return $out;
    }

    public function calendarEvents(string $start, string $end): array
    {
        return array_values(array_filter($this->calendar, function ($c) use ($start, $end) { return $c->event_date >= $start && $c->event_date <= $end; }));
    }
}
