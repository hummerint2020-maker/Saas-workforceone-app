<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: changing a sent announcement (3.31.205). Its writer only; who gets it and "Important" stay as they were.
 *
 * @var object $a
 * @var array<string,mixed> $v
 * @var array{title:string,body:string,confirm_by:string,show_until:string,again:int} $form  as saved, or as typed when it was refused
 * @var int $done          how many read (or confirmed) the text as it is
 * @var string $today
 * @var string $back_url
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = '';
$imp = (bool) (int) $a->important;
?>
<div class="wfo-an is-narrow">
    <a class="an-back" href="<?php echo esc_url($back_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('Who has read it', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/announcements-top.php'; ?>
    <form class="an-card an-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(add_query_arg(['ann' => (int) $a->id, 'ann_act' => 'edit'], $post_url)); ?>" data-an-once>
        <?php wp_nonce_field('ews_announce_edit_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_edit"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><input type="hidden" name="rev" value="<?php echo (int) $a->rev; ?>">
        <h1><?php esc_html_e('Change a sent announcement', 'workforce-one'); ?></h1>
        <label class="an-l"><?php esc_html_e('Title', 'workforce-one'); ?><input type="text" name="title" dir="auto" maxlength="150" required value="<?php echo esc_attr($form['title']); ?>"></label>
        <label class="an-l"><?php esc_html_e('Text', 'workforce-one'); ?><textarea name="body" dir="auto" rows="7" maxlength="5000" required><?php echo esc_textarea($form['body']); ?></textarea></label>
        <?php include __DIR__ . '/announcement-files.php'; ?>
        <?php if ($imp): ?><div class="an-opt is-wide"><span class="an-oi" aria-hidden="true"><?php echo Icons::svg('calendar', 18, 2); ?></span><label for="an-by"><b><?php esc_html_e('Confirm by', 'workforce-one'); ?></b></label><input type="date" id="an-by" name="confirm_by" value="<?php echo esc_attr($form['confirm_by']); ?>"></div><?php endif; ?>
        <div class="an-opt is-wide"><span class="an-oi" aria-hidden="true"><?php echo Icons::svg('history', 18, 2); ?></span><label for="an-until"><b><?php esc_html_e('Show until', 'workforce-one'); ?></b></label><input type="date" id="an-until" name="show_until"<?php if ($form['show_until'] === '' || $form['show_until'] >= $today): ?> min="<?php echo esc_attr($today); ?>"<?php endif; ?> value="<?php echo esc_attr($form['show_until']); ?>"></div>
        <div class="an-opt"><span class="an-oi" aria-hidden="true"><?php echo Icons::svg('check', 18, 2.2); ?></span><label for="an-again"><b><?php $imp ? esc_html_e('Ask everyone to confirm again', 'workforce-one') : esc_html_e('Tell everyone it changed', 'workforce-one'); ?></b><small><?php echo esc_html(($done ? sprintf($imp ? /* translators: %s: number of people */ _n('%s person confirmed the text as it was.', '%s people confirmed the text as it was.', $done, 'workforce-one') : /* translators: %s: number of people */ _n('%s person read the text as it was.', '%s people read the text as it was.', $done, 'workforce-one'), number_format_i18n($done)) . ' ' : '') . __('For a real change, turn it on; for a typing mistake, leave it off.', 'workforce-one')); ?></small></label><input type="checkbox" class="an-sw" id="an-again" name="again" value="1" data-an-again <?php checked((int) $form['again'], 1); ?>></div>
        <div class="an-two"><a class="an-gh" href="<?php echo esc_url($back_url); ?>"><?php esc_html_e('Cancel', 'workforce-one'); ?></a><button type="submit" class="an-pri" data-an-save data-again="<?php esc_attr_e('Save and ask again', 'workforce-one'); ?>"><?php esc_html_e('Save', 'workforce-one'); ?></button></div>
    </form>
</div>
