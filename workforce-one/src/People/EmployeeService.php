<?php
namespace WorkforceOne\People;

use WorkforceOne\Employees\EmployeeRules;
use WorkforceOne\Organization\OrgTree;
use WorkforceOne\People\Data\DepartmentStore;
use WorkforceOne\People\Data\PeopleStore;
use WorkforceOne\People\Data\TeamStore;
use WorkforceOne\Platform\AuditLog;

if (!defined('ABSPATH')) exit;

/**
 * Adding, updating and archiving an employee (3.31.135, moved from trait-employee-admin.php) and the page reads of the Employees page and the
 * people directory. The controller reads and cleans the form, checks the permission and the nonce, and redirects; this class gathers the facts for
 * EmployeeRules, writes in the order of the old code and returns where the old handler would have redirected. It never opens a transaction: the
 * shift history and the org change keep their own, and MySQL's START TRANSACTION would commit an open one.
 */
final class EmployeeService
{
    /** @var PeopleStore */
    private $store;
    /** @var DepartmentStore */
    private $departments;
    /** @var TeamStore */
    private $teams;
    /** @var PeopleDirectory */
    private $people;
    /** @var OrgDirectory */
    private $org;
    /** @var OrgMoveService */
    private $moves;
    /** @var TeamService */
    private $teamService;
    /** @var AuditLog */
    private $audit;
    /** @var PeoplePorts */
    private $ports;

    public function __construct(PeopleStore $store, DepartmentStore $departments, TeamStore $teams, PeopleDirectory $people, OrgDirectory $org, OrgMoveService $moves,
        TeamService $teamService, AuditLog $audit, PeoplePorts $ports)
    {
        $this->store = $store;
        $this->departments = $departments;
        $this->teams = $teams;
        $this->people = $people;
        $this->org = $org;
        $this->moves = $moves;
        $this->teamService = $teamService;
        $this->audit = $audit;
        $this->ports = $ports;
    }

    /** The employee before an update (active, department, user, last working day, shift), or null. */
    public function former(int $id): ?object
    {
        return $this->store->former($id);
    }

    /** The employee's state for an archive (active, user), or null. */
    public function status(int $id): ?object
    {
        return $this->store->status($id);
    }

    /**
     * Checks a posted employee. The facts are read in the order of the old code and only when they are needed.
     *
     * @param array<string,mixed> $in the cleaned form
     * @return string|null error code (EmployeeRules)
     */
    public function check(array $in, bool $emailValid, int $id, ?int $oldDepartment): ?string
    {
        $facts = [
            'id' => $id, 'name' => $in['name'], 'domain' => $in['domain_name'], 'email_valid' => $emailValid,
            'department_ok' => !$in['department_id'] || (bool) $this->departments->activeIdUnlimited((int) $in['department_id']),
            'domain_taken' => (bool) $this->store->domainOwner((string) $in['domain_name'], $id),
            'user_ok' => $in['wp_user_id'] === 0 || ($in['wp_user_id'] > 0 && $this->ports->users->exists((int) $in['wp_user_id'])),
            'user_taken' => $in['wp_user_id'] > 0 && (bool) $this->store->userOwner((int) $in['wp_user_id'], $id),
            'supervisor_id' => $in['supervisor_id'],
            'title_missing' => !$id && $in['job_title'] === '' ? $this->ports->org->titleRequired() : false,
        ];
        if ($in['supervisor_id']) {
            $facts['supervisor_ok'] = (bool) $this->people->activeId((int) $in['supervisor_id']);
            $above = $this->org->relatedEmployee((int) $in['supervisor_id'], 'supervisor');
            $facts['supervisors_supervisor'] = $above ? (int) $above->id : 0;
            // At any level (3.31.97): the new supervisor must not report to this employee.
            if ($id) $facts['supervisor_reports_to_employee'] = (new OrgTree($this->org->managerIds()))->wouldLoop($id, (int) $in['supervisor_id']);
        }
        if ($in['team_ids']) {
            $facts['teams_in_department'] = $this->teams->countActiveInDepartment((int) $in['department_id'], $in['team_ids']) === count($in['team_ids']);
        }
        // Only a department change can strand the teams this employee manages.
        if ($id && $oldDepartment !== null && $oldDepartment !== $in['department_id']) $facts['manages_team_elsewhere'] = (bool) $this->teams->managesElsewhere($id, (int) $in['department_id']);
        return EmployeeRules::check($facts);
    }

