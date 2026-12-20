<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Settings\FeatureSections as FS;
use WorkforceOne\Settings\SignInEvidence;

/**
 * Feature Configuration sections (3.31.184, docs/tasks/features-safety.md): every field on the page and every option the save
 * writes belongs to exactly one section, so saving one section can never reset another.
 */
final class FeatureSectionsTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2) . '/workforce-one/';
    }

    /** @return list<string> the field names the page posts */
    private function pageFields(): array
    {
        $names = [];
        foreach (['templates/admin/features.php', 'templates/admin/features-whatsapp.php', 'includes/trait-privacy.php'] as $f) {
            $src = (string) file_get_contents($this->root() . $f);
            preg_match_all('/name="([a-zA-Z0-9_]+)/', $src, $m);
            preg_match_all("/\\\$switch\\('([a-z0-9_]+)'/", $src, $m2);
            $names = array_merge($names, $m[1], $m2[1]);
        }
        return array_values(array_unique($names));
    }

    public function testEverySectionIsComplete(): void
    {
        foreach (FS::all() as $k => $s) {
            $this->assertArrayHasKey($s['tab'], FS::TABS, $k . ': its tab');
            $this->assertContains($s['cap'], FS::CAPS, $k . ': who may save it');
            $this->assertNotSame('', $s['label'], $k);
            $this->assertNotEmpty($s['options'], $k . ': the options it writes');
            foreach ($s['required'] as $r) $this->assertSame($k, FS::ownerOf($r), $k . ': required ' . $r . ' is its own field');
            foreach ($s['audited'] as $a) $this->assertContains($a, $s['options'], $k . ': audited ' . $a . ' is its own option');
            foreach ($s['dependents'] as $d) {
                $this->assertNotNull(FS::get($d[0]), $k . ': dependent ' . $d[0]);
                $this->assertContains($d[1], $s['fields'], $k . ': the switch ' . $d[1] . ' is its own field');
            }
        }
    }

    public function testNoFieldOwnedTwice(): void
    {
        $seen = [];
        foreach (FS::all() as $k => $s) foreach ($s['fields'] as $f) {
            $this->assertArrayNotHasKey($f, $seen, $f . ' is owned by ' . ($seen[$f] ?? '') . ' and ' . $k);
            $seen[$f] = $k;
        }
    }

    public function testEveryPageFieldHasAnOwner(): void
    {
        foreach ($this->pageFields() as $f) {
            if (in_array($f, FS::FORM, true)) continue;
            $this->assertNotSame('', FS::ownerOf($f), 'the page posts "' . $f . '" but no section owns it: a section save would ignore it');
        }
    }

    public function testEveryOptionTheSaveWritesHasAnOwner(): void
    {
        $src = (string) file_get_contents($this->root() . 'includes/trait-features.php');
        $run = substr($src, (int) strpos($src, 'private function features_save_run'), (int) strpos($src, 'features_save_section') - (int) strpos($src, 'private function features_save_run'));
        preg_match_all("/(?:update|delete)_option\\('(ews_[a-z0-9_]+)'/", $run, $m);
        $owned = [];
        foreach (FS::all() as $s) $owned = array_merge($owned, $s['options']);
        $internal = ['ews_week_lock_notified'];   // bookkeeping, not a setting
        foreach (array_unique($m[1]) as $o) {
            if (in_array($o, $internal, true)) continue;
            $this->assertContains($o, $owned, $o . ' is written by the save but owned by no section');
        }
        $this->assertGreaterThan(30, count(array_unique($m[1])), 'the scan found the save');
    }

    public function testStripKeepsOnlyTheSection(): void
    {
        $post = ['_wpnonce' => 'n', 'action' => 'ews31_features_save', 'section' => 'tasks', 'tasks_enabled' => '1', 'overtime_enabled' => '1',
            'break_enabled' => '1', 'wa_daily_limit' => '5', 'face_signin_settings' => ['x' => 1]];
        $this->assertSame(['_wpnonce' => 'n', 'action' => 'ews31_features_save', 'section' => 'tasks', 'tasks_enabled' => '1'], FS::strip($post, 'tasks'));
        $this->assertSame('whatsapp', FS::ownerOf('wa_daily_limit'), 'WhatsApp limits by prefix');
        $this->assertSame('face', FS::ownerOf('face_signin_settings[threshold]'), 'arrays by their base name');
        $this->assertSame(['breaks_per_day', 'break_duration', 'break_escalation'], FS::missing(['break_enabled' => '1'], 'breaks'));
        $this->assertSame([], FS::missing(['breaks_per_day' => 3, 'break_duration' => 30, 'break_escalation' => 45], 'breaks'));
        $this->assertContains('pwa_splash[title]', FS::missing(['pwa_splash' => ['duration_ms' => 600]], 'splash'), 'an array field key by key');
        $this->assertNotContains('pwa_splash[duration_ms]', FS::missing(['pwa_splash' => ['duration_ms' => 600]], 'splash'));
    }

    public function testChanges(): void
    {
        $show = function ($n, $v) { return $v ? 'On' : 'Off'; };
        $this->assertSame([], FS::changes(['ews_feature_tasks' => 1], ['ews_feature_tasks' => true], $show), 'the same value: no row');
        $this->assertSame([['setting' => 'ews_feature_tasks', 'before' => 'On', 'after' => 'Off']], FS::changes(['ews_feature_tasks' => 1], ['ews_feature_tasks' => 0], $show));
        $rows = FS::changes(['ews_advance_settings' => ['max_amount' => 1000, 'one_open' => 1]], ['ews_advance_settings' => ['max_amount' => 2000, 'one_open' => 1]], $show);
        $this->assertSame([['setting' => 'ews_advance_settings.max_amount', 'before' => '1000', 'after' => '2000']], $rows, 'arrays key by key');
        $sec = FS::changes(['ews_ai_groq_key' => 'old-sealed'], ['ews_ai_groq_key' => 'new-sealed'], $show, ['ews_ai_groq_key']);
        $this->assertSame([['setting' => 'ews_ai_groq_key', 'before' => 'Set', 'after' => 'Replaced']], $sec, 'a secret: never its value');
        $this->assertStringNotContainsString('sealed', json_encode($sec));
    }

    public function testEvidenceParts(): void
    {
        $saved = ['attempts' => 1, 'attempt_days' => 90, 'alert' => 5, 'photo' => 1, 'photo_days' => 45, 'photo_viewers' => 'hr'];
        $a = SignInEvidence::mergePart($saved, ['evidence_attempt_days' => '30', 'evidence_alert' => '2'], 'attempts');
        $this->assertSame([0, 30, 2], [$a['attempts'], $a['attempt_days'], $a['alert']], 'the attempts part from the post');
        $this->assertSame([1, 45], [$a['photo'], $a['photo_days']], 'the photo part as saved');
        $p = SignInEvidence::mergePart($saved, ['evidence_photo' => '1', 'evidence_photo_days' => '60', 'evidence_photo_viewers' => 'hr'], 'photo');
        $this->assertSame([1, 90, 5], [$p['attempts'], $p['attempt_days'], $p['alert']], 'the attempts part as saved');
        $this->assertSame(60, $p['photo_days']);
    }

    // ---------------------------------------------------------------- 3.31.185: the new layout

    /** Every refused save names its section and the fields to mark, and every field named is that section's own. */
    public function testEveryErrorNamesItsFields(): void
    {
        $src = (string) file_get_contents($this->root() . 'src/Settings/FeatureSettings.php');
        $body = substr($src, (int) strpos($src, 'public static function errorMessage'));
        preg_match_all("/'([a-z_]+)' => '/", $body, $m);
        $codes = array_merge($m[1], ['early_leave_monthly']);
        $this->assertGreaterThan(50, count($codes), 'the scan found the messages');
        foreach ($codes as $code) {
            $this->assertArrayHasKey($code, FS::ERROR_FIELDS, $code . ' has no entry: the page could not mark its field');
            $e = FS::errorFields($code);
            if ($e['section'] === '') { $this->assertSame([], $e['fields'], $code); continue; }
            $this->assertNotNull(FS::get($e['section']), $code . ': its section');
            foreach ($e['fields'] as $f) $this->assertSame($e['section'], FS::ownerOf($f), $code . ': ' . $f . ' belongs to its section');
        }
        $this->assertSame(['section' => '', 'fields' => []], FS::errorFields('no_such_code'));
    }

    /** Every section can be found in Arabic and in English. */
    public function testEverySectionHasSearchWords(): void
    {
        foreach (array_keys(FS::all()) as $k) {
            $words = FS::SEARCH[$k] ?? '';
            $this->assertSame(1, preg_match('/[\x{0600}-\x{06FF}]/u', $words), $k . ': Arabic words');
            $this->assertSame(1, preg_match('/[a-z]/', $words), $k . ': English words');
        }
        $this->assertSame([], array_values(array_diff(array_keys(FS::SEARCH), array_keys(FS::all()))), 'no words for a section that does not exist');
    }

    /** The hidden "*_present" fields at the top of the classic form are the ones the new layout puts into each card. */
    public function testPageHiddenFieldsAreThePagesOwn(): void
    {
        $src = (string) file_get_contents($this->root() . 'templates/admin/features.php');
        $head = substr($src, (int) strpos($src, "wp_nonce_field('ews_features_save')"), 2000);
        preg_match_all('/<input type="hidden" name="([a-z_]+_present)" value="1">/', $head, $m);
        $this->assertSame(FS::PAGE_HIDDEN, $m[1]);
        foreach (FS::PAGE_HIDDEN as $h) $this->assertNotSame('', FS::ownerOf($h), $h);
    }

    /** The classic page is cut at one marker per card: each a section (or the Gemini and Vacation parts), once, in page order. */
    public function testEveryCardHasOneMarker(): void
    {
        $src = (string) file_get_contents($this->root() . 'templates/admin/features.php');
        preg_match_all('/<\?php \$mark\(\'([a-z_]*)\'\); \?>(.)/', $src, $m);
        $this->assertSame(array_values(array_unique($m[1])), $m[1], 'each marker once');
        $this->assertSame('', end($m[1]), 'the last marker closes the last card');
        $want = array_values(array_diff(array_keys(FS::all()), ['schedule_change', 'uninstall']));
        sort($want);
        $got = array_values(array_diff($m[1], ['', 'gemini', 'vacation']));
        sort($got);
        $this->assertSame($want, $got, 'one marker per section card');
        foreach ($m[2] as $i => $next) $this->assertSame('<', $next, $m[1][$i] . ': the marker sits right before its card, so the classic page is unchanged');
    }

    public function testTabCounts(): void
    {
        $states = ['tasks' => ['on' => true, 'attention' => []], 'occasions' => ['on' => false, 'attention' => ['ended']],
            'branches' => ['on' => null, 'attention' => []], 'corrections' => ['on' => true, 'attention' => []]];
        $c = FS::tabCounts($states);
        $this->assertSame(array_keys(FS::TABS), array_keys($c));
        $this->assertSame(['on' => 1, 'total' => 2, 'attention' => true], $c['people']);
        $this->assertSame(['on' => 0, 'total' => 0, 'attention' => false], $c['schedules'], 'a section with no switch is not counted');
        $this->assertSame(['on' => 1, 'total' => 1, 'attention' => false], $c['attendance']);
    }

    /** "Delete all data" is its own section for a site administrator; Privacy no longer writes it on a section save. */
    public function testUninstallIsAdminOnly(): void
    {
        $this->assertSame('admin', FS::get('uninstall')['cap']);
        $this->assertSame(['ews_delete_data_on_uninstall'], FS::get('uninstall')['options']);
        $this->assertNotContains('ews_delete_data_on_uninstall', FS::get('privacy')['options']);
        $this->assertSame('uninstall', FS::ownerOf('delete_data_on_uninstall'));
        $this->assertSame(['uninstall_present'], FS::missing(['delete_data_on_uninstall' => '1'], 'uninstall'));
    }

    /**
     * The savers the section save calls write only their own section's settings (review 3.31.184): a section save of one can never
     * write another. Bookkeeping that is not a setting is named here.
     */
    public function testHelperSaversWriteOnlyTheirSection(): void
    {
        $helpers = ['ai_features_save' => ['ai_reports', 'trait-ai.php'], 'leave_files_features_save' => ['leave_files', 'trait-leave-files.php'],
            'occasions_store' => ['occasions', 'trait-occasions.php'], 'offline_mode_features_save' => ['offline_mode', 'trait-offline-mode.php'],
            'sp_features_save' => ['schedule_planner', 'trait-schedule-planner.php'], 'whatsapp_features_save' => ['whatsapp', 'trait-whatsapp.php'],
            'whatsapp_approvals_save' => ['whatsapp', 'trait-whatsapp-approvals.php'], 'whatsapp_lid_save' => ['whatsapp', 'trait-whatsapp-lid.php'],
            'privacy_settings_save' => [['privacy', 'uninstall'], 'trait-privacy.php'], 'features_evidence_save' => [['signin_attempts', 'face'], 'trait-features.php'],
            'offline_mode_requirements_changed' => ['offline_mode', 'trait-offline-mode.php']];
        $internal = ['ews_leave_files_table', 'ews_planner_gemini_model', 'ews_whatsapp_poll', 'ews_whatsapp_tables', 'ews_whatsapp_tokens_table', 'ews_whatsapp_lid_table'];
        foreach ($helpers as $fn => [$sections, $file]) {
            $src = (string) file_get_contents($this->root() . 'includes/' . $file);
            $at = strpos($src, 'function ' . $fn . '(');
            $this->assertNotSame(false, $at, $fn . ' is in ' . $file);
            $end = strpos($src, "\n    }\n", (int) $at);
            $body = substr($src, (int) $at, ($end === false ? strlen($src) : $end) - (int) $at);
            preg_match_all("/(?:update|delete|add)_option\\(\\s*'(ews_[a-z0-9_]+)'/", $body, $m);
            $own = [];
            foreach ((array) $sections as $k) $own = array_merge($own, FS::get($k)['options']);
            foreach (array_unique($m[1]) as $o) {
                if (in_array($o, $internal, true)) continue;
                $this->assertContains($o, $own, $fn . ' writes ' . $o . ', which is not its section\'s');
            }
            $this->assertSame(0, preg_match("/(?:update|delete|add)_option\\(\\s*\\$/", $body), $fn . ': an option named by a variable could be anyone\'s');
        }
    }
}
