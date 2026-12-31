<?php
namespace WorkforceOne\Platform;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Approvals\ApprovalEngine;
use WorkforceOne\Attendance\AttendanceContext;
use WorkforceOne\Attendance\AttendanceLog;
use WorkforceOne\Attendance\AttendancePorts;
use WorkforceOne\Attendance\AutoAttendanceService;
use WorkforceOne\Attendance\Data\AttemptStore;
use WorkforceOne\Attendance\Data\AutoRuleQuery;
use WorkforceOne\Attendance\Data\CorrectionQuery;
use WorkforceOne\Attendance\Data\CorrectionStore;
use WorkforceOne\Attendance\Data\AutoRuleStore;
use WorkforceOne\Attendance\Data\TimeReportQuery;
use WorkforceOne\Attendance\Data\WordPressAttemptStore;
use WorkforceOne\Attendance\Data\WordPressAutoRuleQuery;
use WorkforceOne\Attendance\Data\WordPressAutoRuleStore;
use WorkforceOne\Attendance\Data\WordPressCorrectionQuery;
use WorkforceOne\Attendance\Data\WordPressCorrectionStore;
use WorkforceOne\Attendance\Data\WordPressTimeReportQuery;
use WorkforceOne\Attendance\CorrectionRequests;
use WorkforceOne\Attendance\EvidenceService;
use WorkforceOne\Attendance\ManualRecordService;
use WorkforceOne\Attendance\AttendanceService;
use WorkforceOne\Attendance\BreakCronService;
use WorkforceOne\Attendance\Data\WordPressEmployeeLock;
use WorkforceOne\Attendance\EmployeeLock;
use WorkforceOne\Attendance\Data\BreakStore;
use WorkforceOne\Attendance\Data\TimeLogStore;
use WorkforceOne\Attendance\Data\WordPressBreakStore;
use WorkforceOne\Attendance\Data\WordPressTimeLogStore;
use WorkforceOne\Approvals\DeadlineService;
use WorkforceOne\Approvals\ApprovalPorts;
use WorkforceOne\Approvals\ApprovalReads;
use WorkforceOne\Approvals\Data\ApprovalRequestStore;
use WorkforceOne\Approvals\Data\SubstituteStore;
use WorkforceOne\Approvals\Data\WordPressApprovalRequestStore;
use WorkforceOne\Approvals\Data\WordPressSubstituteStore;
use WorkforceOne\Approvals\SubstitutePorts;
use WorkforceOne\Approvals\SubstituteService;
use WorkforceOne\Approvals\Data\WordPressWorkflowStore;
use WorkforceOne\Approvals\Data\WorkflowStore;
use WorkforceOne\Approvals\WorkflowService;
use WorkforceOne\Licensing\Client as LicenseClient;
use WorkforceOne\Licensing\Data\SystemClock as LicenseClock;
use WorkforceOne\Licensing\Data\SystemRandom as LicenseRandom;
use WorkforceOne\Licensing\Data\WordPressHttp as LicenseHttp;
use WorkforceOne\Licensing\Data\WordPressStateStore as LicenseStateStore;
use WorkforceOne\People\Data\DepartmentStore;
use WorkforceOne\People\Data\OrgMoveStore;
use WorkforceOne\People\Data\PeopleStore;
use WorkforceOne\People\Data\ReportingStore;
use WorkforceOne\People\Data\TeamStore;
use WorkforceOne\People\Data\WordPressDepartmentStore;
use WorkforceOne\People\Data\WordPressOrgMoveStore;
use WorkforceOne\People\Data\WordPressPeopleStore;
use WorkforceOne\People\Data\WordPressReportingStore;
use WorkforceOne\People\Data\WordPressTeamStore;
use WorkforceOne\People\DepartmentService;
use WorkforceOne\People\EmployeeDetailsService;
use WorkforceOne\People\EmployeeImportService;
use WorkforceOne\People\EmployeeService;
use WorkforceOne\People\OrgDirectory;
use WorkforceOne\People\OrgImportService;
use WorkforceOne\People\OrgMoveService;
use WorkforceOne\People\PeopleDirectory;
use WorkforceOne\People\PeoplePorts;
use WorkforceOne\People\ProfileService;
use WorkforceOne\People\ReportingService;
use WorkforceOne\People\TeamService;
use WorkforceOne\Schedule\Data\PlannerPeopleStore;
use WorkforceOne\Schedule\Data\ScheduleDayStore;
use WorkforceOne\Schedule\Data\WordPressPlannerPeopleStore;
use WorkforceOne\Schedule\Data\WordPressScheduleDayStore;
use WorkforceOne\Schedule\PlanApplyService;
use WorkforceOne\Schedule\ScheduleDayService;
use WorkforceOne\Schedule\ScheduleNotifier;
use WorkforceOne\Schedule\WeekLockService;
use WorkforceOne\Schedule\ScheduleChangePorts;
use WorkforceOne\Schedule\ScheduleChangeService;
use WorkforceOne\Schedule\Data\ScheduleChangeSchema;
use WorkforceOne\Schedule\Data\ScheduleChangeStore;
use WorkforceOne\Schedule\Data\WordPressScheduleChangeStore;
use WorkforceOne\Reports\Data\OfficeDaysStore;
use WorkforceOne\Reports\Data\WordPressOfficeDaysStore;
use WorkforceOne\Announcements\Data\AnnouncementQuery;
use WorkforceOne\Announcements\Data\AnnouncementStore;
use WorkforceOne\Announcements\Data\WordPressAnnouncementQuery;
use WorkforceOne\Announcements\Data\WordPressAnnouncementStore;
use WorkforceOne\Journey\Data\JourneyStore;
use WorkforceOne\Journey\Data\WordPressJourneyStore;
use WorkforceOne\HrLetters\Data\LetterQuery;
use WorkforceOne\Requests\Data\HubReportQuery;
use WorkforceOne\Requests\Data\WordPressHubReportQuery;
use WorkforceOne\Leave\Data\LeaveDayQuery;
use WorkforceOne\Leave\Data\LeaveFileStore;
use WorkforceOne\Leave\Data\WordPressLeaveFileStore;
use WorkforceOne\Leave\Data\WordPressLeaveDayQuery;
use WorkforceOne\Leave\Data\LeaveHolidayStore;
use WorkforceOne\Leave\Data\WordPressLeaveHolidayStore;
use WorkforceOne\Leave\HolidayRefundPorts;
use WorkforceOne\Platform\Data\CompleteRead;
use WorkforceOne\Platform\Data\WordPressWholeSave;
use WorkforceOne\Messages\Data\CatalogFiles;
use WorkforceOne\Messages\Data\MessageOverrideStore;
use WorkforceOne\Messages\Data\WordPressMessageOverrideStore;
use WorkforceOne\Messages\MessageCatalog;
use WorkforceOne\Messages\MessageOverrideService;
use WorkforceOne\Leave\LeaveReturnPorts;
use WorkforceOne\Leave\LeaveReturnService;
use WorkforceOne\Leave\Data\ChangedDaysQuery;
use WorkforceOne\Leave\Data\LeaveReturnStore;
use WorkforceOne\Leave\Data\WordPressChangedDaysQuery;
use WorkforceOne\Leave\Data\WordPressLeaveReturnStore;
use WorkforceOne\Leave\HolidayRefundService;
use WorkforceOne\Leave\LimitPorts;
use WorkforceOne\Leave\LimitService;
use WorkforceOne\Leave\Data\LeaveAwayQuery;
use WorkforceOne\Leave\Data\LeaveLimitStore;
use WorkforceOne\Leave\Data\WordPressLeaveAwayQuery;
use WorkforceOne\Leave\Data\WordPressLeaveLimitStore;
use WorkforceOne\HrLetters\Data\LetterSchema;
use WorkforceOne\HrLetters\Data\LetterStore;
use WorkforceOne\HrLetters\Data\WordPressLetterQuery;
use WorkforceOne\HrLetters\Data\WordPressLetterStore;
use WorkforceOne\HrLetters\LetterDecisions;
use WorkforceOne\HrLetters\LetterIssuer;
use WorkforceOne\HrLetters\LetterPorts;
use WorkforceOne\HrLetters\LetterRequests;
use WorkforceOne\Support\SchemaCheck;
use WorkforceOne\WhatsApp\Data\WhatsAppStore;
use WorkforceOne\WhatsApp\Data\WordPressWhatsAppStore;

