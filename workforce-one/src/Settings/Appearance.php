<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * How the employee app looks (wp-admin → Workforce One → Appearance): brand names, theme colours,
 * header style, font and corners. Colours are checked for contrast so text on them stays readable.
 * The app reads the result as CSS custom properties (cssVars()). Pure: no WordPress calls.
 */
final class Appearance
{
    public const PRESETS = [
        'indigo' => ['label' => 'Indigo Night', 'header_start' => '#13235B', 'header_end' => '#5B3FD9', 'highlight' => '#FFC83D', 'primary' => '#5B3FD9', 'font' => 'alexandria',
            'dark' => ['bg' => '#0F1220', 'surface' => '#181C2E', 'ink' => '#E9EBF5', 'muted' => '#9AA0BC', 'line' => '#262B42', 'header_start' => '#0B1330', 'header_end' => '#3B2C8F']],
        'nile' => ['label' => 'Nile Teal', 'header_start' => '#0B3B3A', 'header_end' => '#11796C', 'highlight' => '#F2C14E', 'primary' => '#0F7C70', 'font' => 'cairo',
            'dark' => ['bg' => '#0C1414', 'surface' => '#152121', 'ink' => '#E6F0EE', 'muted' => '#93AAA6', 'line' => '#233534', 'header_start' => '#062221', 'header_end' => '#0B4F47']],
        'royal' => ['label' => 'Royal Blue', 'header_start' => '#0B2A6F', 'header_end' => '#2563EB', 'highlight' => '#FFFFFF', 'primary' => '#2563EB', 'font' => 'plex',
            'dark' => ['bg' => '#0D1220', 'surface' => '#161D30', 'ink' => '#E8EDF8', 'muted' => '#97A3BF', 'line' => '#25304A', 'header_start' => '#08193F', 'header_end' => '#173C93']],
        'sunset' => ['label' => 'Sunset', 'header_start' => '#6B1730', 'header_end' => '#B8432A', 'highlight' => '#FFE3A3', 'primary' => '#C2410C', 'font' => 'tajawal',
            'dark' => ['bg' => '#170F12', 'surface' => '#22181B', 'ink' => '#F3E8E8', 'muted' => '#B59DA0', 'line' => '#3A282C', 'header_start' => '#3E0D1B', 'header_end' => '#6E2718']],
    ];

    /**
     * Dark mode (3.31.194, docs/tasks/dark-mode.md): the colours wp-admin → Appearance can set for the dark
     * theme. Empty = automatic (darkDefaults(): the preset's dark colours, or worked out from the brand).
     */
    public const DARK_FIELDS = ['dark_bg', 'dark_surface', 'dark_ink', 'dark_muted', 'dark_line', 'dark_primary', 'dark_header_start', 'dark_header_end', 'dark_highlight'];

    /** Colours of the dark theme that are not set in Appearance: the status pairs read on the dark surfaces. */
    public const DARK_STATUS = ['ok' => '#5BD39A', 'bad' => '#FF8FA6', 'warn' => '#FFC266', 'info' => '#8DB4FF', 'violet' => '#C3A8FF'];

    /** Bundled in assets/fonts/<key>/ (Arabic + Latin). 'variable' = one file covers every weight. */
    public const FONTS = [
        'alexandria' => ['label' => 'Alexandria', 'family' => 'Alexandria', 'variable' => true, 'weights' => [400, 700]],
        'cairo' => ['label' => 'Cairo', 'family' => 'Cairo', 'variable' => true, 'weights' => [400, 700]],
        'plex' => ['label' => 'IBM Plex Sans Arabic', 'family' => 'IBM Plex Sans Arabic', 'variable' => false, 'weights' => [400, 500, 600, 700]],
        'tajawal' => ['label' => 'Tajawal', 'family' => 'Tajawal', 'variable' => false, 'weights' => [400, 500, 700]],
        'system' => ['label' => 'Device font', 'family' => '', 'variable' => false, 'weights' => []],
    ];

    /** Corner radius of cards, controls and small items, in px. */
    public const CORNERS = [
        'sharp' => ['label' => 'Sharp', 'card' => 6, 'control' => 6, 'small' => 4],
        'soft' => ['label' => 'Soft', 'card' => 12, 'control' => 10, 'small' => 8],
        'round' => ['label' => 'Round', 'card' => 20, 'control' => 14, 'small' => 12],
    ];

