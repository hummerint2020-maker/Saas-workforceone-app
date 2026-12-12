<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Leave attachments (3.31.174, docs/tasks/leave-attachments.md; mockup docs/mockups/leave-attachments/sheet): the files field of
 * the leave forms (New request sheet, the Leave page). Only rendered while the feature is on and some type takes files; shown for
 * the type chosen (its <option data-files>), by assets/js/leave-files.js. Two buttons: the camera, or the gallery / Files / Drive.
 * Photos are made smaller on the phone before sending; the server checks everything again.
 *
 * @var string $lf_id    the field's id prefix
 * @var string $lf_class the form's field class (wfo-rq-field | ews-vac-field)
 * @var int    $lf_max   the largest file, in bytes (10 MB or less when the server takes less)
 * @var bool   $lf_show  shown from the start (the first type takes files), so it works without JavaScript too
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$max_label = size_format($lf_max);
?>
<div class="<?php echo esc_attr($lf_class); ?> wfo-lf-field" data-lf-field data-max="<?php echo (int) $lf_max; ?>" data-count="3"
    data-optional="<?php esc_attr_e('(optional)', 'workforce-one'); ?>" data-required="<?php esc_attr_e('(required)', 'workforce-one'); ?>"
    data-msg-required="<?php esc_attr_e('This leave type needs a medical report or another file. Take a photo or choose one before sending.', 'workforce-one'); ?>"
    data-msg-count="<?php /* translators: %d: the most files */ echo esc_attr(sprintf(__('Up to %d files.', 'workforce-one'), 3)); ?>"
    data-msg-size="<?php /* translators: %s: the largest file size */ echo esc_attr(sprintf(__('This file is larger than %s. Take a photo of it instead, or send a smaller copy.', 'workforce-one'), $max_label)); ?>"
    data-msg-kind="<?php esc_attr_e('Only a photo or a PDF can be attached.', 'workforce-one'); ?>"
    data-photo="<?php esc_attr_e('Photo', 'workforce-one'); ?>" data-resized="<?php esc_attr_e('after resizing', 'workforce-one'); ?>" data-remove="<?php esc_attr_e('Remove', 'workforce-one'); ?>"<?php echo empty($lf_show) ? ' hidden' : ''; ?>>
    <label><?php esc_html_e('Medical report or other file', 'workforce-one'); ?> <span class="wfo-optional" data-lf-need><?php esc_html_e('(optional)', 'workforce-one'); ?></span></label>
    <div class="wfo-lf-pick">
        <label class="wfo-lf-btn"><?php echo Icons::svg('camera', 18, 2); ?><span><?php esc_html_e('Take a photo', 'workforce-one'); ?></span><input type="file" name="leave_files[]" accept="image/*" capture="environment" data-lf-input hidden></label>
        <label class="wfo-lf-btn"><?php echo Icons::svg('upload', 18, 2); ?><span><?php esc_html_e('Choose a file', 'workforce-one'); ?></span><input type="file" name="leave_files[]" accept="image/*,application/pdf" multiple data-lf-input hidden></label>
    </div>
    <ul class="wfo-lf-chips" data-lf-chips></ul>
    <p class="wfo-lf-err" role="alert" data-lf-err hidden></p>
    <p class="wfo-lf-hint"><?php /* translators: %s: the largest file size, e.g. 10 MB */ echo esc_html(sprintf(__('Photo or PDF · up to 3 files · %s each. Only your approvers and HR can see it.', 'workforce-one'), $max_label)); ?></p>
</div>