if (!defined('ABSPATH')) exit;

/**
 * The layered modules' services for one site (docs/tasks/layered-modules.md, 3.31.127): one explicit method per service,
 * built when first asked for. The plugin object is never passed in: what the services need from the rest of the plugin
 * comes as ports. One container per table prefix (the plugin keeps them), as the notifications inbox.
 */
final class Services
{
    /** @var \wpdb */
    private $db;
    /** @var AuditLog */
    private $audit;
    /** @var Clock */
    private $clock;
    /** @var PeoplePorts */
    private $peoplePorts;
    /** @var OnceClaim */
    private $claim;
    /** @var ScheduleNotifier */
    private $scheduleNotifier;
    /** @var Transaction */
    private $tx;
    /** @var Permissions */
    private $permissions;
    /** @var ApprovalPorts */
    private $approvalPorts;
    /** @var SubstitutePorts */
    private $substitutePorts;
    /** @var AttendancePorts */
    private $attendancePorts;
    /** @var LetterPorts|null */
    private $letterPorts;
    /** @var HolidayRefundPorts|null */
    private $holidayRefundPorts;
    /** @var LeaveReturnPorts|null */
    private $leaveReturnPorts;
    /** @var ScheduleChangePorts|null */
    private $scheduleChangePorts;
    /** @var LimitPorts|null */
    private $limitPorts;
    /** @var WholeSave|null */
    private $wholeSave;
    /** @var callable|null (string $table) a table that every site has is gone (3.31.231) */
    private $onTableGone;
    /** @var array<string,string> the plugin's table names (by short name), where the old code used them */
    private $tables;
    /** @var array<string,object> */
    private $made = [];