    public const HEADER_STYLES = ['gradient' => 'Gradient', 'solid' => 'Solid colour'];

    public const COLOR_FIELDS = ['header_start', 'header_end', 'highlight', 'primary'];

    /** Text on the header, and the primary colour as text on white, need at least this contrast (WCAG AA). */
    public const MIN_CONTRAST = 4.5;

    public const DEFAULTS = [
        'preset' => 'indigo',
        'header_start' => '#13235B',
        'header_end' => '#5B3FD9',
        'highlight' => '#FFC83D',
        'primary' => '#5B3FD9',
        'header_style' => 'gradient',
        'font' => 'alexandria',
        'corners' => 'round',
        'company_name' => 'BA Team',
        'app_name' => 'Workforce One',
        'tagline' => 'One Platform. One Team. One Goal.',
        'logo_url' => '',
        // '1': the app's page shows only the app (no theme header, footer or page padding).
        'fullscreen' => '1',
        // '1': phones cannot pinch-zoom the full-screen app page (Android; iPhones ignore it).
        'nozoom' => '0',
        // The employee login (templates/app/login.php). Empty texts use the built-in, translated ones.
        'login_bg' => 'theme',          // theme | color | picture
        'login_bg_color' => '#13235B',
        'login_bg_image' => '',
        'login_title' => '',
        'login_subtitle' => '',
        'login_help' => '',
        'login_remember' => '1',
        'login_forgot' => '1',
        'login_brand' => '1',
        'login_eye' => '1',
        'login_assist' => '0',          // Sign-in helpers (3.31.157, docs/tasks/login-assist.md): off by default
        // Dark mode (3.31.194): '' = automatic.
        'dark_bg' => '', 'dark_surface' => '', 'dark_ink' => '', 'dark_muted' => '', 'dark_line' => '',
        'dark_primary' => '', 'dark_header_start' => '', 'dark_header_end' => '', 'dark_highlight' => '',
    ];
    public const LOGIN_BACKGROUNDS = ['theme' => 'Theme colours', 'color' => 'One colour', 'picture' => 'Picture'];

    /**
     * Saved settings merged over the defaults; anything invalid falls back to the default.
     * @param mixed $saved
     * @return array<string, string>
     */
    public static function config($saved): array
    {
        $saved = is_array($saved) ? $saved : [];
        $out = self::DEFAULTS;
        $preset = (string) ($saved['preset'] ?? '');
        $out['preset'] = isset(self::PRESETS[$preset]) || $preset === 'custom' ? $preset : self::DEFAULTS['preset'];
        foreach (self::COLOR_FIELDS as $f) {
            $hex = self::hex($saved[$f] ?? '');
            if ($hex !== '') $out[$f] = $hex;
        }
        foreach (['header_style' => self::HEADER_STYLES, 'font' => self::FONTS, 'corners' => self::CORNERS] as $f => $allowed) {
            $v = (string) ($saved[$f] ?? '');
            if (isset($allowed[$v])) $out[$f] = $v;
        }
        foreach (['company_name' => 60, 'app_name' => 60, 'tagline' => 120] as $f => $max) {
            if (array_key_exists($f, $saved)) $out[$f] = self::cut(trim((string) $saved[$f]), $max);
        }
        $logo = trim((string) ($saved['logo_url'] ?? ''));
        $out['logo_url'] = preg_match('#^https?://[^\s"\'<>]+$#i', $logo) ? $logo : '';
        if (array_key_exists('fullscreen', $saved)) $out['fullscreen'] = (string) $saved['fullscreen'] === '0' ? '0' : '1';
        if (array_key_exists('nozoom', $saved)) $out['nozoom'] = (string) $saved['nozoom'] === '1' ? '1' : '0';
        $bg = (string) ($saved['login_bg'] ?? '');
        if (isset(self::LOGIN_BACKGROUNDS[$bg])) $out['login_bg'] = $bg;
        $hex = self::hex($saved['login_bg_color'] ?? '');
        if ($hex !== '') $out['login_bg_color'] = $hex;
        $img = trim((string) ($saved['login_bg_image'] ?? ''));
        $out['login_bg_image'] = preg_match('#^https?://[^\s"\'<>()]+$#i', $img) ? $img : '';
        if ($out['login_bg'] === 'picture' && $out['login_bg_image'] === '') $out['login_bg'] = 'theme';
        foreach (['login_title' => 80, 'login_subtitle' => 120, 'login_help' => 160] as $f => $max) {
            if (array_key_exists($f, $saved)) $out[$f] = self::cut(trim((string) $saved[$f]), $max);
        }
        foreach (['login_remember', 'login_forgot', 'login_brand', 'login_eye'] as $f) {
            if (array_key_exists($f, $saved)) $out[$f] = (string) $saved[$f] === '0' ? '0' : '1';
        }
        if (array_key_exists('login_assist', $saved)) $out['login_assist'] = (string) $saved['login_assist'] === '1' ? '1' : '0';
        foreach (self::DARK_FIELDS as $f) $out[$f] = self::hex($saved[$f] ?? '');
        return $out;
    }

