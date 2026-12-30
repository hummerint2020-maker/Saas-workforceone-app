<?php
use PHPUnit\Framework\TestCase;

/** Every trait file of the plugin is loaded and used by its class: a line lost in a merge is found here first (3.32.8). */
final class TraitListTest extends TestCase
{
    public function test_every_trait_file_is_loaded_and_used(): void
    {
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        $main = (string) file_get_contents($root . 'employee-schedule-manager.php');
        $this->assertSame(1, preg_match('/class EWS_Manager_V31_1 \{\s*use ([^;]+);/', $main, $m));
        $used = array_map('trim', explode(',', $m[1]));
        $found = [];
        foreach ((array) glob($root . 'includes/trait-*.php') as $f) {
            $this->assertStringContainsString("/includes/" . basename((string) $f) . "'", $main, 'loaded');
            if (preg_match('/^\s*trait (\w+)/m', (string) file_get_contents((string) $f), $t)) $found[] = $t[1];
        }
        $this->assertGreaterThan(90, count($found));
        sort($used);
        sort($found);
        $this->assertSame($found, $used);
    }
}
