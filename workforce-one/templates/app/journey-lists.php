<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): the list of steps of the first days or of a leaving (3.31.224), written once for everyone with more for
 * a department, and who HR, IT and payroll are.
 *
 * @var array<string,mixed> $me
 * @var string $kind                                  join | leave
 * @var array{join:string,leave:string} $kind_urls
 * @var array<int,list<array<string,mixed>>> $lists   department (0 = everyone) => steps
 * @var bool $read                                    whether they could be read
 * @var array<int,string> $departments
 * @var array<string,array{department:int,count:int,people:list<array{id:int,name:string,off:bool}>}> $who
 * @var list<string> $people                          to add by name
 * @var string $add_when                              when "Add them to Employees" is due
 * @var string $post_url
 * @var array<string,string> $owners
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab = 'lists';
$any = (bool) array_filter($lists);
?>
<div class="wfo-jr">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <div class="jr-two">
    <section class="jr-card" aria-labelledby="jr-list"><h2 id="jr-list"><?php echo $kind === 'leave' ? esc_html__('The leaving, step by step', 'workforce-one') : esc_html__('The first days, step by step', 'workforce-one'); ?></h2>
        <nav class="jr-tabs" aria-label="<?php esc_attr_e('Which list', 'workforce-one'); ?>"><?php foreach (['join' => __('First days', 'workforce-one'), 'leave' => __('Last day', 'workforce-one')] as $k => $n): ?><a href="<?php echo esc_url($kind_urls[$k]); ?>"<?php echo $k === $kind ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html($n); ?></a><?php endforeach; ?></nav>
        <p class="jr-hint"><?php echo $kind === 'leave' ? esc_html__('Written once. The days are worked out from each person\'s last day, without days off and holidays. A change here is for last days written after it.', 'workforce-one') : esc_html__('Written once. The days are worked out from each person\'s first day, without days off and holidays. A change here is for whoever is put on the road after it.', 'workforce-one'); ?></p>
        <?php if (!$any && $read && $me['hr']): ?><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-start"><input type="hidden" name="action" value="ews_journey_starter"><input type="hidden" name="k" value="<?php echo esc_attr($kind); ?>"><?php wp_nonce_field('ews_journey_starter', '_wpnonce', false); ?><p><?php esc_html_e('There is no list yet.', 'workforce-one'); ?></p><button class="jr-pri" type="submit"><?php esc_html_e('Start from the suggested list', 'workforce-one'); ?></button></form><?php endif; ?>
        <?php foreach ($lists as $dept => $rows): if (!$rows && $dept) continue; if (!$rows) continue; ?>
        <h3><?php echo $dept ? esc_html(sprintf(/* translators: %s: a department */ __('More for %s', 'workforce-one'), $departments[$dept] ?? __('a department that is gone', 'workforce-one'))) : esc_html__('Everyone', 'workforce-one'); ?></h3>
        <ul class="jr-lines"><?php foreach ($rows as $line): ?>
            <li><?php if ($me['hr']): ?><details><summary><span class="jr-tx"><b dir="auto"><?php echo esc_html($line['title']); ?></b><small><?php echo esc_html(($owners[$line['owner']] ?? '') . ' · ' . $line['when']); ?></small></span><em><?php esc_html_e('Edit', 'workforce-one'); ?></em></summary>
                <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><input type="hidden" name="action" value="ews_journey_list"><input type="hidden" name="k" value="<?php echo esc_attr($kind); ?>"><input type="hidden" name="line" value="<?php echo (int) $line['id']; ?>"><input type="hidden" name="rev" value="<?php echo (int) $line['rev']; ?>"><?php wp_nonce_field('ews_journey_list', '_wpnonce', false); ?>
                    <?php include __DIR__ . '/journey-line.php'; ?><div class="jr-act is-wide"><button class="jr-pri is-sm" type="submit" name="op" value="save"><?php esc_html_e('Save', 'workforce-one'); ?></button><button class="jr-gh is-bad is-sm" type="submit" name="op" value="delete" formnovalidate><?php esc_html_e('Delete', 'workforce-one'); ?></button></div></form></details>
                <?php else: ?><span class="jr-tx"><b dir="auto"><?php echo esc_html($line['title']); ?></b><small><?php echo esc_html(($owners[$line['owner']] ?? '') . ' · ' . $line['when']); ?></small></span><?php endif; ?></li>
        <?php endforeach; ?></ul>
        <?php endforeach; ?>
        <?php if ($any): ?><p class="jr-hint"><?php echo $kind === 'leave' ? esc_html__('One more is there by itself, on the last day: HR presses "Archive them in Employees".', 'workforce-one') : esc_html(sprintf(/* translators: %s: such as "3 working days before" */ __('One more is there by itself for whoever is not in Employees yet: "Add them to Employees", %s.', 'workforce-one'), $add_when)); ?></p><?php endif; ?>
        <?php if ($me['hr'] && $read): $line = null; ?><details class="jr-fold"<?php echo $any ? '' : ' open'; ?>><summary><?php esc_html_e('Add a step', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><input type="hidden" name="action" value="ews_journey_list"><input type="hidden" name="k" value="<?php echo esc_attr($kind); ?>"><input type="hidden" name="op" value="add"><?php wp_nonce_field('ews_journey_list', '_wpnonce', false); ?><?php include __DIR__ . '/journey-line.php'; ?><button class="jr-pri" type="submit"><?php esc_html_e('Add the step', 'workforce-one'); ?></button></form></details><?php endif; ?>
    </section>

    <section class="jr-card" id="wfo-jr-who" aria-labelledby="jr-who"><h2 id="jr-who"><?php esc_html_e('Who is who', 'workforce-one'); ?></h2>
        <p class="jr-hint"><?php esc_html_e('Choose a department, people by name, or both. Any one of them can finish a step. Their manager is known from Employees.', 'workforce-one'); ?></p>
        <form method="post" action="<?php echo esc_url($post_url); ?>"><?php if ($me['setup']): ?><input type="hidden" name="action" value="ews_journey_groups"><?php wp_nonce_field('ews_journey_groups', '_wpnonce', false); endif; ?>
        <?php foreach ($who as $g => $x): ?>
        <fieldset class="jr-group"><legend><?php echo esc_html($owners[$g]); ?></legend>
            <p class="<?php echo $x['count'] ? 'jr-hint' : 'jr-hint is-bad'; ?>"><?php echo $x['count'] ? esc_html(sprintf(/* translators: %d: people */ _n('%d person will be told', '%d people will be told', $x['count'], 'workforce-one'), $x['count'])) : esc_html($g === 'hr' ? __('Nobody with an app account yet. Nobody can be put on the road before that.', 'workforce-one') : __('Nobody with an app account yet: HR has these steps.', 'workforce-one')); ?></p>
            <?php if ($me['setup']): ?><label><?php esc_html_e('Department', 'workforce-one'); ?><select name="<?php echo esc_attr($g); ?>_department"><option value="0"><?php esc_html_e('None', 'workforce-one'); ?></option><?php foreach ($departments as $d => $n): ?><option value="<?php echo (int) $d; ?>" <?php selected($x['department'], $d); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
            <?php if ($x['people']): ?><ul class="jr-named"><?php foreach ($x['people'] as $p): ?><li><span><bdi><?php echo esc_html($p['name']); ?></bdi><?php if ($p['off']): ?> <small class="is-bad"><?php esc_html_e('left, or has no app account', 'workforce-one'); ?></small><?php endif; ?></span><label class="jr-off"><input type="checkbox" name="<?php echo esc_attr($g); ?>_off[]" value="<?php echo (int) $p['id']; ?>"><?php esc_html_e('Remove', 'workforce-one'); ?><span class="screen-reader-text"> <?php echo esc_html($p['name']); ?></span></label></li><?php endforeach; ?></ul><?php endif; ?>
            <label><?php esc_html_e('Add someone by name', 'workforce-one'); ?><input name="<?php echo esc_attr($g); ?>_add" list="jr-people" autocomplete="off" placeholder="<?php esc_attr_e('Type a name, then choose it', 'workforce-one'); ?>"></label>
            <?php else: ?><p><?php echo esc_html(implode('، ', array_filter(array_merge([$departments[$x['department']] ?? ''], array_column($x['people'], 'name')))) ?: '—'); ?></p><?php endif; ?></fieldset>
        <?php endforeach; ?>
        <?php if ($me['setup']): ?><button class="jr-pri" type="submit"><?php esc_html_e('Save', 'workforce-one'); ?></button><datalist id="jr-people"><?php foreach ($people as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist><?php else: ?><p class="jr-hint"><?php esc_html_e('Whoever manages roles and permissions can change this.', 'workforce-one'); ?></p><?php endif; ?></form>
    </section>
    </div>
</div>
