<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\People\EmployeeImportService;
use WorkforceOne\People\EmployeeService;
use WorkforceOne\People\OrgDirectory;
use WorkforceOne\People\OrgMoveService;
use WorkforceOne\People\PeopleDirectory;
use WorkforceOne\People\ReportingService;
use WorkforceOne\People\Seats;
use WorkforceOne\People\TeamService;
use WorkforceOne\Tests\Fakes\OrgSet;

require_once __DIR__ . '/Fakes/OrgWorld.php';

/** Adding the people of a previewed file, a part at a time (3.32.7), on in-memory Stores. Parts of 0 seconds add one person each. */
final class EmployeeImportServiceTest extends TestCase
{
    /** @var OrgSet */
    private $s;
    /** @var EmployeeImportService */
    private $svc;
    /** @var int how often the progress was kept */
    private $kept = 0;
    /** @var int which of them fails */
    private $failAt = 0;

    protected function setUp(): void
    {
        $s = $this->s = new OrgSet();
        $s->people->add(1, 'Mona', 11, true, ['email' => 'mona@x.test']);
        $s->people->nextId = 500;
        $people = new PeopleDirectory($s->people, $s->ports->memo);
        $org = new OrgDirectory($s->people, $s->rep, $s->dep, $s->teams);
        $moves = new OrgMoveService($s->moves, new ReportingService($s->rep, $s->clock), $people, $org, $s->tx, $s->audit, $s->ports);
        $teams = new TeamService($s->teams, $s->dep, $s->people, $people, $s->tx, $s->audit, $s->clock);
        $this->svc = new EmployeeImportService($s->people, new EmployeeService($s->people, $s->dep, $s->teams, $people, $org, $moves, $teams, $s->audit, $s->ports), $s->audit, $s->ports);
    }

    /** @return array<string,mixed> */
    private function person(int $row, string $name, int $manager = 0, int $managerRow = 0, int $shift = 0): array
    {
        return ['row' => $row, 'name' => $name, 'domain_name' => strtolower($name), 'email' => strtolower($name) . '@x.test', 'job_title' => null, 'department_id' => 0, 'default_shift_id' => $shift,
            'attendance_enabled' => 1, 'details' => [], 'manager_text' => '', 'manager' => $manager, 'manager_row' => $managerRow];
    }

    /** @param list<array<string,mixed>> $people */
    private function part(array $people, array &$progress, array $shifts = []): ?string
    {
        return $this->svc->run($people, $progress, $shifts, 'f.xlsx', 0, function (): bool { $this->kept++; return $this->kept !== $this->failAt; }, static function (): bool { return false; });
    }

    /** @return array<string,int> domain => id */
    private function ids(): array
    {
        $out = [];
        foreach ($this->s->people->rows as $id => $r) $out[$r->domain_name] = $id;
        return $out;
    }

    /** Seats that count and may refuse. */
    private function seats(int $limit): Seats
    {
        return $this->s->ports->seats = new class($this->s, $limit) implements Seats {
            /** @var OrgSet */
            private $s;
            /** @var int */
            public $limit;
            /** @var list<int> */
            public $asked = [];
            public function __construct(OrgSet $s, int $limit) { $this->s = $s; $this->limit = $limit; }
            public function within(string $limitKey, int $adding, callable $write)
            {
                $this->asked[] = $adding;
                return count($this->s->people->rows) + $adding > $this->limit ? 'seat_limit' : $write();
            }
        };
    }

    public function testAPartAtATimeWithTheManagerFromTheFile(): void
    {
        $seats = $this->seats(3);
        $people = [$this->person(3, 'Boss', 1), $this->person(2, 'Worker', 0, 3)];
        $p = EmployeeImportService::start();
        $this->assertNull($this->part($people, $p));
        $this->assertSame([1, false, 1], [$p['next'], $p['running'], count($p['ids'])]);
        $this->assertNull($this->part($people, $p));
        $ids = $this->ids();
        $this->assertSame([3 => $ids['boss'], 2 => $ids['worker']], $p['ids']);
        $this->assertSame([2, 1], $seats->asked, 'each part holds the seats of everyone still to be added');
        $this->assertSame($ids['boss'], $this->s->rep->currentManagerId($ids['worker']));
        $this->assertGreaterThanOrEqual(6, $this->kept, 'kept before the first person of a part and after each');
        $this->assertNull($this->part($people, $p), 'nothing left: nothing happens');
        $this->assertSame([2, 1], $seats->asked);
    }

