<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Leave attachments (3.31.174, docs/tasks/leave-attachments.md; mockups docs/mockups/leave-attachments/): a leave's files on its
 * approval card (My approvals, the Leave page), before Approve and Reject, and on the employee's own request (My requests) with
 * remove and "Add a file" while it waits. Nothing is loaded with the page (owner, 2026-11-30): a photo is a "Show" button that
 * opens it over the page (data-wfo-photo); a PDF opens in a new tab.
 *
 * @var array<string,mixed> $lf       TraitLeaveFiles::leave_files_view(): tiles, gone, months, can_view, missing, add, note, locked, leave_id
 * @var string              $post_url admin-post.php
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tiles = (array) $lf['tiles'];
?>
<div class="wfo-lf" data-lf>
    <?php if ($lf['missing']): ?><p class="wfo-lf-note is-warn"><?php echo Icons::svg('alert', 14, 2); ?><span><?php esc_html_e('No file attached. This type needs one; it started needing it after the request was sent, so it can still be decided.', 'workforce-one'); ?></span></p><?php endif; ?>
    <?php if ($tiles || $lf['gone'] || $lf['add'] !== ''): ?>
    <ul class="wfo-lf-tiles">
        <?php foreach ($tiles as $t): $img = !empty($t['photo']); ?>
        <li class="wfo-lf-tile<?php echo $img ? ' is-photo' : ' is-doc'; ?>">
            <?php if ($t['url'] === ''): ?><span class="wfo-lf-doc" aria-hidden="true"><?php echo Icons::svg('lock', 18, 2); ?></span>
            <?php elseif ($img): ?><a href="<?php echo esc_url($t['url']); ?>" class="wfo-lf-doc wfo-lf-show" data-wfo-photo aria-label="<?php echo esc_attr(sprintf(/* translators: %s: file name */ __('Show %s', 'workforce-one'), $t['name'])); ?>"><?php echo Icons::svg('camera', 18, 2); ?><span><?php esc_html_e('Show', 'workforce-one'); ?></span></a>
            <?php else: ?><a href="<?php echo esc_url($t['url']); ?>" class="wfo-lf-doc" target="_blank" rel="noopener" aria-label="<?php echo esc_attr($t['name']); ?>"><span class="wfo-lf-pdf"><?php echo $t['kind'] === 'pdf' ? 'PDF' : 'HEIC'; ?></span></a><?php endif; ?>
            <span><b dir="auto"><?php echo esc_html($t['name']); ?></b><small><?php echo esc_html(($t['kind'] === 'pdf' ? 'PDF' : ($t['kind'] === 'heic' ? __('HEIC photo', 'workforce-one') : __('Photo', 'workforce-one'))) . ' · ' . $t['size']); ?></small></span>
            <?php if ($t['remove'] !== ''): ?><form method="post" action="<?php echo esc_url($post_url); ?>" class="wfo-lf-rm" data-lf-confirm="<?php esc_attr_e('Remove this file?', 'workforce-one'); ?>"><input type="hidden" name="action" value="ews_leave_file_remove"><input type="hidden" name="file_id" value="<?php echo (int) $t['id']; ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($t['remove']); ?>"><button type="submit" class="wfo-lf-x" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: file name */ __('Remove %s', 'workforce-one'), $t['name'])); ?>"><?php echo Icons::svg('close', 14, 2.4); ?></button></form><?php endif; ?>
        </li>
        <?php endforeach; ?>
        <?php if ($lf['gone']): ?><li class="wfo-lf-tile is-gone"><?php echo Icons::svg('close', 16, 2); ?><span><b><?php echo esc_html(sprintf(/* translators: %d: number of files */ _n('%d file deleted', '%d files deleted', (int) $lf['gone'], 'workforce-one'), (int) $lf['gone'])); ?></b><small><?php echo esc_html(sprintf(/* translators: %d: months */ _n('%d month after the leave\'s last day', '%d months after the leave\'s last day', (int) $lf['months'], 'workforce-one'), (int) $lf['months'])); ?></small></span></li><?php endif; ?>
        <?php if ($lf['add'] !== ''): ?>
        <li class="wfo-lf-add"><form method="post" action="<?php echo esc_url($post_url); ?>" enctype="multipart/form-data" data-lf-add><input type="hidden" name="action" value="ews_leave_file_add"><input type="hidden" name="leave_id" value="<?php echo (int) $lf['leave_id']; ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($lf['add']); ?>">
            <label><?php echo Icons::svg('plus', 18, 2.2); ?><span><?php esc_html_e('Add a file', 'workforce-one'); ?></span><input type="file" name="leave_files[]" accept="image/*,application/pdf" data-lf-addinput hidden></label>
            <noscript><button type="submit" class="ews-btn"><?php esc_html_e('Send', 'workforce-one'); ?></button></noscript></form></li>
        <?php endif; ?>
    </ul>
    <?php endif; ?>
    <?php if ($tiles && !$lf['can_view']): ?><p class="wfo-lf-note"><?php echo Icons::svg('lock', 14, 2); ?><span><?php esc_html_e('Only the approvers on its path, administrators and HR can open the files.', 'workforce-one'); ?></span></p><?php endif; ?>
    <?php if ($lf['note'] !== ''): ?><p class="wfo-lf-note"><?php echo Icons::svg('alert', 14, 2); ?><span><?php echo esc_html($lf['note']); ?></span></p>
    <?php elseif (!empty($lf['locked'])): ?><p class="wfo-lf-note"><?php echo Icons::svg('lock', 14, 2); ?><span><?php esc_html_e('Files are locked after the decision.', 'workforce-one'); ?></span></p><?php endif; ?>
</div>