    /**
     * From the form. A preset fills in its colours and font unless "custom" is chosen; a colour that
     * fails the contrast check keeps its previous value and is reported.
     * @param array<string, mixed> $post   already unslashed; text fields already sanitised
     * @param mixed $previous               the stored value
     * @return array{config: array<string, string>, errors: list<string>}
     */
    public static function fromPost(array $post, $previous): array
    {
        $prev = self::config($previous);
        $errors = [];
        $in = $post;
        $preset = (string) ($post['preset'] ?? '');
        if (isset(self::PRESETS[$preset]) && (string) ($post['preset_applied'] ?? '') === '1') {
            // "Use this theme": the preset's colours and font replace what is in the colour fields.
            foreach (self::COLOR_FIELDS as $f) $in[$f] = self::PRESETS[$preset][$f];
            $in['font'] = self::PRESETS[$preset]['font'];
        }
        foreach (self::COLOR_FIELDS as $f) {
            $raw = trim((string) ($in[$f] ?? ''));
            if ($raw === '') { $in[$f] = $prev[$f]; continue; }
            if (self::hex($raw) === '') {
                $errors[] = sprintf('%s: "%s" is not a colour like #1A2B3C. The previous colour was kept.', self::fieldLabel($f), $raw);
                $in[$f] = $prev[$f];
            }
        }
        $cfg = self::config($in);
        // Contrast: white text on both ends of the header; the primary colour as text and as a button.
        foreach (['header_start', 'header_end'] as $f) {
            if ($f === 'header_end' && $cfg['header_style'] === 'solid') continue;
            if (self::contrast($cfg[$f], '#FFFFFF') < self::MIN_CONTRAST) {
                $errors[] = sprintf('%s %s is too light for white text (%.1f : 1, needs %.1f). The previous colour was kept.', self::fieldLabel($f), $cfg[$f], self::contrast($cfg[$f], '#FFFFFF'), self::MIN_CONTRAST);
                $cfg[$f] = $prev[$f];
            }
        }
        if (self::contrast($cfg['primary'], '#FFFFFF') < self::MIN_CONTRAST) {
            $errors[] = sprintf('%s %s is too light to read on white (%.1f : 1, needs %.1f). The previous colour was kept.', self::fieldLabel('primary'), $cfg['primary'], self::contrast($cfg['primary'], '#FFFFFF'), self::MIN_CONTRAST);
            $cfg['primary'] = $prev['primary'];
        }
        $ink = self::onColor($cfg['highlight'], $cfg['header_start']);
        if (self::contrast($cfg['highlight'], $ink) < self::MIN_CONTRAST) {
            $errors[] = sprintf('%s %s leaves its button text hard to read (%.1f : 1, needs %.1f). Pick a lighter or darker colour. The previous colour was kept.', self::fieldLabel('highlight'), $cfg['highlight'], self::contrast($cfg['highlight'], $ink), self::MIN_CONTRAST);
            $cfg['highlight'] = $prev['highlight'];
        }
        if (!isset(self::PRESETS[$cfg['preset']]) ||!self::matchesPreset($cfg, $cfg['preset'])) {
            $cfg['preset'] = self::presetOf($cfg);
        }
        $dark = self::darkFromPost($post, $prev, $cfg);
        foreach (self::DARK_FIELDS as $f) $cfg[$f] = $dark['config'][$f];
        $errors = array_merge($errors, $dark['errors']);
        // The login's own colour carries white text (logo line, help line).
        if (self::contrast($cfg['login_bg_color'], '#FFFFFF') < self::MIN_CONTRAST) {
            $errors[] = sprintf('Login background %s is too light for white text (%.1f : 1, needs %.1f). The previous colour was kept.', $cfg['login_bg_color'], self::contrast($cfg['login_bg_color'], '#FFFFFF'), self::MIN_CONTRAST);
            $cfg['login_bg_color'] = $prev['login_bg_color'];
        }
        return ['config' => $cfg, 'errors' => $errors];
    }

