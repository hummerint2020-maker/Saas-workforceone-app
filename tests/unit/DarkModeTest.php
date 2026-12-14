<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Settings\Appearance as A;
use WorkforceOne\Settings\FeatureSections;
use WorkforceOne\Settings\Options;

/** Dark mode (3.31.194, docs/tasks/dark-mode.md): the dark palette in Appearance and the Features switch. */
final class DarkModeTest extends TestCase
{
    public function testDarkFieldsDefaultToAutomaticAndOnlyKeepHex(): void
    {
        $c = A::config([]);
        foreach (A::DARK_FIELDS as $f) $this->assertSame('', $c[$f], $f . ' is automatic by default');
        $c = A::config(['dark_bg' => '#123', 'dark_ink' => 'red', 'dark_primary' => '<script>']);
        $this->assertSame('#112233', $c['dark_bg']);
        $this->assertSame('', $c['dark_ink']);
        $this->assertSame('', $c['dark_primary']);
    }

    public function testIndigoUsesTheMockupPaletteAndBrandButton(): void
    {
        $d = A::darkDefaults(A::config([]));
        $this->assertSame('#0F1220', $d['bg']);
        $this->assertSame('#181C2E', $d['surface']);
        $this->assertSame('#E9EBF5', $d['ink']);
        $this->assertSame('#5B3FD9', $d['primary'], 'the owner chose the darker brand purple with white text');
        $this->assertSame('#FFC83D', $d['highlight'], 'the brand yellow stays');
    }

    public function testCustomBrandIsWorkedOutFromItsColours(): void
    {
        $cfg = A::config(['preset' => 'custom', 'header_start' => '#123456', 'header_end' => '#2B6CB0', 'primary' => '#1E5AA8', 'highlight' => '#F2C14E']);
        $this->assertSame('custom', A::presetOf($cfg));
        $d = A::darkDefaults($cfg);
        $this->assertSame('#1E5AA8', $d['primary']);
        $this->assertSame(A::mix('#123456', '#000000', 0.45), $d['header_start']);
        $this->assertSame(A::mix('#2B6CB0', '#000000', 0.45), $d['header_end']);
    }

    /** @return iterable<string, array{0: array<string, string>}> */
    public static function brands(): iterable
    {
        foreach (A::PRESETS as $k => $p) yield $k => [['preset' => $k] + array_intersect_key($p, array_flip(A::COLOR_FIELDS))];
        yield 'custom teal' => [['preset' => 'custom', 'header_start' => '#0B3B3A', 'header_end' => '#11796C', 'primary' => '#0F7C70', 'highlight' => '#F2C14E']];
        yield 'custom orange' => [['preset' => 'custom', 'header_start' => '#7A2E0E', 'header_end' => '#C2410C', 'primary' => '#B93D0B', 'highlight' => '#FFFFFF']];
    }

    /** @dataProvider brands
     *  @param array<string, string> $saved */
    #[\PHPUnit\Framework\Attributes\DataProvider('brands')]
    public function testEveryAutomaticPaletteReads(array $saved): void
    {
        $v = A::darkVars(A::config($saved));
        $min = A::MIN_CONTRAST;
        $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-ink'], $v['--wfo-bg']));
        $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-ink'], $v['--wfo-surface']));
        $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-muted'], $v['--wfo-surface']));
        $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-pri-ink'], $v['--wfo-surface']), 'brand colour as text');
        $this->assertGreaterThanOrEqual($min, A::contrast('#FFFFFF', $v['--wfo-pri']), 'white on buttons');
        $this->assertGreaterThanOrEqual($min, A::contrast('#FFFFFF', $v['--wfo-hero-start']));
        $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-hl-ink'], $v['--wfo-hl']));
        foreach (array_keys(A::DARK_STATUS) as $k) {
            $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-' . $k], $v['--wfo-' . $k . '-soft']), $k . ' on its tint');
            $this->assertGreaterThanOrEqual($min, A::contrast($v['--wfo-' . $k], $v['--wfo-surface']), $k . ' on cards');
        }
    }

    public function testDarkCssIsScopedToTheThemeAttributeAndScreen(): void
    {
        $css = A::darkCss(A::config([]));
        $this->assertStringStartsWith('@media screen{html[data-wfo-theme=dark],', $css);
        $this->assertStringContainsString('@media screen and (prefers-color-scheme:dark){html[data-wfo-theme=system],', $css);
        $this->assertStringContainsString('.ews-app.wfo-app[data-wfo-theme=dark]', $css);
        $this->assertStringContainsString('html[data-wfo-theme=system] .ews-login-wrap.wfo-login', $css);
        $this->assertStringContainsString('--wfo-surface:#181C2E;', $css);
        $this->assertStringContainsString('color-scheme:dark', $css);
        $this->assertStringNotContainsString('data-wfo-theme=light', $css, 'Light needs no rule: the stylesheets are light');
        $this->assertStringContainsString('--wfo-bg:#222222', A::darkCss(A::config(['dark_bg' => '#222222'])), 'a set colour wins');
    }