    /** @param array<string,string> $tables */
    public function __construct(\wpdb $db, array $tables, AuditLog $audit, Clock $clock, PeoplePorts $peoplePorts, OnceClaim $claim, ScheduleNotifier $scheduleNotifier,
        Transaction $tx, Permissions $permissions, ApprovalPorts $approvalPorts, SubstitutePorts $substitutePorts, AttendancePorts $attendancePorts, ?LetterPorts $letterPorts = null,
        ?HolidayRefundPorts $holidayRefundPorts = null, ?LeaveReturnPorts $leaveReturnPorts = null, ?ScheduleChangePorts $scheduleChangePorts = null, ?LimitPorts $limitPorts = null,
        ?WholeSave $wholeSave = null, ?callable $onTableGone = null)
    {
        $this->wholeSave = $wholeSave;
        $this->onTableGone = $onTableGone;
        $this->limitPorts = $limitPorts;
        $this->scheduleChangePorts = $scheduleChangePorts;
        $this->leaveReturnPorts = $leaveReturnPorts;
        $this->holidayRefundPorts = $holidayRefundPorts;
        $this->letterPorts = $letterPorts;
        $this->attendancePorts = $attendancePorts;
        $this->substitutePorts = $substitutePorts;
        $this->db = $db;
        $this->tables = $tables;
        $this->audit = $audit;
        $this->clock = $clock;
        $this->peoplePorts = $peoplePorts;
        $this->claim = $claim;
        $this->scheduleNotifier = $scheduleNotifier;
        $this->tx = $tx;
        $this->permissions = $permissions;
        $this->approvalPorts = $approvalPorts;
    }

    /** Saves that belong together, also when the connection is lost on the way (3.31.227): one for the whole request, as it knows whether one is open. */
    public function wholeSave(): WholeSave
    {
        if ($this->wholeSave === null) $this->wholeSave = new WordPressWholeSave($this->db);
        return $this->wholeSave;
    }

    /** Reads that decide money (3.31.228): whether one of them failed. A new one each time: one inside another each look at their own statements. */
    public function completeRead(): CompleteRead
    {
        return new CompleteRead($this->db, array_merge(SchemaCheck::MONEY, SchemaCheck::MONEY_MADE), $this->onTableGone);
    }