    /**
     * The dark colours from the form. "Reset dark colours" (dark_reset=1) empties them all (automatic). A colour
     * that leaves text hard to read is refused and the previous one kept, as for the light colours.
     * @param array<string, mixed> $post
     * @param array<string, string> $prev config() of the stored value
     * @param array<string, string> $cfg  the new light settings (the automatic dark colours come from them)
     * @return array{config: array<string, string>, errors: list<string>}
     */
    private static function darkFromPost(array $post, array $prev, array $cfg): array
    {
        $out = [];
        $errors = [];
        if ((string) ($post['dark_reset'] ?? '') === '1') {
            foreach (self::DARK_FIELDS as $f) $out[$f] = '';
            return ['config' => $out, 'errors' => []];
        }
        foreach (self::DARK_FIELDS as $f) {
            if (!array_key_exists($f, $post)) { $out[$f] = $prev[$f]; continue; }
            $raw = trim((string) $post[$f]);
            $hex = self::hex($raw);
            if ($raw !== '' && $hex === '') {
                $errors[] = sprintf('%s: "%s" is not a colour like #1A2B3C. The previous colour was kept.', self::fieldLabel($f), $raw);
                $hex = $prev[$f];
            }
            // The automatic colour typed in again is stored as automatic, so it follows later brand changes.
            $out[$f] = $hex !== '' && strtoupper($hex) === strtoupper(self::darkDefaults($cfg)[substr($f, 5)]) ? '' : $hex;
        }
        // Each check: [the text's field, the background's field, what is read]. On a failure the colour that was set is
        // refused (the text's first when both were) and the previous one kept; then the checks run again.
        $checks = [
            ['dark_ink', 'dark_bg', 'text on the page background'],
            ['dark_ink', 'dark_surface', 'text on cards'],
            ['dark_muted', 'dark_surface', 'grey text on cards'],
            ['', 'dark_primary', 'white text on buttons'],
            ['', 'dark_header_start', 'white text on the header'],
            ['', 'dark_header_end', 'white text on the header'],
            ['dark_header_start', 'dark_highlight', 'text on the highlight'],
        ];
        for ($round = 0; $round < 8; $round++) {
            $p = self::darkPalette(array_merge($cfg, $out));
            $failed = false;
            foreach ($checks as [$fgField, $bgField, $what]) {
                if ($bgField === 'dark_header_end' && $cfg['header_style'] === 'solid') continue;
                $bg = $p[substr($bgField, 5)];
                $fg = $bgField === 'dark_highlight' ? self::onColor($bg, $p['header_start']) : ($fgField !== '' ? $p[substr($fgField, 5)] : '#FFFFFF');
                $ratio = self::contrast($fg, $bg);
                if ($ratio >= self::MIN_CONTRAST) continue;
                $f = $fgField !== '' && $out[$fgField] !== '' && $out[$fgField] !== $prev[$fgField] ? $fgField
                    : ($out[$bgField] !== '' && $out[$bgField] !== $prev[$bgField] ? $bgField : '');
                if ($f === '') {
                    // Only colours that were already there (or automatic ones that followed a brand change): said, not refused.
                    $errors[] = sprintf('The dark colours leave %s hard to read (%.1f : 1, needs %.1f). Please pick other dark colours.', $what, $ratio, self::MIN_CONTRAST);
                    continue;
                }
                $errors[] = sprintf('%s %s leaves %s hard to read (%.1f : 1, needs %.1f). The previous colour was kept.', self::fieldLabel($f), $out[$f], $what, $ratio, self::MIN_CONTRAST);
                $out[$f] = $prev[$f];
                $failed = true;
                break;
            }
            if (!$failed) break;
        }
        // The previous colours themselves may not pass against the new ones: then automatic.
        $p = self::darkPalette(array_merge($cfg, $out));
        if (self::contrast($p['ink'], $p['surface']) < self::MIN_CONTRAST || self::contrast($p['ink'], $p['bg']) < self::MIN_CONTRAST
            || self::contrast($p['muted'], $p['surface']) < self::MIN_CONTRAST) {
            $was = array_filter(['dark_bg', 'dark_surface', 'dark_ink', 'dark_muted'], static function ($f) use ($out) { return $out[$f] !== ''; });
            foreach (['dark_bg', 'dark_surface', 'dark_ink', 'dark_muted'] as $f) $out[$f] = '';
            if ($was) $errors[] = sprintf('The dark colours %s no longer read together with the new ones, so they were set back to automatic.', implode(', ', array_map([self::class, 'fieldLabel'], $was)));
        }
        return ['config' => $out, 'errors' => array_values(array_unique($errors))];
    }