    /**
     * Adds an employee: the row, the first shift in the history (its result is not looked at: quirk t) and the supervisor.
     *
     * @param array<string,mixed> $in the cleaned and checked form
     * @param int $newId set to the new employee's id once the row is there
     * @return string|null error code ('save') or null when saved
     */
    public function create(array $in, int &$newId = 0): ?string
    {
        // Within the plan's limit, counted and written under one lock (licensing, phase 5; no limit without it).
        $r = $this->ports->seats->within('max_employees', 1, function () use ($in, &$newId): ?string { return $this->insertNew($in, $newId); });
        return $r === null ? null : (string) $r;
    }

    /**
     * Adds one employee of a previewed file (3.32.7, docs/tasks/employee-import.md): the checks of the Add form again, as people may have changed since
     * the preview, and the same insert. The caller holds the plan's seats for the whole file (EmployeeImportService).
     *
     * @param array<string,mixed> $in the row as the Add form's cleaned fields
     * @param int $newId set to the new employee's id once the row is there (then an error means that the manager was not saved)
     * @return string|null error code, 'email_used' besides those of the form
     */
    public function addFromFile(array $in, int &$newId = 0): ?string
    {
        if ($this->store->emailOwner((string) $in['email']) !== null) return 'email_used';
        $error = $this->check($in, true, 0, null);
        return $error ?? $this->insertNew($in, $newId);
    }

    /**
     * The employee a cut-off import had just added: the one with this name, domain name and email. Their manager and their line in the Audit Log, which
     * come after the row, are put right.
     *
     * @param array<string,mixed> $in
     * @param bool $managerSaved false when the manager could not be saved
     * @return int the employee's id, 0 when there is none
     */
    public function addedFromFile(array $in, bool &$managerSaved = true): int
    {
        $id = (int) $this->store->domainOwner((string) $in['domain_name'], 0);
        $row = $id ? $this->store->byId($id, true) : null;
        if (!$row || strcasecmp((string) $row->email, (string) $in['email']) !== 0 || (string) $row->name !== (string) $in['name']) return 0;
        $managerSaved = !$in['supervisor_id'] || $this->org->managerOf($id) || $this->moves->setSupervisorOnly($id, (int) $in['supervisor_id']);
        $this->audit->record('employee_create', 'employee', $id, $in['name'] . ' / ' . $in['domain_name'] . ' · import, finished after it was cut off');
        return $id;
    }

    /**
     * Adds an employee with a new WordPress user (employee accounts, 3.31.200, docs/tasks/employee-accounts.md §2a): inside the plan's seat,
     * the user first, then the row linked to it; a row that cannot be saved takes the new user away again, and a full plan makes no user.
     * The invitation email is the caller's, after this returns.
     *
     * @param array<string,mixed> $in the cleaned and checked form (wp_user_id is replaced)
     * @param callable():(int|string) $makeUser the new user's id, or an error code
     * @param callable(int):void $undoUser removes the user made by $makeUser
     * @return array{error:?string,user:int}
     */
    public function createWithAccount(array $in, callable $makeUser, callable $undoUser): array
    {
        $made = 0;
        $r = $this->ports->seats->within('max_employees', 1, function () use ($in, $makeUser, $undoUser, &$made): ?string {
            $user = $makeUser();
            if (!is_int($user) || $user <= 0) return is_string($user) && $user !== '' ? $user : 'save';
            $in['wp_user_id'] = $user;
            $error = $this->insertNew($in);
            if ($error !== null) { $undoUser($user); return $error; }
            $made = $user;
            return null;
        });
        return $r === null ? ['error' => null, 'user' => $made] : ['error' => (string) $r, 'user' => 0];
    }

    /**
     * Links a new WordPress user to an active employee who has none (employee accounts, 3.31.200: "Send invitation" from the list).
     * The caller holds the employee-account lock. False when the employee is gone, archived or already linked, or on a database error.
     */
    public function linkNewUser(int $id, int $userId): bool
    {
        $row = $this->store->byId($id, true);
        if (!$row || (int) $row->wp_user_id !== 0 || $userId <= 0) return false;
        if (!$this->store->updateFields($id, ['wp_user_id' => $userId])) return false;
        $this->ports->changed->changed($id, $userId);
        return true;
    }

