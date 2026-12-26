<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: writing an announcement (3.31.205). Works without JavaScript; with it, "Choose" opens its panel, a name is searched,
 * the number of people is counted as you tick, and the options show only what they need (assets/js/announcements.js).
 *
 * @var object|null $a                 the draft
 * @var array<string,mixed>|null $v
 * @var string $token                  a new one's submit token
 * @var array{mode:string,departments:list<int>,branches:list<int>,people:list<int>} $aud
 * @var int $total                     how many "everyone" is
 * @var array<int,array{name:string,n:int}> $departments
 * @var array<int,array{name:string,n:int}> $branches
 * @var array<int,string> $chosen      people chosen by name
 * @var array<int,string> $people      everyone who can be chosen (without JavaScript; [] when over 500)
 * @var string $pick_url
 * @var bool $whatsapp
 * @var bool $job_late                 the site's scheduled job has not run lately
 * @var string $today
 * @var string $now
 * @var string $level
 * @var string $list_url
 * @var string $sent_url
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = '';
$val = static function (string $k) use ($a): string { return $a ? (string) $a->$k : ''; };
$opt = static function (string $icon, string $id, string $title, string $text): void { ?><span class="an-oi" aria-hidden="true"><?php echo Icons::svg($icon, 18, 2); ?></span><label for="<?php echo esc_attr($id); ?>"><b><?php echo esc_html($title); ?></b><small><?php echo esc_html($text); ?></small></label><?php };
/* translators: %s: number of people */
$people_n = static function (int $n): string { return sprintf(_n('%s person', '%s people', $n, 'workforce-one'), number_format_i18n($n)); };
?>
<div class="wfo-an is-narrow">
    <a class="an-back" href="<?php echo esc_url($sent_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('Sent by you', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/announcements-top.php'; ?>
    <?php if (!$total): ?><p class="an-notice is-info"><?php echo Icons::svg('people', 18, 2); ?><span><?php echo $level === 'team' ? esc_html__('Nobody reports to you in the organization chart yet, so there is nobody to write to. Ask HR to set who your team is.', 'workforce-one') : esc_html__('No other active employee has an app account yet.', 'workforce-one'); ?></span></p><?php endif; ?>
    <form class="an-card an-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url($a ? add_query_arg(['ann' => (int) $a->id, 'ann_act' => 'new'], $post_url) : $post_url); ?>" data-an-form data-pick="<?php echo esc_url($pick_url); ?>">
        <?php wp_nonce_field('ews_announce_save', '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_save"><?php if ($a): ?><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><?php else: ?><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>"><?php endif; ?>
        <h1><?php $a ? esc_html_e('Your draft', 'workforce-one') : esc_html_e('New announcement', 'workforce-one'); ?></h1>
        <label class="an-l"><?php esc_html_e('Title', 'workforce-one'); ?><input type="text" name="title" dir="auto" maxlength="150" required value="<?php echo esc_attr($val('title')); ?>"></label>
        <label class="an-l"><?php esc_html_e('Text', 'workforce-one'); ?><textarea name="body" dir="auto" rows="7" maxlength="5000" required><?php echo esc_textarea($val('body')); ?></textarea></label>

        <fieldset class="an-to"><legend><?php esc_html_e('To', 'workforce-one'); ?></legend>
            <input type="radio" name="mode" value="everyone" id="an-every" <?php checked($aud['mode'], 'everyone'); ?>><input type="radio" name="mode" value="choose" id="an-choose" <?php checked($aud['mode'], 'choose'); ?>>
            <div class="an-seg"><label for="an-every"><?php echo $level === 'all' ? esc_html__('Everyone', 'workforce-one') : esc_html__('All your team', 'workforce-one'); ?></label><label for="an-choose"><?php esc_html_e('Choose', 'workforce-one'); ?></label></div>
            <p class="an-note an-when-every"><?php echo esc_html($people_n($total)); ?></p>
            <div class="an-panel">
                <div class="an-find" data-an-find hidden><label class="screen-reader-text" for="an-q"><?php esc_html_e('Department, branch or name', 'workforce-one'); ?></label><span aria-hidden="true"><?php echo Icons::svg('search', 16, 2); ?></span><input type="search" id="an-q" autocomplete="off" placeholder="<?php esc_attr_e('Department, branch or name', 'workforce-one'); ?>"></div>
                <ul class="an-hits" data-an-hits hidden></ul>
                <?php foreach (['departments' => [__('Departments', 'workforce-one'), $departments], 'branches' => [__('Branches', 'workforce-one'), $branches]] as $k => [$head, $list]): if (!$list) continue; ?>
                <h4><?php echo esc_html($head); ?></h4>
                <div class="an-cks" data-an-group="<?php echo esc_attr($k); ?>"><?php foreach ($list as $id => $d): ?><label class="an-ck"><input type="checkbox" name="<?php echo esc_attr($k); ?>[]" value="<?php echo (int) $id; ?>" <?php checked(in_array((int) $id, $aud[$k], true)); ?>><span dir="auto"><?php echo esc_html($d['name']); ?></span><small><?php echo esc_html(number_format_i18n($d['n'])); ?></small></label><?php endforeach; ?></div>
                <?php endforeach; ?>
                <h4><?php esc_html_e('People', 'workforce-one'); ?></h4>
                <div class="an-pk" data-an-people data-remove="<?php /* translators: %s: a person's name */ esc_attr_e('Remove %s', 'workforce-one'); ?>"><?php foreach ($chosen as $id => $name): ?><label class="an-person"><input type="checkbox" name="people[]" value="<?php echo (int) $id; ?>" checked><span dir="auto"><?php echo esc_html($name); ?></span></label><?php endforeach; ?></div>
                <p class="an-note" data-an-nobody<?php echo $chosen ? ' hidden' : ''; ?>><?php esc_html_e('Search above to add someone by name.', 'workforce-one'); ?></p>
                <noscript><?php if ($people): ?><label class="an-l"><?php esc_html_e('Add people by name', 'workforce-one'); ?><select name="people[]" multiple size="8"><?php foreach ($people as $id => $name): if (isset($chosen[$id])) continue; ?><option value="<?php echo (int) $id; ?>"><?php echo esc_html($name); ?></option><?php endforeach; ?></select></label><?php endif; ?></noscript>
                <div class="an-both" data-an-both role="status" hidden data-text="<?php /* translators: %s: a department or branch, or several */ esc_attr_e('Everyone in %s gets it, not only the people you named.', 'workforce-one'); ?>" data-one="<?php esc_attr_e('Only this person', 'workforce-one'); ?>" data-many="<?php /* translators: %s: number of people */ esc_attr_e('Only these %s people', 'workforce-one'); ?>" data-and="<?php echo esc_attr(__(', ', 'workforce-one')); ?>"><?php echo Icons::svg('alert', 18, 2.2); ?><p></p><button type="button" class="an-gh"></button></div>
                <p class="an-count" data-an-count role="status" hidden data-one="<?php /* translators: %s: number of people */ esc_attr_e('%s person gets it', 'workforce-one'); ?>" data-many="<?php /* translators: %s: number of people */ esc_attr_e('%s people get it', 'workforce-one'); ?>" data-none="<?php /* translators: %s: number of people */ esc_attr_e('%s of them have no app account', 'workforce-one'); ?>"></p>
                <p class="an-note"><?php esc_html_e('Someone in two of these gets it once.', 'workforce-one'); ?></p>
            </div>
        </fieldset>

        <?php include __DIR__ . '/announcement-files.php'; ?>

        <div class="an-opt"><?php $opt('alert', 'an-imp', __('Important', 'workforce-one'), $whatsapp ? __('Everyone confirms they read it. It also goes by WhatsApp.', 'workforce-one') : __('Everyone confirms they read it.', 'workforce-one')); ?><input type="checkbox" class="an-sw" id="an-imp" name="important" value="1" <?php checked($val('important'), '1'); ?>></div>
        <div class="an-opt is-wide" data-an-if="an-imp"><?php $opt('calendar', 'an-by', __('Confirm by', 'workforce-one'), __('A reminder the day before to those who have not. Leave it empty for no date.', 'workforce-one')); ?><input type="date" id="an-by" name="confirm_by" min="<?php echo esc_attr($today); ?>" value="<?php echo esc_attr($val('confirm_by')); ?>"></div>
        <div class="an-opt"><?php $opt('clock', 'an-when', __('Send', 'workforce-one'), __('Now, or on a day and time you choose.', 'workforce-one')); ?><select id="an-when" name="send_when"><option value="now"><?php esc_html_e('Now', 'workforce-one'); ?></option><option value="later" <?php selected($val('send_at') !== ''); ?>><?php esc_html_e('Later', 'workforce-one'); ?></option></select></div>
        <div class="an-opt is-wide is-sub" data-an-if="an-when" data-an-is="later"><label for="an-at"><b><?php esc_html_e('Day and time', 'workforce-one'); ?></b></label><input type="datetime-local" id="an-at" name="send_at" min="<?php echo esc_attr($now); ?>" value="<?php echo esc_attr($val('send_at') !== '' ? substr(str_replace(' ', 'T', $val('send_at')), 0, 16) : ''); ?>"></div>
        <?php if ($job_late): ?><p class="an-note" data-an-if="an-when" data-an-is="later"><?php esc_html_e('This site\'s scheduled jobs have not run for a while, so it may go later than its time, or not at all after a day. Tell the site\'s administrator.', 'workforce-one'); ?></p><?php endif; ?>
        <div class="an-opt is-wide"><?php $opt('history', 'an-until', __('Show until', 'workforce-one'), __('Then it leaves the list. The record of who read it stays. Leave it empty to keep it.', 'workforce-one')); ?><input type="date" id="an-until" name="show_until" min="<?php echo esc_attr($today); ?>" value="<?php echo esc_attr($val('show_until')); ?>"></div>
        <div class="an-opt" data-an-if="an-until"><?php $opt('people', 'an-new', __('New employees too', 'workforce-one'), __('Whoever joins the company before that day gets it too.', 'workforce-one')); ?><input type="checkbox" class="an-sw" id="an-new" name="new_too" value="1" <?php checked($val('new_too'), '1'); ?>></div>

        <div class="an-two"><button type="submit" class="an-gh" name="go" value="preview"><?php esc_html_e('Preview', 'workforce-one'); ?></button><button type="submit" class="an-pri" name="go" value="next" data-an-main><?php esc_html_e('Next', 'workforce-one'); ?></button></div>
        <button type="submit" class="an-link" name="go" value="draft"><?php esc_html_e('Save as a draft', 'workforce-one'); ?></button>
    </form>
    <?php if ($a): ?><details class="an-card an-wd"><summary><?php esc_html_e('Delete the draft', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_announce_discard_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_discard"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><p><?php esc_html_e('It was never sent. It is deleted with its files, and cannot come back.', 'workforce-one'); ?></p><button type="submit" class="an-gh is-bad"><?php esc_html_e('Yes, delete it', 'workforce-one'); ?></button></form></details><?php endif; ?>
</div>
