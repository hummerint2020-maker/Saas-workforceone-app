<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Feature Configuration, the new layout (3.31.185, off by default; docs/tasks/features-page-ui.md): tabs, search, a summary and a
 * form with its own Save per card. The cards are the classic page's own (templates/admin/features.php, cut at its markers), so the
 * field names, and the 3.31.184 server that saves one section, are the same. Behaviour: assets/js/admin-features-tabs.js; without
 * JavaScript every card is shown and its Save posts that section and comes back to it.
 *
 * @var array<string,string> $chunks section => its card's HTML (and 'gemini', 'vacation')
 * @var array<string,array<string,mixed>> $sections FeatureSections::all()
 * @var array<string,array{on:?bool,attention:list<string>}> $states
 * @var array<string,array{on:int,total:int,attention:bool}> $counts
 * @var array<string,bool> $can who may save each section
 * @var array<string,string> $revs each section's fingerprint (a save over a newer one is refused)
 * @var string $saved the section just saved without JavaScript ('' none)
 * @var bool $saved_page saved from a link of a card (WhatsApp's test, the numbers) rather than a card's Save
 * @var string|null $error the refused save's message
 * @var string $error_section its section
 * @var array{section:string,closed:list<array{section:string,label:string,text:string}>}|null $confirm a save to confirm (no JavaScript)
 * @var string $post_url
 * @var string $refresh_url this page (with the Office minimum department), read again after a save
 * @var int $om_dept
 */
use WorkforceOne\Settings\FeatureSections;

if (!defined('ABSPATH')) exit;

$tab_labels = ['attendance' => __('Attendance', 'workforce-one'), 'requests' => __('Requests & approvals', 'workforce-one'),
    'schedules' => __('Schedules', 'workforce-one'), 'app' => __('The app', 'workforce-one'), 'people' => __('People & messages', 'workforce-one'),
    'reports' => __('Reports & AI', 'workforce-one')];
$nonce = wp_create_nonce('ews_features_save');
$on = 0;
$total = 0;
$attention = [];
foreach ($states as $k => $st) {
    if ($st['on'] !== null) { $total++; if ($st['on']) $on++; }
    foreach ($st['attention'] as $a) $attention[] = [$k, $a];
}
// Field base name => section (Enter in a card with two sections saves the one being edited).
$owners = [];
foreach ($sections as $k => $s) foreach ($s['fields'] as $f) $owners[$f] = $k;
$owners += array_map(static function ($k) { return $k; }, FeatureSections::PREFIXES);
$i18n = [
    'saving' => __('Saving…', 'workforce-one'),
    /* translators: %s: a time */
    'saved' => __('Saved ✓ %s', 'workforce-one'),
    'dirty' => __('Changes not saved', 'workforce-one'),
    'clean' => __('Saved', 'workforce-one'),
    'nothing' => __('Nothing in this section was saved.', 'workforce-one'),
    'network' => __('The server did not answer: it may not have been saved. Reload the page to check.', 'workforce-one'),
    'signedout' => __('You were signed out. Sign in again in another tab, then save again.', 'workforce-one'),
    'reload' => __('Reload the page', 'workforce-one'),
    'load' => __('Load the saved values', 'workforce-one'),
    'load_warn' => __('Your changes in this section will be lost. Load the saved values?', 'workforce-one'),
    'cancel' => __('Cancel', 'workforce-one'),
    'turn_off' => __('Turn them off', 'workforce-one'),
    'confirm_title' => __('Turn this off?', 'workforce-one'),
    'on' => __('Turned on', 'workforce-one'),
    'off' => __('Turned off', 'workforce-one'),
    /* translators: 1: results found, 2: tabs they are in */
    'results' => __('Results: %1$s · Tabs: %2$s', 'workforce-one'),
    'none' => __('No feature matches. Try another word.', 'workforce-one'),
    'unsaved_tab' => __('Changes not saved', 'workforce-one'),
];
$card_ids = [];
?>
<div class="wrap wfo-ftabs" id="wfo-ftabs" data-owners="<?php echo esc_attr((string) wp_json_encode($owners)); ?>" data-refresh-url="<?php echo esc_url($refresh_url); ?>" data-i18n="<?php echo esc_attr((string) wp_json_encode($i18n)); ?>">
<h1><?php esc_html_e('Feature Configuration', 'workforce-one'); ?></h1>
<?php if (!empty($saved_page)): ?><div class="notice notice-success is-dismissible fl-nojs-keep"><p><?php esc_html_e('Saved', 'workforce-one'); ?></p></div><?php endif; ?>
<?php if ($error && $error_section === ''): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
<?php if ($error && $error_section !== ''): ?><div class="notice notice-error fl-nojs-note"><p><?php echo esc_html(sprintf(/* translators: %s: a section's name */ __('"%s" was not saved: see the message in its card.', 'workforce-one'), $sections[$error_section]['label'] ?? $error_section)); ?></p></div><?php endif; ?>

<div class="fl-sum" id="fl-sum">
    <div class="fl-sum-big"><span dir="ltr"><?php echo (int) $on; ?> / <?php echo (int) $total; ?></span><small><?php esc_html_e('features on', 'workforce-one'); ?></small></div>
    <div class="fl-sum-bar" aria-hidden="true"><i style="width:<?php echo (int) ($total ? round(100 * $on / $total) : 0); ?>%"></i></div>
    <form method="post" action="<?php echo esc_url($post_url); ?>" class="fl-back"><input type="hidden" name="action" value="ews31_features_layout"><input type="hidden" name="to" value="classic"><input type="hidden" name="_wfo_layout_nonce" value="<?php echo esc_attr(wp_create_nonce('ews_features_layout')); ?>"><button type="submit" class="button-link"><?php esc_html_e('Back to the classic layout', 'workforce-one'); ?></button></form>
    <?php if ($attention): ?><div class="fl-attn"><?php foreach ($attention as [$k, $text]): ?><a class="fl-chip is-warn" href="#<?php echo esc_attr($sections[$k]['card']); ?>" data-card="<?php echo esc_attr($k); ?>"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html($text); ?></a><?php endforeach; ?></div><?php endif; ?>
</div>

<div class="fl-tools" hidden><label class="fl-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Find a feature', 'workforce-one'); ?></span><input type="search" id="fl-q" autocomplete="off" placeholder="<?php esc_attr_e('Find a feature… (English or Arabic)', 'workforce-one'); ?>"></label></div>

<nav class="fl-tabs" role="tablist" aria-label="<?php esc_attr_e('Feature groups', 'workforce-one'); ?>">
<?php foreach (FeatureSections::TABS as $t => $_): $c = $counts[$t]; ?>
    <a class="fl-tab" role="tab" id="fl-tab-<?php echo esc_attr($t); ?>" href="#tab-<?php echo esc_attr($t); ?>" aria-controls="fl-panel-<?php echo esc_attr($t); ?>" data-tab="<?php echo esc_attr($t); ?>"><?php echo esc_html($tab_labels[$t]); ?> <span class="fl-count" dir="ltr"><?php echo (int) $c['on']; ?>/<?php echo (int) $c['total']; ?></span><?php if ($c['attention']): ?><i class="fl-dot" title="<?php esc_attr_e('Needs attention', 'workforce-one'); ?>"></i><?php endif; ?><i class="fl-unsaved" hidden></i><span class="screen-reader-text fl-unsaved-sr" hidden><?php esc_html_e('Changes not saved', 'workforce-one'); ?></span></a>
<?php endforeach; ?>
</nav>
<p class="fl-results" id="fl-results" aria-live="polite" hidden></p>
<div class="fl-result-list" id="fl-result-list" hidden></div>

<?php foreach (FeatureSections::TABS as $t => $_): ?>
<section class="fl-panel" id="fl-panel-<?php echo esc_attr($t); ?>" role="tabpanel" aria-labelledby="fl-tab-<?php echo esc_attr($t); ?>">
<h2 class="fl-panel-title"><?php echo esc_html($tab_labels[$t]); ?></h2>
<?php foreach ($sections as $k => $s):
    if ($s['tab'] !== $t || $k === 'schedule_change') continue;
    $body = $chunks[$k] . ($k === 'schedule_planner' ? '<div class="fl-sub">' . $chunks['gemini'] . '</div>' : '');
    // The card keeps its own id (links such as #ews-advances); a card without one gets its section's on the form.
    $has_id = (bool) preg_match('/^\s*<div class="wfo-feature-section"[^>]*\sid="/', $chunks[$k]);
    $two = $k === 'week_lock';
    $ro = empty($can[$k]);
    $st = $states[$k];
    $search = trim(FeatureSections::SEARCH[$k] ?? '') . ' ' . $s['label'] . ($two ? ' ' . FeatureSections::SEARCH['schedule_change'] . ' ' . $sections['schedule_change']['label'] : '');
    $mine = $saved === $k || ($two && $saved === 'schedule_change');
    $err = $error && ($error_section === $k || ($two && $error_section === 'schedule_change'));
    $conf = $confirm && ($confirm['section'] === $k || ($two && $confirm['section'] === 'schedule_change')) ? $confirm : null;
    ?>
<form method="post" autocomplete="off" action="<?php echo esc_url($post_url); ?>" class="fl-card<?php echo $err ? ' is-err' : ''; ?>"<?php echo $has_id ? '' : ' id="' . esc_attr($s['card']) . '"'; ?> data-section="<?php echo esc_attr($k); ?>" data-tab="<?php echo esc_attr($t); ?>" data-label="<?php echo esc_attr($s['label']); ?>" data-on="<?php echo $st['on'] === null ? '' : ($st['on'] ? '1' : '0'); ?>" data-search="<?php echo esc_attr($search); ?>" data-card-id="<?php echo esc_attr($s['card']); ?>">
<input type="hidden" name="action" value="ews31_features_save"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
<input type="hidden" name="rev[<?php echo esc_attr($k); ?>]" value="<?php echo esc_attr($revs[$k]); ?>"><?php if ($two): ?><input type="hidden" name="rev[schedule_change]" value="<?php echo esc_attr($revs['schedule_change']); ?>"><?php endif; ?>
<?php foreach (FeatureSections::PAGE_HIDDEN as $h) if (in_array($h, $s['fields'], true)) echo '<input type="hidden" name="' . esc_attr($h) . '" value="1">'; ?>
<div class="fl-body"><?php if ($ro): ?><fieldset class="fl-ro" disabled><?php endif; ?>
<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The classic page's own card, built and escaped by templates/admin/features.php. ?>
<?php if ($ro): ?></fieldset><?php endif; ?></div>
<?php if ($conf): ?><div class="fl-confirm-box" role="alert"><p><strong><?php esc_html_e('Turning this off also turns off:', 'workforce-one'); ?></strong></p><ul><?php foreach ($conf['closed'] as $c): ?><li><?php echo esc_html($c['text']); ?></li><?php endforeach; ?></ul>
<label><input type="checkbox" name="confirm_dependents" value="1"> <?php esc_html_e('Yes, turn them off too. Switch it off again, tick this and save.', 'workforce-one'); ?></label></div><?php endif; ?>
<div class="fl-card-foot">
<?php if ($ro): ?>
    <span class="fl-ro-note"><span class="dashicons dashicons-lock" aria-hidden="true"></span><?php esc_html_e('View only: you cannot change this section.', 'workforce-one'); ?></span>
<?php else: ?>
    <span class="fl-state<?php echo $err ? ' is-err' : ($mine ? ' is-saved' : ''); ?>" role="status" aria-live="polite"><?php echo esc_html($err ? (string) $error : ($mine ? __('Saved', 'workforce-one') : '')); ?></span>
    <?php if ($two): ?>
    <button type="submit" class="button" name="section" value="week_lock"><?php esc_html_e('Save the week lock', 'workforce-one'); ?></button>
    <?php if (!empty($can['schedule_change'])): ?><button type="submit" class="button" name="section" value="schedule_change"><?php esc_html_e('Save change requests to HR', 'workforce-one'); ?></button><?php endif; ?>
    <?php else: ?>
    <button type="submit" class="button" name="section" value="<?php echo esc_attr($k); ?>"><?php esc_html_e('Save this section', 'workforce-one'); ?></button>
    <?php endif; ?>
<?php endif; ?>
</div>
</form>
<?php endforeach; ?>
<?php if ($t === 'requests'): ?><div class="fl-card fl-info" data-search="<?php echo esc_attr('الإجازات طلبات الإجازة vacation requests leave'); ?>" data-label="Vacation Requests" data-tab="requests" data-on=""><div class="fl-body"><?php echo $chunks['vacation']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The classic page's own card. ?></div></div><?php endif; ?>
</section>
<?php endforeach; ?>

<dialog class="fl-dialog" id="fl-dialog" aria-labelledby="fl-dialog-title">
    <h2 id="fl-dialog-title"></h2>
    <div class="fl-dialog-body"><p class="fl-dialog-msg"></p><ul class="fl-dialog-list"></ul></div>
    <div class="fl-dialog-foot"><button type="button" class="button" value="cancel"><?php esc_html_e('Cancel', 'workforce-one'); ?></button><button type="button" class="button fl-danger" value="ok"><?php esc_html_e('Turn them off', 'workforce-one'); ?></button></div>
</dialog>
</div>