    /** @param array<string,mixed> $in @param int $newId set to the new employee's id once the row is there @return string|null */
    private function insertNew(array $in, int &$newId = 0): ?string
    {
        $row = ['name' => $in['name'], 'domain_name' => $in['domain_name'], 'email' => $in['email'], 'wp_user_id' => $in['wp_user_id'], 'default_shift_id' => $in['default_shift_id'],
            'attendance_enabled' => $in['attendance_enabled'], 'department_id' => $in['department_id']] + ($in['job_title'] !== null && $in['job_title'] !== '' ? ['job_title' => $in['job_title']] : [])
            + (array) ($in['details'] ?? []);   // name_ar, gender, hire_date when filled (HR letters HL2)
        if ($this->store->insert($row) === false) return 'save';
        $id = $newId = $this->store->insertId();
        $this->ports->changed->changed($id, (int) $in['wp_user_id']);
        $this->restoreAccess($id, (int) $in['wp_user_id']);   // someone who left and is back on a new record (3.31.230)
        $this->ports->shifts->fromBeginning($id, (int) $in['default_shift_id']);
        if (!$this->moves->setSupervisorOnly($id, (int) $in['supervisor_id'])) return 'save';
        $details = (array) ($in['details'] ?? []);
        $this->audit->record('employee_create', 'employee', $id, $in['name'] . ' / ' . $in['domain_name']
            . ($details ? ' · ' . implode(' · ', array_map(static function ($k, $v) { return $k . ': ' . $v; }, array_keys($details), $details)) : '') . (!empty($in['from_file']) ? ' · import' : ''));
        return null;
    }

    /**
     * Saves an employee: the new shift first (3.31.119), the row, the sessions of a user who is gone, the supervisor (as a move while the chart is on),
     * the teams, the Audit Log, and the advance still owed by someone made inactive.
     *
     * @param array<string,mixed> $in the cleaned and checked form
     * @param string|null $lastDay the last working day for an inactive employee (null when active)
     * @return array{error:?string,notice:string,advance_left:float} error: where the old handler redirected with an error ('save' or 'teams')
     */
    public function update(int $id, object $old, array $in, ?string $lastDay): array
    {
        if ((int) $old->active === 0 && (int) $in['active'] === 1) {
            // Made active again: a seat of the plan's limit (licensing, phase 5).
            $r = $this->ports->seats->within('max_employees', 1, function () use ($id, $old, $in, $lastDay): array { return $this->updateNow($id, $old, $in, $lastDay); });
            return is_array($r) ? $r : ['error' => (string) $r, 'notice' => '', 'advance_left' => 0.0];
        }
        return $this->updateNow($id, $old, $in, $lastDay);
    }