    public function peopleStore(): PeopleStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressPeopleStore($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function reportingStore(): ReportingStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressReportingStore($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function departmentStore(): DepartmentStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressDepartmentStore($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function teamStore(): TeamStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressTeamStore($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** Who the employees are (3.31.133): the people module's reads, also the Platform\People port the Schedule services use. */
    public function people(): PeopleDirectory
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new PeopleDirectory($this->peopleStore(), $this->peoplePorts->memo);
        return $this->made[__FUNCTION__];
    }

    /** Licensing, phase 4 (3.31.197): one check with Workforce One HQ, observe only. */
    public function licensing(): LicenseClient
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new LicenseClient(new LicenseHttp(), new LicenseStateStore(), new LicenseClock(), new LicenseRandom());
        return $this->made[__FUNCTION__];
    }

    /** Who reports to whom, and who manages what (3.31.133). */
    public function org(): OrgDirectory
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new OrgDirectory($this->peopleStore(), $this->reportingStore(), $this->departmentStore(), $this->teamStore());
        return $this->made[__FUNCTION__];
    }

    public function orgMoveStore(): OrgMoveStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressOrgMoveStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Reporting lines, written (3.31.134). */
    public function reporting(): ReportingService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new ReportingService($this->reportingStore(), $this->peoplePorts->clock);
        return $this->made[__FUNCTION__];
    }

    /** The org chart's moves (3.31.134). */
    public function orgMoves(): OrgMoveService
    {
        if (!isset($this->made[__FUNCTION__])) {
            $this->made[__FUNCTION__] = new OrgMoveService($this->orgMoveStore(), $this->reporting(), $this->people(), $this->org(), $this->tx, $this->audit, $this->peoplePorts);
        }
        return $this->made[__FUNCTION__];
    }

