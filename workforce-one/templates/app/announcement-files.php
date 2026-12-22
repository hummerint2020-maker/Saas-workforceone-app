<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): the photo and PDF fields of the writing and changing forms.
 *
 * @var array<string,mixed>|null $v   announce_view() with its files
 * @var string $max                   the largest file, e.g. "10 MB"
 * @var int $max_bytes
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
?>
<fieldset class="an-files" data-an-files data-max="<?php echo (int) $max_bytes; ?>" data-total="<?php echo (int) max(0, wp_convert_hr_to_bytes((string) ini_get('post_max_size')) - 65536); ?>" data-too-many="<?php esc_attr_e('The files together were too large to send. Send smaller ones.', 'workforce-one'); ?>" data-too-big="<?php echo esc_attr(sprintf(/* translators: %s: the largest file size, e.g. "10 MB" */ __('A file is larger than %s. Send a smaller copy.', 'workforce-one'), $max)); ?>"><legend class="screen-reader-text"><?php esc_html_e('Photo and PDF', 'workforce-one'); ?></legend>
<?php foreach (['photo' => ['camera', __('Photo', 'workforce-one'), 'image/jpeg,image/png'], 'pdf' => ['reports', __('PDF file', 'workforce-one'), 'application/pdf']] as $w => [$ico, $label, $accept]): $has = $v[$w] ?? null; ?>
    <div class="an-fi" data-an-file>
        <?php if ($has): ?><label class="an-chip"><input type="checkbox" name="remove_<?php echo esc_attr($w); ?>" value="1"><?php echo Icons::svg($ico, 16, 2); ?><span dir="auto"><?php echo esc_html($has['name']); ?></span><small><?php esc_html_e('Remove', 'workforce-one'); ?></small></label><?php endif; ?>
        <label class="an-add"><?php echo Icons::svg($ico, 18, 2); ?><span data-an-name data-empty="<?php echo esc_attr($has ? sprintf(/* translators: %s: "Photo" or "PDF file" */ __('Replace: %s', 'workforce-one'), $label) : $label); ?>"><?php echo esc_html($has ? sprintf(/* translators: %s: "Photo" or "PDF file" */ __('Replace: %s', 'workforce-one'), $label) : $label); ?></span><input type="file" name="ann_<?php echo esc_attr($w); ?>" accept="<?php echo esc_attr($accept); ?>"></label>
        <button type="button" class="an-x" data-an-clear hidden aria-label="<?php echo esc_attr(sprintf(/* translators: %s: "Photo" or "PDF file" */ __('Do not add: %s', 'workforce-one'), $label)); ?>"><?php echo Icons::svg('close', 14, 2.4); ?></button>
    </div>
<?php endforeach; ?>
    <p class="an-err" data-an-file-error role="alert" hidden></p>
</fieldset>
