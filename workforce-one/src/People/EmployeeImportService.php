<?php
namespace WorkforceOne\People;

use WorkforceOne\People\Data\PeopleStore;
use WorkforceOne\Platform\AuditLog;

if (!defined('ABSPATH')) exit;

/**
 * Adds the people of a previewed file (3.32.7, docs/tasks/employee-import.md; the plan: Employees\AddImportPlan). A part at a time: each part holds the
 * plan's seats for everyone still to be added, so a file never fills the plan halfway while someone else takes the rest. Each person is saved
 * on their own, as the Add form does, and the progress after each one, so a part that was cut off goes on where it stopped. Progress that cannot be
 * kept stops the part there: at most one person is ahead of what is written down, and the next part recognises them.
 */
final class EmployeeImportService
{
    /** @var PeopleStore */
    private $store;
    /** @var EmployeeService */
    private $adding;
    /** @var AuditLog */
    private $audit;
    /** @var PeoplePorts */
    private $ports;

    public function __construct(PeopleStore $store, EmployeeService $adding, AuditLog $audit, PeoplePorts $ports)
    {
        $this->store = $store;
        $this->adding = $adding;
        $this->audit = $audit;
        $this->ports = $ports;
    }

    /** Every employee as the file is compared with them. @return list<object> */
    public function people(): array
    {
        return $this->store->addImportRows();
    }

    /** @return array{next:int,running:bool,ids:array<int,int>,failed:list<array{row:int,name:string,code:string,value:string}>,no_manager:list<string>} */
    public static function start(): array
    {
        return ['next' => 0, 'running' => false, 'ids' => [], 'failed' => [], 'no_manager' => []];
    }

    /**
     * Adds the next people of the plan for about $seconds.
     *
     * @param list<array<string,mixed>> $people AddImportPlan's people, managers first
     * @param array{next:int,running:bool,ids:array<int,int>,failed:list<array{row:int,name:string,code:string,value:string}>,no_manager:list<string>} $progress changed as people are added
     * @param array<int,mixed> $shifts the active shifts, by id
     * @param callable():bool $save keeps $progress; false when it could not be written
     * @param callable():bool $stopped whether Stop was pressed, asked after each person
     * @return string|null why nothing more can be added now: 'seat_limit', 'busy', 'subscription' or 'unsaved'
     */
    public function run(array $people, array &$progress, array $shifts, string $file, int $seconds, callable $save, callable $stopped): ?string
    {
        $total = count($people);
        // The part before was cut off: its last person may be in the company already, not yet written down here (and has a seat already).
        if ($progress['running'] && $progress['next'] < $total) {
            $p = $people[$progress['next']];
            $managerSaved = true;
            $id = $this->adding->addedFromFile(self::form($p, $progress['ids']), $managerSaved);
            if ($id) {
                $progress['ids'][(int) $p['row']] = $id;
                if (!$managerSaved) $progress['no_manager'][] = (string) $p['name'];
                $progress['next']++;
            }
            $progress['running'] = false;
            if (!$save()) return 'unsaved';
            if ($id && $progress['next'] >= $total) $this->finished($progress, $file);
        }
        if ($progress['next'] >= $total) return null;
        $until = $this->ports->clock->timestamp() + $seconds;
        $r = $this->ports->seats->within('max_employees', $total - $progress['next'], function () use ($people, &$progress, $shifts, $file, $until, $save, $stopped, $total): ?string {
            $progress['running'] = true;
            if (!$save()) return 'unsaved';   // nobody is added that a cut-off could not find again
            do {
                $p = $people[$progress['next']];
                $in = self::form($p, $progress['ids']);
                $id = 0;
                if ($p['manager_row'] && !$in['supervisor_id']) $error = 'manager_row';
                elseif ($p['default_shift_id'] && !isset($shifts[(int) $p['default_shift_id']])) $error = 'shift_unknown';
                else $error = $this->adding->addFromFile($in, $id);
                if ($id) {
                    $progress['ids'][(int) $p['row']] = $id;
                    if ($error !== null) {   // the person is there, the manager was not saved: written down here, as the insert stopped before its own line
                        $progress['no_manager'][] = (string) $p['name'];
                        $this->audit->record('employee_create', 'employee', $id, $p['name'] . ' / ' . $p['domain_name'] . ' · the manager was not saved · import');
                    }
                } else {
                    $progress['failed'][] = ['row' => (int) $p['row'], 'name' => (string) $p['name'], 'code' => (string) $error, 'value' => $error === 'manager_row' ? (string) $p['manager_row'] : ''];
                }
                $progress['next']++;
                if (!$save()) return 'unsaved';
            } while ($progress['next'] < $total && $this->ports->clock->timestamp() < $until && !$stopped());
            $progress['running'] = false;
            if (!$save()) return 'unsaved';
            if ($progress['next'] >= $total) $this->finished($progress, $file);
            return null;
        });
        return is_string($r) ? $r : null;
    }

    /** A row of the plan as the Add form's fields. @param array<string,mixed> $p @param array<int,int> $ids @return array<string,mixed> */
    private static function form(array $p, array $ids): array
    {
        $manager = $p['manager_row'] ? (int) ($ids[(int) $p['manager_row']] ?? 0) : (int) $p['manager'];
        return ['name' => $p['name'], 'domain_name' => $p['domain_name'], 'email' => $p['email'], 'wp_user_id' => 0, 'default_shift_id' => (int) $p['default_shift_id'], 'supervisor_id' => $manager,
            'department_id' => (int) $p['department_id'], 'attendance_enabled' => (int) $p['attendance_enabled'], 'team_ids' => [], 'active' => 1, 'job_title' => $p['job_title'],
            'details' => (array) $p['details'], 'from_file' => 1];
    }

    /** @param array{ids:array<int,int>,failed:list<mixed>} $progress */
    private function finished(array $progress, string $file): void
    {
        $this->audit->record('employees_imported', 'settings', 0, $file . ': ' . count($progress['ids']) . ' added, ' . count($progress['failed']) . ' not added');
    }
}