    /**
     * The automatic dark colours: the preset's when the light colours are a preset's, otherwise worked out from
     * the brand (the same neutrals, the header colours darkened, the brand colour kept for buttons).
     * @param array<string, string> $cfg config()
     * @return array<string, string> bg, surface, ink, muted, line, primary, header_start, header_end, highlight
     */
    public static function darkDefaults(array $cfg): array
    {
        $c = self::config($cfg);
        $preset = self::presetOf($c);
        $base = self::PRESETS[$preset]['dark'] ?? null;
        if ($base === null) {
            $base = self::PRESETS['indigo']['dark'];
            $base['header_start'] = self::mix($c['header_start'], '#000000', 0.45);
            $base['header_end'] = self::mix($c['header_end'], '#000000', 0.45);
        }
        // The brand colour stays the button colour (it already carries white text, as the light theme checks).
        $base['primary'] = $c['primary'];
        $base['highlight'] = $c['highlight'];
        return $base;
    }

    /**
     * The dark colours in use: the ones set in Appearance over the automatic ones.
     * @param array<string, string> $cfg config()
     * @return array<string, string>
     */
    public static function darkPalette(array $cfg): array
    {
        $c = self::config($cfg);
        $p = self::darkDefaults($c);
        foreach (self::DARK_FIELDS as $f) {
            if ($c[$f] !== '') $p[substr($f, 5)] = $c[$f];
        }
        return $p;
    }

    /**
     * The dark theme's CSS (only printed while dark mode is on, includes/trait-dark-mode.php). It sets the
     * tokens the stylesheets read (assets/css/app-*.css write var(--wfo-<role>,<light colour>)) for:
     * - data-wfo-theme="dark" (the employee chose Dark);
     * - data-wfo-theme="system" while the phone is set to dark.
     * The attribute is on <html> (so windows added to <body> follow) and on the app's wrapper (for themes
     * that drop it from <html>). Screen only: printing stays light.
     * @param array<string, string> $cfg config()
     */
    public static function darkCss(array $cfg): string
    {
        $vars = '';
        $legacy = '';
        foreach (self::darkVars($cfg) as $k => $v) {
            if (strpos($k, '--wfo-') === 0) $vars .= $k . ':' . $v . ';';
            else $legacy .= $k . ':' . $v . ';';
        }
        $vars .= 'color-scheme:dark';
        // The --wfo-* tokens on <html> too (windows added to <body>); the older stylesheet's own names (--ink, --bg...) only on
        // the app, so a site theme that uses the same names keeps its own colours around the app.
        $sel = static function (string $t, bool $html): string {
            return implode(',', array_merge($html ? ['html[data-wfo-theme=' . $t . ']'] : [], [
                'html[data-wfo-theme=' . $t . '] .ews-app.wfo-app',
                '.ews-app.wfo-app[data-wfo-theme=' . $t . ']',
                'html[data-wfo-theme=' . $t . '] .ews-login-wrap.wfo-login',
                '.ews-login-wrap.wfo-login[data-wfo-theme=' . $t . ']',
            ]));
        };
        $block = static function (string $t) use ($sel, $vars, $legacy): string {
            return $sel($t, true) . '{' . $vars . '}' . $sel($t, false) . '{' . $legacy . '}';
        };
        return '@media screen{' . $block('dark') . '}'
            . '@media screen and (prefers-color-scheme:dark){' . $block('system') . '}';
    }

