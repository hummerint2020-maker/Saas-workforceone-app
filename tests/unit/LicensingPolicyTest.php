<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Api\Routes;
use WorkforceOne\Licensing\CronPolicy;
use WorkforceOne\Licensing\Policy;
use WorkforceOne\Support\Lifecycle;

/** Licensing, phase 5: what each mode allows (docs/tasks/licensing-enforce.md §4.2 and §5). Deny by default. */
final class LicensingPolicyTest extends TestCase
{
    public function testFullAllowsEverything(): void
    {
        $this->assertTrue(Policy::allowsAction('full', 'ews_employee_save'));
        $this->assertTrue(Policy::allowsAction('full', ['x']));
        $this->assertTrue(Policy::allowsRoute('full', 'POST', '/corrections'));
    }

    public function testDenyByDefault(): void
    {
        foreach (['limited', 'blocked', 'setup'] as $mode) {
            $this->assertFalse(Policy::allowsAction($mode, 'ews_brand_new_action'), $mode);
            $this->assertFalse(Policy::allowsAction($mode, ['ews31_time_event']), 'an array is refused');
            $this->assertFalse(Policy::allowsAction($mode, null));
            $this->assertTrue(Policy::allowsAction($mode, 'ews_license_refresh'), 'Ask HQ now works in every mode');
            $this->assertTrue(Policy::allowsAction($mode, 'woocommerce_save'), 'other plugins are not judged');
        }
        $this->assertFalse(Policy::allowsAction('whatever', 'ews31_time_event'), 'an unknown mode allows only ALWAYS');
    }

    public function testLimitedKeepsAttendanceAndPausesChanges(): void
    {
        foreach (['ews31_time_event', 'ews_break_start', 'ews_break_resume', 'ews_offline_press', 'ews_presence_qr_signin', 'ews_dw_self',
                  'ews31_report_download', 'ews_payroll_export', 'ews_notification_read', 'ews_profile_password_change'] as $a) {
            $this->assertTrue(Policy::allowsAction('limited', $a), $a);
        }
        foreach (['ews_leave_request', 'ews_overtime_request', 'ews_correction_request', 'ews31_att_single', 'ews_dw_worker_add',
                  'ews31_report_email', 'ews_profile_photo_save', 'ews_poll_vote', 'ews_kudos_submit', 'ews_features_save'] as $a) {
            $this->assertFalse(Policy::allowsAction('limited', $a), $a);
        }
        // Writes allowed on purpose: the user's own view state and account, and the manager's presence check.
        $ownWrites = ['ews_presence_request', 'ews_report_view_save', 'ews_report_view_delete', 'ews_profile_theme_save'];
        foreach (array_diff(Policy::actions('limited'), $ownWrites, Policy::PLANNING) as $a) {
            $this->assertDoesNotMatchRegularExpression('/(^|_)(save|delete|decide|decision|import|request|respond|approve|reject)$/', $a, 'no write slipped into the limited list: ' . $a);
        }
    }

    /** 3.32.5: without a planned day nobody signs in, so the schedule is planned in limited mode; the list is exactly this. */
    public function testTheScheduleIsPlannedInLimited(): void
    {
        $this->assertSame(['ews31_att_grid_save', 'ews31_att_preview', 'ews31_att_import', 'ews_sp_plan', 'ews_sp_edit', 'ews_sp_refresh', 'ews_sp_discard', 'ews_sp_apply'], Policy::PLANNING);
        foreach (Policy::PLANNING as $a) {
            $this->assertTrue(Policy::allowsAction('limited', $a), $a);
            foreach (['blocked', 'setup'] as $m) $this->assertFalse(Policy::allowsAction($m, $a), $a . ' ' . $m);
        }
        foreach (['ews31_att_single', 'ews_schedule_change_request', 'ews_schedule_change_decide', 'ews_swap_create', 'ews_shift_period_save', 'ews31_shifts_save', 'ews31_working_days_save',
                  'ews31_schedule_config_save', 'ews31_general_leave_save', 'ews_sp_ask', 'ews_sp_undo', 'ews_sp_employee_save', 'ews31_leave_save', 'ews31_time_save'] as $a) {
            $this->assertFalse(Policy::allowsAction('limited', $a), $a);
        }
    }