    /**
     * @param array<string,mixed> $in
     * @return array{error:?string,notice:string,advance_left:float}
     */
    private function updateNow(int $id, object $old, array $in, ?string $lastDay): array
    {
        $fail = function (string $code): array { return ['error' => $code, 'notice' => '', 'advance_left' => 0.0]; };
        // Inactive: the accounts are closed first (3.31.230). One that could not be closed changes nothing else, so nobody is inactive with an open account.
        $users = [(int) $old->wp_user_id, (int) $in['wp_user_id']];
        $closed = $in['active'] ? [] : $this->closeAccounts($id, $users);
        if ($closed === null) return $fail('save');
        // A new shift here counts from today; the days before keep the old one. Saved first and checked: a shift that could not be saved changes nothing else.
        if ((int) $old->default_shift_id !== (int) $in['default_shift_id'] && $this->ports->shifts->from($id, (int) $in['default_shift_id'], $this->ports->clock->today()) !== true) {
            $this->openAgain($id, $closed);
            return $fail('save');
        }
        // default_shift_id is not written here (3.31.119): the shift history sets it under its lock.
        $fields = ['name' => $in['name'], 'domain_name' => $in['domain_name'], 'email' => $in['email'], 'wp_user_id' => $in['wp_user_id'], 'attendance_enabled' => $in['attendance_enabled'],
            'department_id' => $in['department_id'], 'active' => $in['active'], 'last_working_day' => $lastDay, 'updated_at' => $this->ports->clock->now()]
            + ($in['job_title'] !== null ? ['job_title' => $in['job_title'] !== '' ? $in['job_title'] : null] : []);
        if ($this->store->updateFields($id, $fields) === false) {
            $this->openAgain($id, $closed);
            return $fail('save');
        }
        $this->ports->changed->changed($id, (int) $in['wp_user_id']);
        // Made inactive, or linked to another WordPress user: the previous user is signed out of the app.
        if (!empty($old->wp_user_id) && (((int) $old->active === 1 && !$in['active']) || (int) $old->wp_user_id !== (int) $in['wp_user_id'])) {
            $this->ports->sessions->revoke((int) $old->wp_user_id, $in['active'] ? 'employee_unlinked' : 'employee_archived');
        }
        // The accounts (3.31.230): an active employee's opens what its role allows; an inactive one's nothing, also when it is unlinked from them here.
        if ($in['active']) {
            $this->restoreAccess($id, (int) $in['wp_user_id']);
        } else {
            $this->accessEnded($id, $users, $closed);
        }
        $oldSupervisor = $this->org->managerOf($id);
        $newSupervisor = (int) $in['supervisor_id'];
        if ($this->ports->org->enabled() && $oldSupervisor !== $newSupervisor) {
            // Kept as a move in the organization chart's history while the chart is on, with the waiting requests: all or nothing.
            $today = $this->ports->clock->today();
            $r = $this->moves->supervisorChange($id, $oldSupervisor, $newSupervisor, ['employee_id' => $id, 'from_manager_id' => $oldSupervisor, 'to_manager_id' => $newSupervisor,
                'effective_date' => $today, 'reason' => '', 'status' => 'done', 'source' => 'employees']);
            if (!$r['ok']) return $fail('save');
            $this->audit->record('org_move', 'employee', $id, $this->moves->summary($id, $oldSupervisor, $newSupervisor, $this->ports->clock->today(), '') . ($r['requests'] ? ' · ' . $r['requests'] . ' waiting approval step(s) moved' : '') . ' · employees');
        } elseif (!$this->moves->setSupervisorOnly($id, $newSupervisor)) {
            return $fail('save');
        }
        if ($this->teamService->syncEmployee($id, $in['team_ids']) !== null) return $fail('teams');
        $this->audit->record('employee_update', 'employee', $id, $in['name'] . ' / ' . $in['domain_name'] . ' / ' . $in['email'] . ' / teams=' . count($in['team_ids']));
        if ((int) $old->active !== $in['active']) {
            $this->audit->record('employee_status_change', 'employee', $id, 'Status: ' . ((int) $old->active ? 'Active' : 'Inactive') . ' -> ' . ($in['active'] ? 'Active' : 'Inactive') . ($lastDay ? ' / last working day ' . $lastDay : ''));
        }
        // Made inactive with an advance still open: the rest comes off the last month's pay.
        $left = (int) $old->active === 1 && !$in['active'] && $this->ports->advances->enabled() ? $this->ports->advances->leftFor($id) : 0.0;
        return ['error' => null, 'notice' => 'updated', 'advance_left' => $left];
    }

    /**
     * Archives an employee (inactive, with the last working day), ends the sessions of their user and audits the change. An already archived employee
     * is archived again without an audit row (quirk u).
     *
     * @return array{error:?string,notice:string,advance_left:float}
     */
    public function archive(int $id, object $row, string $lastDay): array
    {
        // Their account first, out of wp-admin and the app in a browser (3.31.230): when it cannot be closed they are not archived, and HR is told.
        $closed = $this->closeAccounts($id, [(int) $row->wp_user_id]);
        if ($closed === null || $this->store->archive($id, $lastDay, $this->ports->clock->now()) === false) {
            $this->openAgain($id, (array) $closed);
            return ['error' => 'save', 'notice' => '', 'advance_left' => 0.0];
        }
        $this->ports->changed->changed($id, 0);
        // An archived employee is signed out of the app on every device.
        if (!empty($row->wp_user_id)) $this->ports->sessions->revoke((int) $row->wp_user_id, 'employee_archived');
        $this->accessEnded($id, [(int) $row->wp_user_id], $closed);
        $old = $row->active;
        if ((int) $old !== 0) $this->audit->record('employee_status_change', 'employee', $id, 'Status: Active -> Inactive / last working day ' . $lastDay);
        // Still owing a salary advance: the rest comes off the last pay.
        $left = (int) $old !== 0 && $this->ports->advances->enabled() ? $this->ports->advances->leftFor($id) : 0.0;
        return ['error' => null, 'notice' => 'archived', 'advance_left' => $left];
    }

    /**
     * Marks the accounts of someone about to be inactive. While their employee is active the mark closes nothing. @param list<int> $userIds
     * @return list<int>|null the ones that were open until now; null: one could not be marked, and none is
     */
    private function closeAccounts(int $employeeId, array $userIds): ?array
    {
        $closed = [];
        foreach (array_unique(array_filter($userIds)) as $user) {
            $was = $this->ports->users->endAccess($user);
            if ($was === null) {
                $this->openAgain($employeeId, $closed);
                return null;
            }
            if ($was) $closed[] = $user;
        }
        return $closed;
    }