    /**
     * The dark tokens.
     * @param array<string, string> $cfg config()
     * @return array<string, string>
     */
    public static function darkVars(array $cfg): array
    {
        $c = self::config($cfg);
        $p = self::darkPalette($c);
        $solid = $c['header_style'] === 'solid';
        $mid = self::mix($p['header_start'], $p['header_end'], 0.5);
        // The brand colour as text on the dark cards: lightened until it reads.
        $priInk = $p['primary'];
        for ($i = 1; $i <= 10 && self::contrast($priInk, $p['surface']) < self::MIN_CONTRAST; $i++) $priInk = self::mix($p['primary'], '#FFFFFF', $i / 10);
        $v = [
            '--wfo-hero' => $solid ? $p['header_start'] : sprintf('linear-gradient(135deg,%s 0%%,%s 55%%,%s 100%%)', $p['header_start'], $mid, $p['header_end']),
            '--wfo-hero-start' => $p['header_start'],
            '--wfo-hero-mid' => $solid ? $p['header_start'] : $mid,
            '--wfo-hl' => $p['highlight'],
            '--wfo-hl-ink' => self::onColor($p['highlight'], $p['header_start']),
            '--wfo-pri' => $p['primary'],
            '--wfo-pri-dark' => self::mix($p['primary'], '#000000', 0.18),
            '--wfo-pri-soft' => self::mix($p['primary'], $p['surface'], 0.78),
            '--wfo-pri-ink' => $priInk,
            '--wfo-on-pri' => '#FFFFFF',
            '--wfo-bg' => $p['bg'],
            '--wfo-surface' => $p['surface'],
            '--wfo-surface-2' => self::mix($p['surface'], $p['ink'], 0.06),
            '--wfo-ink' => $p['ink'],
            '--wfo-ink-2' => self::mix($p['ink'], $p['muted'], 0.3),
            '--wfo-muted' => $p['muted'],
            '--wfo-muted-2' => $p['muted'],
            '--wfo-line' => $p['line'],
            '--wfo-line-2' => $p['line'],
            '--wfo-line-strong' => self::mix($p['line'], $p['ink'], 0.18),
            '--wfo-shadow' => '0 8px 24px rgba(0,0,0,.35)',
        ];
        foreach (self::DARK_STATUS as $k => $hex) {
            $v['--wfo-' . $k] = $hex;
            $v['--wfo-' . $k . '-soft'] = self::mix($hex, $p['surface'], 0.84);
            $v['--wfo-' . $k . '-line'] = self::mix($hex, $p['surface'], 0.6);
        }
        // The older stylesheet's own names (assets/css/workforce-one.css).
        $v += ['--ink' => $p['ink'], '--muted' => $p['muted'], '--line' => $p['line'], '--bg' => $p['bg'],
            '--purple-soft' => $v['--wfo-pri-soft'], '--ews-ui-ink' => $p['ink']];
        return $v;
    }

    /** The preset whose colours these are, or 'custom'. @param array<string, string> $cfg */
    public static function presetOf(array $cfg): string
    {
        foreach (array_keys(self::PRESETS) as $key) {
            if (self::matchesPreset($cfg, $key)) return $key;
        }
        return 'custom';
    }

    /** @param array<string, string> $cfg */
    private static function matchesPreset(array $cfg, string $key): bool
    {
        if (!isset(self::PRESETS[$key])) return false;
        foreach (self::COLOR_FIELDS as $f) {
            if (strtoupper($cfg[$f]) !== strtoupper(self::PRESETS[$key][$f])) return false;
        }
        return true;
    }

    /**
     * The design tokens as CSS custom properties for the app wrapper. The legacy names (--purple,
     * --purple-soft, --blue) follow the primary colour so pages not yet redesigned match the theme.
     * @param array<string, string> $cfg config()
     */
    public static function cssVars(array $cfg, string $selector = '.ews-app'): string
    {
        $c = self::config($cfg);
        $mid = self::mix($c['header_start'], $c['header_end'], 0.5);
        $hero = $c['header_style'] === 'solid'
            ? $c['header_start']
            : sprintf('linear-gradient(135deg,%s 0%%,%s 55%%,%s 100%%)', $c['header_start'], $mid, $c['header_end']);
        $soft = self::mix($c['primary'], '#FFFFFF', 0.88);
        $r = self::CORNERS[$c['corners']];
        $vars = [
            '--wfo-hero' => $hero,
            '--wfo-hero-start' => $c['header_start'],
            '--wfo-hero-mid' => $c['header_style'] === 'solid' ? $c['header_start'] : $mid,
            '--wfo-hl' => $c['highlight'],
            '--wfo-hl-ink' => self::onColor($c['highlight'], $c['header_start']),
            '--wfo-pri' => $c['primary'],
            '--wfo-pri-dark' => self::mix($c['primary'], '#000000', 0.18),
            '--wfo-pri-soft' => $soft,
            '--wfo-font' => self::fontStack($c['font']),
            '--wfo-r-card' => $r['card'] . 'px',
            '--wfo-r-ctl' => $r['control'] . 'px',
            '--wfo-r-sm' => $r['small'] . 'px',
            '--purple' => $c['primary'],
            '--purple2' => $c['primary'],
            '--purple-soft' => $soft,
            '--blue' => $c['primary'],
        ];
        $css = '';
        foreach ($vars as $k => $v) $css .= $k . ':' . $v . ';';
        return $selector . '{' . $css . '}';
    }

