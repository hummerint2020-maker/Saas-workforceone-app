<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.224, docs/tasks/employee-journey-leaving.md): the one thing to do now, large. The rest of the page is quiet.
 *
 * @var array{tone:string,title:string,text:string,do:string,step:array<string,mixed>|null,road:array<string,mixed>} $next  journey_next()
 * @var string $from                home | person: where the button comes back to
 * @var bool $pips                  a person's own page: how far they are
 * @var callable|null $add_link     a step => Add employee, filled from it
 * @var string $post_url
 * @var array<string,string> $owners
 * @var callable $owner_of
 * @var callable $day
 */
if (!defined('ABSPATH')) exit;
$r = $next['road'];
$s = $next['step'];
$for = $s ? $s['title'] . ', ' . $r['name'] : '';
$form = function ($action, $id, $field, $label, $said = '', $more = []) use ($from, $post_url) {
    ?><form method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews_journey_<?php echo esc_attr($action); ?>"><input type="hidden" name="<?php echo esc_attr($field); ?>" value="<?php echo (int) $id; ?>"><input type="hidden" name="from" value="<?php echo esc_attr($from); ?>"><?php foreach ($more as $k => $v): ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; wp_nonce_field('ews_journey_' . $action . '_' . (int) $id, '_wpnonce', false); ?><button type="submit" class="jr-go"<?php if ($said !== ''): ?> aria-label="<?php echo esc_attr($said); ?>"<?php endif; ?>><?php echo esc_html($label); ?></button></form><?php
};
?>
<section class="jr-hero is-<?php echo esc_attr($next['tone']); ?>" aria-labelledby="jr-next">
    <?php if ($pips): ?><p class="jr-who"><bdi><?php echo esc_html($r['name']); ?></bdi> · <?php echo esc_html($r['kind'] === 'leave' ? sprintf(/* translators: %s: a day */ $r['here'] ? __('Last day: %s', 'workforce-one') : __('Left on %s', 'workforce-one'), $day($r['anchor'])) : sprintf(/* translators: %s: a day */ __('First day: %s', 'workforce-one'), $day($r['anchor']))); ?></p><?php endif; ?>
    <h2 id="jr-next" dir="auto"><?php echo esc_html($next['title']); ?></h2>
    <?php if ($next['text'] !== ''): ?><p dir="auto"><?php echo esc_html($next['text']); ?></p><?php endif; ?>
    <?php if ($next['do'] !== ''): ?><div class="jr-do"><?php
    if ($next['do'] === 'told'): $form('told', $r['id'], 'road', __('They have been told', 'workforce-one'));
    elseif ($next['do'] === 'ask'): ?><a class="jr-go" href="<?php echo esc_url(add_query_arg('ask', 1, $r['url'])); ?>"><?php esc_html_e('Archive them now', 'workforce-one'); ?></a><?php
    elseif ($next['do'] === 'archive'): ?><form method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews31_employee_archive"><input type="hidden" name="journey_id" value="<?php echo (int) $r['id']; ?>"><input type="hidden" name="rev" value="<?php echo (int) $r['row']->rev; ?>"><?php wp_nonce_field('ews31_employee_archive', '_wpnonce', false); ?><button type="submit" class="jr-go"><?php esc_html_e('Yes, archive them', 'workforce-one'); ?></button></form><a class="jr-no" href="<?php echo esc_url($r['url']); ?>"><?php esc_html_e('Not now', 'workforce-one'); ?></a><?php
    elseif ($next['do'] === 'open' && !$pips): ?><a class="jr-go" href="<?php echo esc_url($r['url']); ?>"><?php esc_html_e('Look at them', 'workforce-one'); ?></a><?php
    elseif ($next['do'] === 'tick'): $form('tick', $s['id'], 'step', __('Done', 'workforce-one'), sprintf(/* translators: %s: a step */ __('Done: %s', 'workforce-one'), $for));
    elseif ($next['do'] === 'remind'): $form('remind', $s['id'], 'step', __('Remind', 'workforce-one'), sprintf(/* translators: 1: who has it, 2: a step */ __('Remind %1$s: %2$s', 'workforce-one'), $owner_of($s, $s['owes']['as']), $for));
    elseif ($next['do'] === 'add' && !empty($add_link)): ?><a class="jr-go" href="<?php echo esc_url($add_link($s)); ?>"><?php esc_html_e('Add them', 'workforce-one'); ?></a><?php endif; ?></div><?php endif; ?>
    <?php $of = $r['open'] + $r['done']; if ($pips && $r['full'] && $of && $r['status'] === 'open'): ?><div class="jr-pips" role="img" aria-label="<?php echo esc_attr(sprintf(/* translators: 1: steps done, 2: steps in all */ __('%1$d of %2$d done', 'workforce-one'), $r['done'], $of)); ?>"><i style="width:<?php echo (int) round($r['done'] / $of * 100); ?>%"></i></div><small><?php echo esc_html(sprintf(/* translators: 1: steps done, 2: steps in all */ __('%1$d of %2$d done', 'workforce-one'), $r['done'], $of)); ?></small><?php endif; ?>
</section>
