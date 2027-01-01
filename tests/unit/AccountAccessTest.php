<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\People\AccountAccess;

/** What an archived or inactive employee's account is refused (3.31.230). */
final class AccountAccessTest extends TestCase
{
    public function testOnlyTheirPermissionsOfOursGo(): void
    {
        $this->assertSame(['read' => true, 'edit_posts' => true, 'editor' => true],
            AccountAccess::without(['read' => true, 'ews_manager' => true, 'ews_view_reports' => true, 'edit_posts' => true, 'ews_announce_all' => true, 'editor' => true]));
        $this->assertSame([], AccountAccess::without([]));
    }

    public function testEveryPermissionAndRoleOfThePluginStartsWithOurPrefix(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../workforce-one/includes/trait-permissions.php');
        preg_match_all("/^\\s*'([a-z_]+)'=>(?:'|\\[)/m", $src, $m);
        $this->assertGreaterThan(20, count($m[1]));
        foreach ($m[1] as $cap) $this->assertTrue(AccountAccess::isOurs($cap), $cap);
        $this->assertFalse(AccountAccess::isOurs('manage_options'));
        $this->assertFalse(AccountAccess::isOurs('news_editor'));
    }

    public function testPagesAndActions(): void
    {
        $this->assertTrue(AccountAccess::refuses('', 'ews31'));
        $this->assertTrue(AccountAccess::refuses('', 'ews31-advances'));
        $this->assertTrue(AccountAccess::refuses('ews31_employee_update', ''));
        $this->assertTrue(AccountAccess::refuses('ews_task_save', ''));
        $this->assertTrue(AccountAccess::refuses('ews_push_unsubscribe', 'ews31'), 'our page is refused whatever the action says');
        $this->assertFalse(AccountAccess::refuses('', ''));
        $this->assertFalse(AccountAccess::refuses('bews_task_save', ''));
        $this->assertFalse(AccountAccess::refuses('', 'woocommerce'));
        $this->assertFalse(AccountAccess::refuses('heartbeat', ''));
        foreach (['ews_dw_worker_login', 'ews_dw_worker_logout', 'ews_dw_self', 'ews_push_unsubscribe', 'ews_offline_press', 'ews_signin_offline'] as $open) $this->assertFalse(AccountAccess::refuses($open, ''), $open);
    }

    /** A new admin-post action must start with ews, or a closed account is not refused it. */
    public function testEveryPostedActionOfThePluginIsRecognised(): void
    {
        $names = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../workforce-one', FilesystemIterator::SKIP_DOTS)) as $f) {
            if (substr((string) $f, -4) !== '.php' || strpos((string) $f, '/vendor/') !== false) continue;
            preg_match_all("/add_action\\(\\s*'(?:admin_post_(?:nopriv_)?|wp_ajax_(?:nopriv_)?)([a-z0-9_]+)/", (string) file_get_contents((string) $f), $m);
            $names = array_merge($names, $m[1]);
        }
        $this->assertGreaterThan(100, count($names));
        foreach (array_unique($names) as $n) $this->assertSame('ews', substr($n, 0, 3), $n);
    }
}