    /** They were not made inactive after all; unless they are already (an inactive employee's form, or somebody else archived them meanwhile). @param list<int> $userIds */
    private function openAgain(int $employeeId, array $userIds): void
    {
        if (!$userIds) return;
        $now = $this->store->status($employeeId);
        if (!$now || !(int) $now->active) return;
        foreach ($userIds as $user) $this->ports->users->restoreAccess($user);
    }

    /**
     * The employee is inactive now. The marks are looked at once more: while they were still active, the daily job or somebody who made them active may have taken one away.
     * @param list<int> $userIds @param list<int> $closed the ones that were open until now: the Audit Log says so
     */
    private function accessEnded(int $employeeId, array $userIds, array $closed): void
    {
        foreach (array_unique(array_filter($userIds)) as $user) $this->ports->users->endAccess($user);
        // Somebody linked to another employee who is active keeps their access.
        foreach ($closed as $user) if ($this->people->userActive($user) !== true) $this->auditEnded($employeeId, $user);
    }

    /** The roles that open nothing from now on (3.31.230). */
    private function auditEnded(int $employeeId, int $userId): void
    {
        if ($this->ports->users->isAdmin($userId)) {
            $this->audit->record('employee_access_kept', 'employee', $employeeId, 'WordPress user #' . $userId . ' is a WordPress administrator: access kept');
        } elseif ($roles = $this->ports->users->roles($userId)) {
            $this->audit->record('employee_access_ended', 'employee', $employeeId, 'WordPress user #' . $userId . ' / access ended: ' . implode(', ', $roles));
        }
    }

    /** The account of an active employee: if it was closed it opens again, and HR reads in the Audit Log which roles came back. */
    private function restoreAccess(int $employeeId, int $userId): void
    {
        if ($userId <= 0 || !$this->ports->users->restoreAccess($userId) || $this->ports->users->isAdmin($userId)) return;
        $roles = $this->ports->users->roles($userId);
        if ($roles) $this->audit->record('employee_access_restored', 'employee', $employeeId, 'WordPress user #' . $userId . ' / access back: ' . implode(', ', $roles));
    }

    /** @return int how many employees match the search (any state) */
    public function adminCount(string $search): int
    {
        return $this->store->adminCount($search);
    }

    /** @return list<object> */
    public function adminPage(string $search, int $perPage, int $offset): array
    {
        return $this->store->adminPage($search, $perPage, $offset);
    }

    /** @return list<object> every employee for the supervisor pick list */
    public function pickList(): array
    {
        return $this->store->pickList();
    }

    /** @return list<object> */
    public function pageTeams(): array
    {
        return $this->teams->pageTeams();
    }

    /** @return list<object> */
    public function pageDepartments(): array
    {
        return $this->teams->pageDepartments();
    }

    /** @return list<string> */
    public function activeTitles(): array
    {
        return $this->store->activeTitles();
    }

    /** @return list<object> */
    public function contactList(): array
    {
        return $this->store->contactList();
    }

    /** @return list<object> id and name of these teams, any state */
    public function teamNamesByIds(array $ids): array
    {
        return $this->teams->namesByIds($ids);
    }

    /** @param list<int>|null $ids @return list<object> */
    public function directory(string $search, ?array $ids): array
    {
        return $this->store->directory($search, $ids);
    }

    /** @return list<object> */
    public function activeTeams(): array
    {
        return $this->teams->activeList();
    }

    /** @return list<string> the active members of a team */
    public function teamMemberIds(int $teamId): array
    {
        return $this->teams->activeMemberIds($teamId);
    }

    public function publicProfile(int $id): ?object
    {
        return $this->store->publicProfile($id);
    }

    /** @param list<int> $ids @return list<string> */
    public function activeTeamNames(array $ids): array
    {
        return $this->teams->activeNames($ids);
    }

    /** @param list<int> $ids @return list<object> */
    public function activeTeamNameRows(array $ids): array
    {
        return $this->teams->activeNameRows($ids);
    }

    /** @return list<object> the active teams of an employee, with their managers */
    public function teamsOfWithManager(int $employeeId): array
    {
        return $this->teams->teamsOfWithManager($employeeId);
    }
}
