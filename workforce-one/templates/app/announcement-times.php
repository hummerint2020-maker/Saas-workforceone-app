<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: "Change its times" (3.31.208), for whoever manages anyone's announcements: when a planned one is sent, "Confirm by" and
 * "Show until". Not the text.
 *
 * @var object $a
 * @var string $st
 * @var bool $own
 * @var array<string,string>|null $times   after a refused save: what was chosen (the section is open); null otherwise
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
$row = static function (string $id, string $name, string $type, string $label, string $value): void { ?><div class="an-opt is-wide"><label for="<?php echo esc_attr($id); ?>"><b><?php echo esc_html($label); ?></b></label><input type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>"></div><?php };
?>
<details class="an-card an-wd an-tm"<?php echo $times !== null ? ' open' : ''; ?>><summary><?php esc_html_e('Change its times', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" data-an-once><?php wp_nonce_field('ews_announce_times_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_times"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><input type="hidden" name="rev" value="<?php echo (int) $a->rev; ?>">
    <?php
    if ($st === 'planned') $row('an-t-at', 'send_at', 'datetime-local', __('Day and time', 'workforce-one'), $times['send_at'] ?? substr(str_replace(' ', 'T', (string) $a->send_at), 0, 16));
    if ((int) $a->important) $row('an-t-by', 'confirm_by', 'date', __('Confirm by', 'workforce-one'), $times['confirm_by'] ?? (string) $a->confirm_by);
    $row('an-t-until', 'show_until', 'date', __('Show until', 'workforce-one'), $times['show_until'] ?? (string) $a->show_until);
    ?>
    <p><?php $own ? esc_html_e('The text does not change.', 'workforce-one') : esc_html_e('The text does not change, and its writer is told the new times.', 'workforce-one'); ?></p><button type="submit" class="an-pri"><?php esc_html_e('Save the times', 'workforce-one'); ?></button></form></details>