    /** 3.32.0: announcements came from the main version: reading goes on, writing and sending is paused. */
    public function testAnnouncements(): void
    {
        foreach (['ews_announce_file', 'ews_announce_confirm', 'ews_announce_export'] as $a) $this->assertTrue(Policy::allowsAction('limited', $a), $a);
        foreach (['save', 'send', 'edit', 'withdraw', 'times', 'pause', 'resume', 'discard', 'remind', 'pick'] as $a) $this->assertFalse(Policy::allowsAction('limited', 'ews_announce_' . $a), $a);
        $this->assertTrue(Policy::allowsAction('blocked', 'ews_announce_export'));
        $this->assertFalse(Policy::allowsAction('blocked', 'ews_announce_confirm'));
        $this->assertTrue(CronPolicy::runs('ews_announce_send', 'limited'), 'one being sent is finished');
        $this->assertFalse(CronPolicy::runs('ews_announce_tick', 'limited'), 'no new one goes out');
        $this->assertFalse(CronPolicy::runs('ews_announce_send', 'blocked'));
    }

    /** The main version's 3.31.219 and 3.31.220 (3.32.1, docs/tasks/sync-3.32.0.md). */
    public function testTheMonthBadgeAndTheOfficeDaysReport(): void
    {
        foreach (['limited', 'blocked'] as $m) $this->assertTrue(Policy::allowsAction($m, 'ews_office_days_export'), $m);
        $this->assertTrue(CronPolicy::runs('ews_achievements_month_tick', 'limited'), 'like the badges a Sign Out gives');
        $this->assertFalse(CronPolicy::runs('ews_achievements_month_tick', 'blocked'));
        $this->assertContains('office_days', \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_office_days']));
    }

    /** The main version's 3.31.221 to 3.31.223 (3.32.3, docs/tasks/sync-3.32.0.md): what is saved stays open to read, every change waits. */
    public function testSavedResultsAndTheEmployeeJourney(): void
    {
        foreach (['ews_office_days_save', 'ews_office_days_delete', 'ews_journey_open', 'ews_journey_tick', 'ews_journey_remind', 'ews_journey_groups'] as $a) {
            foreach (['limited', 'blocked', 'setup'] as $m) $this->assertFalse(Policy::allowsAction($m, $a), $a . ' ' . $m);
        }
        foreach (['limited', 'blocked', 'setup'] as $m) $this->assertFalse(CronPolicy::runs('ews_journey_tick', $m), 'nobody is reminded of what cannot be done: ' . $m);
        $this->assertSame(['journey'], \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_journey']));
    }

    /** The main version's 3.31.224 (3.32.4, docs/tasks/sync-3.32.0.md): the leaving waits like the rest of the journey, and like archiving in Employees. */
    public function testTheLeavingWaits(): void
    {
        foreach (['ews_journey_leave', 'ews_journey_told', 'ews_journey_stay', 'ews_journey_review', 'ews31_employee_archive'] as $a) {
            foreach (['limited', 'blocked', 'setup'] as $m) $this->assertFalse(Policy::allowsAction($m, $a), $a . ' ' . $m);
        }
    }

    /** The main version's 3.31.226 (3.32.8, docs/tasks/sync-3.32.0.md): limits, closed days and the question the leave form asks wait, as a new leave does. */
    public function testLeaveLimitsWait(): void
    {
        foreach (['ews_leave_days', 'ews_leave_limit_save', 'ews_leave_limits_rows', 'ews_leave_limit_delete', 'ews_vacation_request_create', 'ews_vacation_request_respond', 'ews_admin_leave_record'] as $a) {
            foreach (['limited', 'blocked', 'setup'] as $m) $this->assertFalse(Policy::allowsAction($m, $a), $a . ' ' . $m);
        }
        $this->assertSame(['leave_limits'], \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_leave_limits']));
    }

    /** Every admin-post action of the plugin is allowed or refused in limited mode on purpose: a new one that nobody decided on fails here. */
    public function testEveryActionWasDecided(): void
    {
        $found = self::registeredActions();
        $this->assertGreaterThan(200, count($found));
        $lines = explode("\n", trim((string) file_get_contents(__DIR__ . '/../fixtures/limited-paused-actions.txt')));
        $paused = array_values(array_filter($lines, static function (string $l): bool { return $l !== '' && $l[0] !== '#'; }));
        $this->assertSame([], array_values(array_diff($found, Policy::actions('limited'), $paused)), 'allow it in Licensing\\Policy, or add it to tests/fixtures/limited-paused-actions.txt');
        $this->assertSame([], array_values(array_intersect($paused, Policy::actions('limited'))), 'a paused action is not allowed too');
        $this->assertSame([], array_values(array_diff($paused, $found)), 'every paused action exists');
        $this->assertSame([], array_values(array_diff(Policy::actions('limited'), $found)), 'every allowed action exists');
    }

    /** The admin-post actions the code registers, written whole or in a loop over a list. @return list<string> */
    private static function registeredActions(): array
    {
        $found = [];
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() !== 'php' || strpos($f->getPathname(), '/languages/') !== false) continue;
            $code = (string) file_get_contents($f->getPathname());
            preg_match_all('/add_action\(\s*\'admin_post_(?:nopriv_)?(ews\w*)\'\s*,/', $code, $m);
            foreach ($m[1] as $a) $found[$a] = true;
            $built = preg_match_all('/add_action\(\s*\'admin_post_(?!nopriv_)\w*\'\s*\./', $code);
            // foreach (['x', 'k' => 'y'] as $m => $a) add_action('admin_post_ews_' . $a, …)
            $n = preg_match_all('/foreach\s*\(\s*\[([^\]]+)\]\s*as\s*(?:\$\w+\s*=>\s*)?(\$\w+)\s*\)\s*\{?\s*add_action\(\s*\'admin_post_(\w+)\'\s*\.\s*\2\s*,/', $code, $m, PREG_SET_ORDER);
            foreach ($m as $x) {
                preg_match_all('/(?:\'\w+\'\s*=>\s*)?\'(\w+)\'/', $x[1], $items);
                foreach ($items[1] as $a) $found[$x[3] . $a] = true;
            }
            if ($n !== $built) throw new \RuntimeException('an action name built in a way this test cannot read: ' . $f->getFilename());
        }
        $found = array_keys($found);
        sort($found);
        return $found;
    }

    public function testBlockedKeepsOnlyTheExports(): void
    {
        $this->assertTrue(Policy::allowsAction('blocked', 'ews31_time_csv'));
        $this->assertFalse(Policy::allowsAction('blocked', 'ews31_time_event'), 'no attendance while suspended');
        $this->assertSame(Policy::ALWAYS, Policy::actions('setup'));
    }

    public function testListsAreWellFormed(): void
    {
        $all = array_merge(Policy::actions('limited'), Policy::actions('blocked'));
        foreach ($all as $a) {
            $this->assertTrue(Policy::isOwnAction($a), $a);
        }
        $limited = Policy::actions('limited');
        $this->assertSame(count($limited), count(array_unique($limited)), 'no duplicates');
    }

    public function testRest(): void
    {
        $routes = array_map(static function (array $r): string { return strtoupper($r['methods']) . ' ' . $r['path']; }, Routes::table());
        foreach (array_merge(Policy::REST_LIMITED, Policy::REST_CLOSED) as $r) {
            $this->assertContains($r, $routes, 'every listed route exists');
        }
        $this->assertTrue(Policy::allowsRoute('limited', 'get', '/me'));
        $this->assertTrue(Policy::allowsRoute('limited', 'POST', '/face/verify'));
        $this->assertFalse(Policy::allowsRoute('limited', 'POST', '/corrections'));
        $this->assertTrue(Policy::allowsRoute('blocked', 'GET', '/meta'));
        $this->assertFalse(Policy::allowsRoute('blocked', 'GET', '/me'), 'suspended: no data over the API');
        $this->assertFalse(Policy::allowsRoute('setup', 'POST', '/auth/login'));
    }

    public function testCron(): void
    {
        foreach (Lifecycle::CRON_HOOKS as $hook) {
            $this->assertArrayHasKey($hook, CronPolicy::RUNS, 'every scheduled job has a row: ' . $hook);
            $this->assertTrue(CronPolicy::runs($hook, 'full'));
        }
        foreach (['limited', 'blocked', 'setup'] as $mode) {
            $this->assertTrue(CronPolicy::runs('ews_license_tick', $mode), 'the way back always runs');
            $this->assertFalse(CronPolicy::runs('ews_unknown_tick', $mode), 'deny by default');
            $this->assertFalse(CronPolicy::runs('ews_tasks_tick', $mode));
        }
        $this->assertTrue(CronPolicy::runs('ews_auto_attendance_tick', 'limited'));
        $this->assertFalse(CronPolicy::runs('ews_auto_attendance_tick', 'blocked'));
    }

    public function testCapacity(): void
    {
        $this->assertTrue(\WorkforceOne\Licensing\Capacity::allows(24, 1, 25));
        $this->assertFalse(\WorkforceOne\Licensing\Capacity::allows(25, 1, 25), 'the last seat is taken');
        $this->assertFalse(\WorkforceOne\Licensing\Capacity::allows(27, 1, 25), 'above the limit: nothing more');
        $this->assertTrue(\WorkforceOne\Licensing\Capacity::allows(999, 1, null), 'no limit');
        $this->assertFalse(\WorkforceOne\Licensing\Capacity::allows(0, 1, 0), '0: none may be added');
    }

    public function testFeatureLocks(): void
    {
        $licence = \WorkforceOne\Licensing\Licence::fromArray(['v' => 1, 'kid' => 'k', 'sub' => 's', 'site' => 'a.b', 'nonce' => 'n', 'mode' => 'full', 'status' => 'active',
            'next_mode' => null, 'next_at' => null, 'plan' => 'basic', 'plan_version' => 1, 'limits' => [], 'period_end' => null, 'iat' => 1, 'exp' => 2,
            'features' => ['tasks' => false, 'breaks' => true, 'ramadan' => false, 'unknown_one' => false]]);
        $this->assertNotNull($licence);
        $known = \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_tasks', 'ews_feature_breaks', 'ews_feature_ramadan', 'ews_grace_period']);
        $this->assertSame(['tasks', 'breaks'], $known, 'site-only switches are not plan features');
        $this->assertSame(['tasks'], \WorkforceOne\Licensing\FeatureLocks::forcedOff($licence, $known), 'false only; true never forces on; unknown names ignored');
        $this->assertSame([], \WorkforceOne\Licensing\FeatureLocks::forcedOff(null, $known), 'no verified licence: no locks');
        // 3.31.199: where long-break alerts go is the site's (and the host's) choice, never a plan feature: off would send them back
        // to the support account on a hosted site.
        $this->assertSame([], \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_break_escalation_company_admin']));
        // 3.32.0: another layout of a page is not a plan feature; announcements can be.
        $this->assertSame(['announcements'], \WorkforceOne\Licensing\FeatureLocks::knownFrom(['ews_feature_attendance_compact', 'ews_feature_attendance_hide_days', 'ews_feature_requests_waiting_first', 'ews_feature_approvals_overdue_first', 'ews_feature_announcements']));
    }
}