    /**
     * @font-face rules for the chosen font. $url maps a file name in assets/fonts/<key>/ to its URL.
     * @param callable(string): string $url
     */
    public static function fontFaces(string $font, callable $url): string
    {
        if (!isset(self::FONTS[$font]) || $font === 'system') return '';
        $def = self::FONTS[$font];
        // Unicode ranges as Google Fonts splits them (Arabic, Latin).
        $ranges = [
            'arabic' => 'U+0600-06FF,U+0750-077F,U+0870-088E,U+0890-0891,U+0897-08E1,U+08E3-08FF,U+200C-200E,U+2010-2011,U+204F,U+2E41,U+FB50-FDFF,U+FE70-FE74,U+FE76-FEFC',
            'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
        ];
        $out = '';
        foreach ($ranges as $subset => $range) {
            $files = $def['variable'] ? [implode(' ', $def['weights']) => $font . '-' . $subset . '.woff2']
                : array_combine(array_map('strval', $def['weights']), array_map(function ($w) use ($font, $subset) { return $font . '-' . $w . '-' . $subset . '.woff2'; }, $def['weights']));
            foreach ($files as $weight => $file) {
                $out .= "@font-face{font-family:'" . $def['family'] . "';font-style:normal;font-weight:" . $weight . ';font-display:swap;src:url(' . $url($file) . ") format('woff2');unicode-range:" . $range . '}';
            }
        }
        return $out;
    }

    public static function fontStack(string $font): string
    {
        $system = 'system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif';
        $family = self::FONTS[$font]['family'] ?? '';
        return $family !== '' ? "'" . $family . "'," . $system : $system;
    }

    /** '#abc' / 'abc' / '#AABBCC' → '#AABBCC'; anything else → ''. @param mixed $v */
    public static function hex($v): string
    {
        $v = ltrim(trim((string) $v), '#');
        if (preg_match('/^[0-9a-f]{3}$/i', $v)) $v = $v[0] . $v[0] . $v[1] . $v[1] . $v[2] . $v[2];
        return preg_match('/^[0-9a-f]{6}$/i', $v) ? '#' . strtoupper($v) : '';
    }

    /** WCAG 2 contrast ratio between two colours (1 … 21). */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Readable text colour on $bg: $dark (the header colour) or white, whichever contrasts more. */
    public static function onColor(string $bg, string $dark = '#111827'): string
    {
        return self::contrast($bg, $dark) >= self::contrast($bg, '#FFFFFF') ? self::hex($dark) : '#FFFFFF';
    }

    /** $a moved $t of the way towards $b (0 = $a, 1 = $b). */
    public static function mix(string $a, string $b, float $t): string
    {
        $ra = self::rgb($a);
        $rb = self::rgb($b);
        $o = [];
        for ($i = 0; $i < 3; $i++) $o[] = (int) round($ra[$i] + ($rb[$i] - $ra[$i]) * $t);
        return sprintf('#%02X%02X%02X', $o[0], $o[1], $o[2]);
    }

    public static function fieldLabel(string $f): string
    {
        return ['header_start' => 'Header colour (start)', 'header_end' => 'Header colour (end)', 'highlight' => 'Highlight colour', 'primary' => 'Main colour',
            'dark_bg' => 'Dark: page background', 'dark_surface' => 'Dark: cards', 'dark_ink' => 'Dark: text', 'dark_muted' => 'Dark: grey text', 'dark_line' => 'Dark: lines',
            'dark_primary' => 'Dark: main colour', 'dark_header_start' => 'Dark: header colour (start)', 'dark_header_end' => 'Dark: header colour (end)', 'dark_highlight' => 'Dark: highlight colour'][$f] ?? $f;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $h = ltrim(self::hex($hex) ?: '#000000', '#');
        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    private static function luminance(string $hex): float
    {
        $l = [];
        foreach (self::rgb($hex) as $c) {
            $c /= 255;
            $l[] = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
    }

    private static function cut(string $s, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }
}
