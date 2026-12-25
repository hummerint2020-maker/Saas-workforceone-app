<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * What the employee can do with a request of theirs: withdraw it, change an approved leave, or open it on the Schedule page. In My
 * requests, both layouts (templates/app/requests.php, requests-waiting.php): the same forms, nonces and words.
 *
 * @var array<string,mixed> $it       the request
 * @var string              $post_url admin-post.php
 * @var array<string,mixed> $new      the New request sheet (working days)
 * @var callable            $num      a number as the reader writes it
 * @var bool                $rw_keep  waiting first (3.31.202): a "Keep it" button beside "Yes, withdraw it" (assets/js/requests-waiting.js)
 */
if (!defined('ABSPATH')) exit;
?>
            <?php if ($it['withdraw'] !== ''): ?>
            <details class="wfo-apv-withdraw">
                <summary class="wfo-apv-btn is-bad is-sm"><?php esc_html_e('Withdraw', 'workforce-one'); ?></summary>
                <form method="post" action="<?php echo esc_url($post_url); ?>">
                    <?php wp_nonce_field('ews_request_withdraw_' . $it['withdraw'] . '_' . (int) $it['id']); ?>
                    <input type="hidden" name="action" value="ews_request_withdraw"><input type="hidden" name="kind" value="<?php echo esc_attr($it['withdraw']); ?>"><input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
                    <p><?php echo $it['withdraw'] === 'leave_cancel' ? (!empty($it['again']) ? esc_html__('Withdraw the change? The leave stays as it is; you can ask again later.', 'workforce-one') : esc_html__('Withdraw the cancellation? The leave stays as it is, and a leave can be cancelled only once.', 'workforce-one')) : ($it['withdraw'] === 'leave' ? esc_html__('Withdraw it? The days go back to your balance.', 'workforce-one') : ($it['withdraw'] === 'swap' ? esc_html__('Withdraw it? Your colleague will no longer be asked, and is told.', 'workforce-one') : esc_html__('Withdraw it? Nobody will need to decide it.', 'workforce-one'))); ?></p>
                    <?php if (!empty($rw_keep)): ?><button type="button" class="wfo-apv-btn" data-rw-keep hidden><?php esc_html_e('Keep it', 'workforce-one'); ?></button><?php endif; ?><button type="submit" class="wfo-apv-btn is-bad"><?php esc_html_e('Yes, withdraw it', 'workforce-one'); ?></button>
                </form>
            </details>
            <?php elseif (!empty($it['change'])): $ch = $it['change']; /* "Change the leave" (3.31.158, owner): all of it before it starts, or the day back at work */ ?>
            <details class="wfo-apv-withdraw wfo-lr-cancel">
                <summary class="wfo-apv-btn is-sm wfo-lr-back"><?php esc_html_e('Change the leave', 'workforce-one'); ?></summary>
                <form class="wfo-lr-change" method="post" action="<?php echo esc_url($post_url); ?>" data-lr-change data-start="<?php echo esc_attr($ch['start']); ?>" data-end="<?php echo esc_attr($ch['max']); ?>" data-days="<?php echo esc_attr((string) $ch['days']); ?>"
                    data-wd="<?php echo esc_attr(wp_json_encode(array_values((array) ($new['working_days'] ?? [])))); ?>"
                    data-t-all="<?php /* translators: %s: number of days */ esc_attr_e('The whole leave is cancelled; %s days go back to your balance.', 'workforce-one'); ?>"
                    data-t-back="<?php /* translators: 1: first day, 2: last day, 3: days left, 4: days back */ esc_attr_e('The leave becomes %1$s – %2$s (%3$s days). %4$s days go back to your balance.', 'workforce-one'); ?>"
                    data-t-pick="<?php esc_attr_e('Pick the day you are back at work.', 'workforce-one'); ?>">
                    <?php wp_nonce_field('ews_leave_cancel'); ?>
                    <input type="hidden" name="action" value="ews_leave_cancel"><input type="hidden" name="request_id" value="<?php echo (int) $it['id']; ?>"><input type="hidden" name="ews_return" value="requests">
                    <?php if ($ch['whole']): ?>
                    <label class="wfo-lr-opt"><input type="radio" name="lr_mode" value="all"<?php echo $ch['min'] === '' ? ' checked' : ''; ?>><span><b><?php esc_html_e('Cancel all of it', 'workforce-one'); ?></b><small><?php echo esc_html(sprintf(/* translators: %s: number of days */ _n('The %s day goes back to your balance.', 'The %s days go back to your balance.', (int) ceil($ch['days']), 'workforce-one'), $num($ch['days']))); ?></small></span></label>
                    <?php endif; ?>
                    <?php if ($ch['min'] !== ''): ?>
                    <label class="wfo-lr-opt"><input type="radio" name="lr_mode" value="back" checked><span><b><?php echo $ch['whole'] ? esc_html__("I'll be back at work on", 'workforce-one') : esc_html__("I'm back at work on", 'workforce-one'); ?></b><small><?php echo $ch['whole'] ? esc_html__('After its first day, up to its last.', 'workforce-one') : esc_html__('Today or later, up to the last day of the leave.', 'workforce-one'); ?></small>
                        <span class="wfo-lr-date"><input type="date" name="back_on" value="<?php echo esc_attr($ch['min']); ?>" min="<?php echo esc_attr($ch['min']); ?>" max="<?php echo esc_attr($ch['max']); ?>" required aria-label="<?php esc_attr_e('The day you are back at work', 'workforce-one'); ?>"></span></span></label>
                    <?php endif; ?>
                    <p class="wfo-lr-sum" data-lr-sum aria-live="polite"></p>
                    <p class="wfo-lr-note"><?php echo !empty($ch['again']) ? esc_html__('Your manager decides; until then the leave stands as it is. You can change it again later while leave days remain.', 'workforce-one') : esc_html__('Your manager decides; until then the leave stands as it is. This is the one change this leave can have.', 'workforce-one'); ?></p>
                    <button type="submit" class="wfo-apv-btn is-ok"><?php esc_html_e('Send the change', 'workforce-one'); ?></button>
                </form>
            </details>
            <?php elseif (!empty($it['link']) && $it['state'] === 'waiting'): ?>
            <p class="wfo-apv-link"><a href="<?php echo esc_url($it['link']); ?>"><?php esc_html_e('Open it on the Schedule page', 'workforce-one'); ?></a></p>
            <?php endif; ?>