    /** Review of PR #26: whatever cannot be written down stops the work, and the next part puts it right without adding anybody twice. */
    public function testProgressThatCannotBeKeptStopsTheWork(): void
    {
        $people = [$this->person(2, 'One'), $this->person(3, 'Two', 0, 2), $this->person(4, 'Three', 0, 2)];
        foreach ([1 => 0, 2 => 1, 3 => 1, 4 => 1, 5 => 2] as $failAt => $added) {
            $this->setUp();
            $this->kept = 0;
            $this->failAt = $failAt;
            $p = $stored = EmployeeImportService::start();
            $error = null;
            for ($part = 0; $part < 9 && $error === null && $p['next'] < 3; $part++) {
                $error = $this->svc->run($people, $p, [], 'f.xlsx', 0, function () use (&$p, &$stored): bool {
                    if (++$this->kept === $this->failAt) return false;
                    $stored = $p;
                    return true;
                }, static function (): bool { return false; });
            }
            $this->assertSame('unsaved', $error, "write $failAt");
            $this->assertCount(1 + $added, $this->s->people->rows, "write $failAt: nobody after it");
            $p = $stored;   // the next request knows only what was written
            for ($part = 0; $part < 9 && $p['next'] < 3; $part++) $this->assertNull($this->part($people, $p));
            $ids = $this->ids();
            $this->assertCount(4, $ids, "write $failAt: everyone, nobody twice");
            $this->assertSame([], $p['failed']);
            $this->assertSame($ids['one'], $this->s->rep->currentManagerId($ids['three']));
        }
        $this->failAt = 0;
    }

    public function testThePlanFillsUpMeanwhile(): void
    {
        $seats = $this->seats(2);
        $people = [$this->person(2, 'One'), $this->person(3, 'Two')];
        $p = EmployeeImportService::start();
        $this->assertSame('seat_limit', $this->part($people, $p));
        $this->assertSame([0, []], [$p['next'], $p['ids']], 'nobody, not the one who would fit');
        $seats->limit = 3;
        $this->assertNull($this->part($people, $p));
        $seats->limit = 2;
        $this->assertSame('seat_limit', $this->part($people, $p));
        $this->assertSame(1, $p['next']);
    }

    public function testACutOffPartGoesOnWithoutANewSeat(): void
    {
        $people = [$this->person(2, 'One'), $this->person(3, 'Two', 1)];
        $p = EmployeeImportService::start();
        $this->part($people, $p);
        $this->s->people->add(700, 'Two', 0, true, ['domain_name' => 'two', 'email' => 'two@x.test']);   // saved, and the server stopped before it was written down
        $p['running'] = true;
        $this->seats(3);
        $this->assertNull($this->part($people, $p));
        $this->assertSame([2, [2 => $this->ids()['one'], 3 => 700], []], [$p['next'], $p['ids'], $p['failed']]);
        $this->assertSame(1, $this->s->rep->currentManagerId(700), 'the manager is put right');
    }

    public function testWhatChangedSinceThePreview(): void
    {
        $this->s->people->add(2, 'By hand', 0, true, ['domain_name' => 'one', 'email' => 'hand@x.test']);
        $this->s->people->add(3, 'Other', 0, true, ['domain_name' => 'other', 'email' => 'THREE@x.test']);
        $people = [$this->person(2, 'One'), $this->person(3, 'Two', 0, 2), $this->person(4, 'Three'), $this->person(5, 'Four', 0, 0, 9), $this->person(6, 'Five', 99), $this->person(7, 'Six')];
        $p = EmployeeImportService::start();
        while ($p['next'] < count($people)) $this->assertNull($this->part($people, $p, [5 => true]));
        $this->assertSame(['domain_taken', 'manager_row', 'email_used', 'shift_unknown', 'supervisor'], array_column($p['failed'], 'code'));
        $this->assertSame([7], array_keys($p['ids']));
    }
}
