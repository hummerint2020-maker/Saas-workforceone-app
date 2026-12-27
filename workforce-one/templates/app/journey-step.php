<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside another one, so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): one step with its button. Used by journey.php, journey-person.php and journey-mine.php.
 *
 * @var array<string,mixed> $s     the step (journey_for_me()); on the first page also who: name, url, anchor, job, own
 * @var string $from               home | person: where the button comes back to
 * @var bool $say_who              whether to say who has it also when it is me
 * @var bool $remind               whether "Remind" is offered
 * @var callable|null $add_link    a step => Add employee, filled from it
 * @var string $post_url
 * @var array<string,string> $owners
 * @var callable $day
 * @var callable $why
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$who = $s['who']['name'] ?? '';
$full = $who !== '' ? $s['title'] . ', ' . $who : $s['title'];
$form = function ($action, $class, $label, $said, $icon = '') use ($s, $from, $post_url) {
    ?><form method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews_journey_<?php echo esc_attr($action); ?>"><input type="hidden" name="step" value="<?php echo (int) $s['id']; ?>"><input type="hidden" name="from" value="<?php echo esc_attr($from); ?>"><?php wp_nonce_field('ews_journey_' . $action . '_' . (int) $s['id'], '_wpnonce', false); ?><button type="submit" class="<?php echo esc_attr($class); ?>" aria-label="<?php echo esc_attr($said); ?>"><?php echo $icon; ?><?php echo esc_html($label); ?></button></form><?php
};
$note = $s['state'] === 'open' ? $why($s) : '';
?>
<li class="jr-step is-<?php echo esc_attr($s['state']); ?><?php echo $s['state'] === 'open' ? ' is-' . esc_attr($s['when']) : ''; ?>">
    <div class="jr-tx">
        <b dir="auto"><?php if ($s['state'] === 'done') echo Icons::svg('check', 16, 2.6); ?><?php echo esc_html($s['title']); ?></b>
        <small><?php if ($who !== '' && empty($s['who']['own'])): ?><a href="<?php echo esc_url($s['who']['url']); ?>"><bdi><?php echo esc_html($who); ?></bdi></a> · <?php endif; ?><?php
        if ($s['state'] === 'done') echo esc_html(sprintf(/* translators: 1: a name, 2: a day */ __('Done by %1$s, %2$s', 'workforce-one'), $s['done_name'], $day($s['done_at'])));
        elseif ($s['state'] === 'skipped' && $s['note'] === '') esc_html_e('Not needed', 'workforce-one');
        elseif ($s['state'] === 'skipped') echo esc_html(sprintf(/* translators: 1: a name, 2: the reason */ __('Not needed, says %1$s: %2$s', 'workforce-one'), $s['done_name'], $s['note']));
        else {
            if ($s['when'] === 'late') echo '<em class="is-bad">' . esc_html(sprintf(/* translators: %s: a day */ __('Late, was due %s', 'workforce-one'), $day($s['due']))) . '</em>';
            elseif ($s['when'] === 'today') echo '<em>' . esc_html__('Today', 'workforce-one') . '</em>';
            else echo esc_html(sprintf(/* translators: %s: a day */ __('By %s', 'workforce-one'), $day($s['due'])));
            if (!$s['mine'] || $say_who) echo ' · ' . esc_html($owners[$s['owes']['as']] ?? '');
        } ?></small>
        <?php if ($note !== '' && $s['owes']['as'] !== $s['owner']): ?><small class="jr-why"><?php echo esc_html($note); ?></small><?php endif; ?>
    </div>
    <?php if ($s['tick'] && ($s['mine'] || $from === 'person')) $form('tick', in_array($s['when'], ['late', 'today'], true) ? 'jr-pri is-sm' : 'jr-gh is-sm is-pri', __('Done', 'workforce-one'), sprintf(/* translators: %s: a step */ __('Done: %s', 'workforce-one'), $full), Icons::svg('check', 16, 2.4)); ?>
    <?php if ($s['system'] === 'add_employee' && $s['state'] === 'open' && $s['mine'] && empty($add_link)): ?><small class="jr-why jr-all"><?php esc_html_e('Whoever manages employees adds them.', 'workforce-one'); ?></small><?php endif; ?>
    <?php if ($s['system'] === 'add_employee' && $s['state'] === 'open' && !empty($add_link)): ?><a class="jr-pri is-sm" href="<?php echo esc_url($add_link($s)); ?>"><?php esc_html_e('Add them', 'workforce-one'); ?></a><?php endif; ?>
    <?php if ($remind && !$s['mine'] && $s['state'] === 'open'): if ($s['nudged']): ?><span class="jr-said"><?php esc_html_e('Reminded today', 'workforce-one'); ?></span><?php else: $form('remind', 'jr-gh is-sm', __('Remind', 'workforce-one'), sprintf(/* translators: 1: who has it, 2: a step */ __('Remind %1$s: %2$s', 'workforce-one'), $owners[$s['owes']['as']] ?? '', $full)); endif; endif; ?>
    <?php if ($s['undo'] && $from === 'person') $form('undo', 'jr-link', $s['state'] === 'skipped' ? __('Needed after all', 'workforce-one') : __('Undo', 'workforce-one'), sprintf(/* translators: %s: a step */ __('Undo: %s', 'workforce-one'), $full)); ?>
</li>