    /** The managers import (3.31.134). */
    public function orgImport(): OrgImportService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new OrgImportService($this->peopleStore(), $this->org(), $this->orgMoves(), $this->audit, $this->peoplePorts);
        return $this->made[__FUNCTION__];
    }

    /** The departments page (3.31.134). */
    public function departments(): DepartmentService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new DepartmentService($this->departmentStore(), $this->teamStore(), $this->people(), $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** The teams page, and the teams of one employee (3.31.134). */
    public function teams(): TeamService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new TeamService($this->teamStore(), $this->departmentStore(), $this->peopleStore(), $this->people(), $this->tx, $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** Adding, updating and archiving employees, and the Employees page's reads (3.31.135). */
    public function employees(): EmployeeService
    {
        if (!isset($this->made[__FUNCTION__])) {
            $this->made[__FUNCTION__] = new EmployeeService($this->peopleStore(), $this->departmentStore(), $this->teamStore(), $this->people(), $this->org(), $this->orgMoves(), $this->teams(), $this->audit, $this->peoplePorts);
        }
        return $this->made[__FUNCTION__];
    }

    /** New employees from a previewed file (3.32.7). */
    public function employeeImport(): EmployeeImportService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new EmployeeImportService($this->peopleStore(), $this->employees(), $this->audit, $this->peoplePorts);
        return $this->made[__FUNCTION__];
    }

    /** An employee's details for letters (HR letters HL2): saved on the profile or from a previewed file. */
    public function employeeDetails(): EmployeeDetailsService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new EmployeeDetailsService($this->peopleStore(), $this->audit, $this->peoplePorts);
        return $this->made[__FUNCTION__];
    }

    /** The signed-in employee's profile picture (3.31.135). */
    public function profiles(): ProfileService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new ProfileService($this->peopleStore());
        return $this->made[__FUNCTION__];
    }

    public function timeLogStore(): TimeLogStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressTimeLogStore($this->db, (string) ($this->tables['time_logs'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function breakStore(): BreakStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressBreakStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** What the attendance log says (3.31.136): today's events, the last location, the shift state, the break reads. */
    public function attendanceLog(): AttendanceLog
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new AttendanceLog($this->timeLogStore(), $this->breakStore());
        return $this->made[__FUNCTION__];
    }

    public function employeeLock(): EmployeeLock
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressEmployeeLock($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Records Sign In / Sign Out and breaks for this request (3.31.137). Built fresh on each call: $site holds the request's closures. @param array<string,callable> $site */
    public function attendance(array $site): AttendanceService
    {
        $gate = $this->attendancePorts->subscription;
        $site += ['subscriptionOpen' => function () use ($gate) { return $gate->attendanceOpen(); }];
        return new AttendanceService(AttendanceContext::assemble($site, $this->timeLogStore(), $this->breakStore(), $this->employeeLock(), $this->attendancePorts->idempotency));
    }

    public function autoRuleStore(): AutoRuleStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressAutoRuleStore($this->db);
        return $this->made[__FUNCTION__];
    }

    public function attemptStore(): AttemptStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressAttemptStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Sign In evidence (3.31.139): refused and unsent attempts, the offline report's checks, photos, the daily cleanup and a day's timeline. */
    public function evidence(): EvidenceService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new EvidenceService($this->attemptStore(), $this->timeLogStore(), $this->attendancePorts->evidence, $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** The Sign In / Out report's reads (3.31.139). */
    public function timeReport(): TimeReportQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressTimeReportQuery($this->db, (string) ($this->tables['time_logs'] ?? ''), (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function correctionStore(): CorrectionStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressCorrectionStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The correction pages' reads (3.31.140). */
    public function correctionQuery(): CorrectionQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressCorrectionQuery($this->db, (string) ($this->tables['employees'] ?? ''), (string) ($this->tables['time_logs'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** HR letters (HL3): the table of this container's prefix (the upgrade step). */
    public function letterSchema(): void
    {
        LetterSchema::create($this->db);
    }

    public function letterStore(): LetterStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLetterStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The HR letters' reads with the employees (HL3). */
    public function letterQuery(): LetterQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLetterQuery($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** The Requests Hub's Reports tab (3.31.159): every request in every status. */
    public function hubReportQuery(): HubReportQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressHubReportQuery($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** The type of each day of approved leave (3.31.152, the Attendance page's Leave type). */
    public function leaveDays(): LeaveDayQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveDayQuery($this->db);
        return $this->made[__FUNCTION__];
    }

    public function leaveHolidayStore(): LeaveHolidayStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveHolidayStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The edited texts of System messages (3.31.166), one option. */
    public function messageStore(): MessageOverrideStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressMessageOverrideStore();
        return $this->made[__FUNCTION__];
    }

    /** The shipped catalog and translations System messages lists from (read only when asked). */
    public function messageFiles(): CatalogFiles
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new CatalogFiles(dirname(__DIR__, 2) . '/languages');
        return $this->made[__FUNCTION__];
    }

    public function messageCatalog(): MessageCatalog
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new MessageCatalog($this->messageFiles()->catalog(), $this->messageFiles()->arabic());
        return $this->made[__FUNCTION__];
    }

    /** Saving and resetting edited texts (3.31.166). */
    public function messages(): MessageOverrideService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new MessageOverrideService($this->messageStore(), $this->audit);
        return $this->made[__FUNCTION__];
    }

    /** Company holidays charged as leave (3.31.162): the report and giving the days back. */
    public function leaveHolidays(): HolidayRefundService
    {
        if (!isset($this->made[__FUNCTION__])) {
            if (!$this->holidayRefundPorts) throw new \LogicException('Leave holidays: no ports were given');
            $this->made[__FUNCTION__] = new HolidayRefundService($this->leaveHolidayStore(), $this->holidayRefundPorts, $this->wholeSave(), $this->audit, $this->clock);
        }
        return $this->made[__FUNCTION__];
    }

    public function leaveReturnStore(): LeaveReturnStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveReturnStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The report "Changed leave days" (Leave return). */
    public function leaveChangedDays(): ChangedDaysQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressChangedDaysQuery($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Leave return and cancellations (3.31.161, layered in 3.31.164). */
    public function leaveReturns(): LeaveReturnService
    {
        if (!isset($this->made[__FUNCTION__])) {
            if (!$this->leaveReturnPorts) throw new \LogicException('Leave return: no ports were given');
            $this->made[__FUNCTION__] = new LeaveReturnService($this->leaveReturnStore(), $this->leaveReturnPorts, $this->scheduleDays(), $this->wholeSave(), $this->audit, $this->clock);
        }
        return $this->made[__FUNCTION__];
    }

    public function leaveLimitStore(): LeaveLimitStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveLimitStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Who is on leave between two days, waiting leaves too (3.31.226). */
    public function leaveAway(): LeaveAwayQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveAwayQuery($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** The most people away on one day, and closed days (3.31.226). */
    public function leaveLimits(): LimitService
    {
        if (!isset($this->made[__FUNCTION__])) {
            if (!$this->limitPorts) throw new \LogicException('Leave limits: no ports were given');
            $this->made[__FUNCTION__] = new LimitService($this->leaveLimitStore(), $this->leaveAway(), $this->limitPorts, $this->audit);
        }
        return $this->made[__FUNCTION__];
    }

    private function letterPorts(): LetterPorts
    {
        if (!$this->letterPorts) throw new \LogicException('HR letters: no ports were given');
        return $this->letterPorts;
    }

    /** HR letters (HL3): making, uploading, regenerating, previewing and downloading a letter. */
    public function letterIssuer(): LetterIssuer
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new LetterIssuer($this->letterStore(), $this->letterQuery(), $this->letterPorts(), $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** HR letters (HL3): the employee's request and withdrawal, HR's letter for an employee. */
    public function letterRequests(): LetterRequests
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new LetterRequests($this->letterStore(), $this->letterIssuer(), $this->letterPorts(), $this->tx, $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** HR letters (HL3): the decisions, ready to collect, cancel. */
    public function letterDecisions(): LetterDecisions
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new LetterDecisions($this->letterStore(), $this->letterIssuer(), $this->letterPorts(), $this->tx, $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** Attendance correction requests (3.31.143): a new request, HR's own correction, the employee's withdrawal and the end-of-day reminder. */
    public function correctionRequests(): CorrectionRequests
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new CorrectionRequests($this->correctionStore(), $this->correctionQuery(), $this->attendancePorts->corrections, $this->tx, $this->audit, $this->clock, $this->attendancePorts->subscription);
        return $this->made[__FUNCTION__];
    }

    /** The Auto Attendance page's rule list (3.31.139). */
    public function autoRuleQuery(): AutoRuleQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressAutoRuleQuery($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** Auto Attendance (3.31.138): the tick, one automatic event, the bulk Sign Out and the rules page's saves. */
    public function autoAttendance(): AutoAttendanceService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new AutoAttendanceService($this->autoRuleStore(), $this->timeLogStore(), $this->breakStore(), $this->employeeLock(), $this->scheduleDays(), $this->people(), $this->attendancePorts->site, $this->audit, $this->clock, $this->attendancePorts->subscription);
        return $this->made[__FUNCTION__];
    }

    /** The Sign In / Out report's manual add, edit and Reset Day (3.31.138). */
    public function manualRecords(): ManualRecordService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new ManualRecordService($this->timeLogStore(), $this->breakStore(), $this->scheduleDays(), $this->people(), $this->attendancePorts->site, $this->attendancePorts->manual, $this->audit, $this->attendancePorts->subscription);
        return $this->made[__FUNCTION__];
    }

    /** The reminder and the manager alert of a break (3.31.137). */
    public function breakCron(): BreakCronService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new BreakCronService($this->breakStore(), $this->attendancePorts->site);
        return $this->made[__FUNCTION__];
    }

    public function scheduleDayStore(): ScheduleDayStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressScheduleDayStore($this->db, (string) ($this->tables['schedule'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function scheduleDays(): ScheduleDayService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new ScheduleDayService($this->scheduleDayStore(), $this->people(), $this->scheduleNotifier, $this->audit, $this->clock);
        return $this->made[__FUNCTION__];
    }

    /** WhatsApp's contacts, outbox and received messages (3.31.178). */
    public function whatsApp(): WhatsAppStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressWhatsAppStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The saved results of the office days report (3.31.221). */
    public function officeDays(): OfficeDaysStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressOfficeDaysStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The company announcements' tables (3.31.205). */
    public function announcements(): AnnouncementStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressAnnouncementStore($this->db);
        return $this->made[__FUNCTION__];
    }

    public function announcementQuery(): AnnouncementQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressAnnouncementQuery($this->db, (string) ($this->tables['employees'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    /** The employee journey's tables (3.31.222). */
    public function journey(): JourneyStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressJourneyStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The files attached to leave requests (3.31.174). */
    public function leaveFiles(): LeaveFileStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressLeaveFileStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** The schedule planner's people (3.31.170). */
    public function plannerPeople(): PlannerPeopleStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressPlannerPeopleStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Applying the schedule planner's draft (3.31.170). */
    public function planApply(): PlanApplyService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new PlanApplyService($this->scheduleDayStore(), $this->scheduleNotifier, $this->audit, $this->clock, $this->tx);
        return $this->made[__FUNCTION__];
    }

    /** The schedule change request tables (3.31.169): an upgrade step. */
    public function scheduleChangeSchema(): void
    {
        ScheduleChangeSchema::create($this->db);
    }

    public function scheduleChangeStore(): ScheduleChangeStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressScheduleChangeStore($this->db);
        return $this->made[__FUNCTION__];
    }

    /** Schedule change requests (3.31.169). */
    public function scheduleChanges(): ScheduleChangeService
    {
        if (!isset($this->made[__FUNCTION__])) {
            if (!$this->scheduleChangePorts) throw new \LogicException('Schedule change requests: no ports were given');
            $this->made[__FUNCTION__] = new ScheduleChangeService($this->scheduleChangeStore(), $this->scheduleChangePorts, $this->scheduleDays(), $this->tx, $this->audit, $this->clock);
        }
        return $this->made[__FUNCTION__];
    }

    public function weekLock(): WeekLockService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WeekLockService($this->scheduleDayStore(), $this->scheduleNotifier, $this->audit, $this->claim);
        return $this->made[__FUNCTION__];
    }

    public function approvalRequestStore(): ApprovalRequestStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressApprovalRequestStore($this->db);
        return $this->made[__FUNCTION__];
    }

    public function workflowStore(): WorkflowStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressWorkflowStore($this->db);
        return $this->made[__FUNCTION__];
    }

    public function approvals(): ApprovalEngine
    {
        if (!isset($this->made[__FUNCTION__])) {
            $p = $this->approvalPorts;
            $this->made[__FUNCTION__] = new ApprovalEngine($this->approvalRequestStore(), $this->workflowStore(), $this->tx, $p->policy, $p->directory,
                $this->substitutes(), $p->notifier, $p->after, $this->audit, $this->clock, $this->permissions);
        }
        return $this->made[__FUNCTION__];
    }

    public function approvalDeadlines(): DeadlineService
    {
        if (!isset($this->made[__FUNCTION__])) {
            $p = $this->approvalPorts;
            $this->made[__FUNCTION__] = new DeadlineService($this->approvalRequestStore(), $p->policy, $p->directory, $p->deadlines, $this->audit, $this->clock);
        }
        return $this->made[__FUNCTION__];
    }

    public function substituteStore(): SubstituteStore
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WordPressSubstituteStore($this->db);
        return $this->made[__FUNCTION__];
    }

    public function substitutes(): SubstituteService
    {
        if (!isset($this->made[__FUNCTION__])) {
            $this->made[__FUNCTION__] = new SubstituteService($this->substituteStore(), $this->approvalRequestStore(), $this->approvalPorts->directory,
                $this->substitutePorts, $this->approvalPorts->after, $this->audit, $this->clock);
        }
        return $this->made[__FUNCTION__];
    }

    public function auditReads(): \WorkforceOne\Platform\AuditReads
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new \WorkforceOne\Platform\Data\WordPressAuditReads($this->db, (string) ($this->tables['audit'] ?? ''));
        return $this->made[__FUNCTION__];
    }

    public function approvalReads(): ApprovalReads
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new ApprovalReads($this->approvalRequestStore());
        return $this->made[__FUNCTION__];
    }

    /** What a person decided, for "Your last decisions" (3.31.203). */
    public function decisionQuery(): \WorkforceOne\Approvals\Data\DecisionQuery
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new \WorkforceOne\Approvals\Data\WordPressDecisionQuery($this->db);
        return $this->made[__FUNCTION__];
    }

    public function workflows(): WorkflowService
    {
        if (!isset($this->made[__FUNCTION__])) $this->made[__FUNCTION__] = new WorkflowService($this->workflowStore(), $this->tx, $this->clock);
        return $this->made[__FUNCTION__];
    }
}