    public function testFromPostSavesAndRefusesUnreadableColours(): void
    {
        $r = A::fromPost(['dark_bg' => '#101010', 'dark_surface' => '#1A1A1A'], null);
        $this->assertSame([], $r['errors']);
        $this->assertSame('#101010', $r['config']['dark_bg']);
        $this->assertSame('#1A1A1A', $r['config']['dark_surface']);

        // Grey text that does not read on the cards is refused; the previous (automatic) stays.
        $r = A::fromPost(['dark_muted' => '#3A3F55'], null);
        $this->assertSame('', $r['config']['dark_muted']);
        $this->assertCount(1, $r['errors']);
        $this->assertStringContainsString('grey text on cards', $r['errors'][0]);

        // A light button colour with white text is refused.
        $r = A::fromPost(['dark_primary' => '#B9B0FF'], ['dark_primary' => '#4B34B2']);
        $this->assertSame('#4B34B2', $r['config']['dark_primary']);
        $this->assertStringContainsString('white text on buttons', $r['errors'][0]);

        // Not a colour.
        $r = A::fromPost(['dark_ink' => 'white'], null);
        $this->assertSame('', $r['config']['dark_ink']);
        $this->assertStringContainsString('is not a colour', $r['errors'][0]);

        // Fields not in the post keep their value; the automatic colour typed in is stored as automatic.
        $r = A::fromPost(['dark_bg' => '#0F1220'], ['dark_line' => '#333344']);
        $this->assertSame('', $r['config']['dark_bg']);
        $this->assertSame('#333344', $r['config']['dark_line']);

        // Reset empties every dark colour.
        $r = A::fromPost(['dark_reset' => '1', 'dark_bg' => '#101010'], ['dark_bg' => '#111111', 'dark_ink' => '#EEEEEE']);
        foreach (A::DARK_FIELDS as $f) $this->assertSame('', $r['config'][$f]);
        $this->assertSame([], $r['errors']);
    }

    public function testALightPageBackgroundIsRefused(): void
    {
        $r = A::fromPost(['dark_bg' => '#F0F0F0'], null);
        $this->assertSame('', $r['config']['dark_bg']);
        $this->assertNotEmpty($r['errors']);
    }

    public function testFeatureSwitchIsOffByDefaultAndRegistered(): void
    {
        $o = Options::all()['ews_feature_dark_mode'] ?? null;
        $this->assertNotNull($o);
        $this->assertFalse($o['default']);
        $this->assertSame('bool', $o['kind']);
        $s = FeatureSections::get('dark_mode');
        $this->assertNotNull($s);
        $this->assertSame('app', $s['tab']);
        $this->assertSame(['ews_feature_dark_mode'], $s['options']);
        $this->assertContains('dark_mode_present', FeatureSections::PAGE_HIDDEN);
    }

    public function testHighlightTextIsCheckedAgainstANewHeaderColour(): void
    {
        $r = A::fromPost(['dark_header_start' => '#5A5AA0'], null);
        $this->assertSame('', $r['config']['dark_header_start'], 'the header colour that breaks the highlight text is refused');
        $this->assertStringContainsString('text on the highlight', implode(' ', $r['errors']));
    }

    public function testDarkColoursSetBackToAutomaticAreReported(): void
    {
        // Grey text tuned for one surface; a new surface it does not read on is refused, not the grey text.
        $r = A::fromPost(['dark_surface' => '#9A9A9A'], ['dark_muted' => '#9AA0BC']);
        $this->assertSame('', $r['config']['dark_surface']);
        $this->assertSame('#9AA0BC', $r['config']['dark_muted']);
    }

    public function testLegacyNamesStayOnTheApp(): void
    {
        $css = A::darkCss(A::config([]));
        $this->assertMatchesRegularExpression('/html\[data-wfo-theme=dark\],[^{]*\{--wfo-[^}]*\}/', $css);
        preg_match_all('/([^{}]+)\{(--ink:[^}]*)\}/', $css, $m);
        $this->assertCount(2, $m[1]);
        foreach ($m[1] as $sel) $this->assertStringNotContainsString('html[data-wfo-theme=dark],', $sel . ',');
        $this->assertStringContainsString('.ews-login-wrap.wfo-login[data-wfo-theme=system]', $css);
    }
}
