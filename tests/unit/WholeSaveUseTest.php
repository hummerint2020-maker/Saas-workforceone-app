<?php
use PHPUnit\Framework\TestCase;

/**
 * A leave is saved whole or not at all (3.31.227, docs/tasks/leave-atomic.md): nothing of the leave module opens a transaction by itself, so none can go on after a
 * lost connection. Behaviour: tests/e2e_leave_atomic.py.
 */
final class WholeSaveUseTest extends TestCase
{
    public function test_every_leave_transaction_goes_through_whole_save(): void
    {
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        $files = array_merge((array) glob($root . 'includes/trait-leave*.php'), [$root . 'includes/trait-admin-requests.php'], (array) glob($root . 'src/Leave/*.php'), (array) glob($root . 'src/Leave/Data/*.php'));
        $this->assertGreaterThan(20, count($files));
        foreach ($files as $f) {
            $code = '';
            foreach (token_get_all((string) file_get_contents((string) $f)) as $t) if (!is_array($t) || !in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) $code .= is_array($t) ? $t[1] : $t;
            $own = basename((string) $f) === 'WordPressLeaveLimitStore.php' ? 1 : 0;   // steady() asks whether a transaction keeps its connection, and writes nothing
            $this->assertSame($own, substr_count($code, 'START TRANSACTION'), (string) $f);
            $this->assertStringNotContainsString("'COMMIT'", $code, (string) $f);
        }
    }
}
