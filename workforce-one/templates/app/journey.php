<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222; its look since 3.31.224: docs/mockups/employee-leaving/): the one thing to do now, then everyone on the
 * road, then all that is asked, folded. Works without a script: every button is a form.
 *
 * @var array<string,mixed> $me
 * @var array<string,mixed>|null $next                     journey_next() of whoever comes first; null = nobody is on the road
 * @var list<array{road:array<string,mixed>,chip:array{0:string,1:string}}> $people   everyone on the road they may see, by day
 * @var list<array<string,mixed>> $mine                   asked of me, by day
 * @var list<array<string,mixed>> $others                 with someone else, due in the next two weeks
 * @var array<string,array{open:int,late:int}> $where     by who has it (HR only)
 * @var array{hr:bool,list:bool} $missing                 what must be there before the first one
 * @var callable|null $add_link                           a step => Add employee, filled from it; null: they may not
 * @var string $post_url
 * @var string $lists_url
 * @var string $new_url
 * @var string $bye_url
 * @var array<string,string> $owners
 * @var callable $day
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab = 'road';
$from = 'home';
$say_who = $pips = false;
$most = 60;   // at a time: the rest are on each person's page
$rest = function ($n) use ($most) { if ($n > $most) echo '<p class="jr-hint">' . esc_html(sprintf(/* translators: %d: how many more */ __('and %d more', 'workforce-one'), $n - $most)) . '</p>'; };
$first = $missing['hr'] || $missing['list'];
$row = function (array $x) use ($day) { $p = $x['road']; ?>
    <li><a href="<?php echo esc_url($p['url']); ?>"><span class="jr-av is-<?php echo (int) $p['tone']; ?>" aria-hidden="true"><?php echo esc_html($p['initials']); ?></span><span class="jr-tx"><b dir="auto"><?php echo esc_html($p['name']); ?></b><small><?php echo esc_html(sprintf(/* translators: %s: a day */ $p['kind'] === 'leave' ? ($p['here'] ? __('Last day: %s', 'workforce-one') : __('Left on %s', 'workforce-one')) : __('First day: %s', 'workforce-one'), $day($p['anchor']))); ?></small></span><span class="jr-chip is-<?php echo esc_attr($x['chip'][0]); ?>"><?php echo esc_html($x['chip'][1]); ?></span></a></li>
<?php };
?>
<div class="wfo-jr">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <?php if ($first): ?>
    <section class="jr-hero is-ask"><h2><?php esc_html_e('Before the first one', 'workforce-one'); ?></h2><p><?php echo esc_html($missing['hr'] ? __('Say who HR is: steps without anyone go to them. Then write the list of steps, once for everyone.', 'workforce-one') : __('Write the list of steps, once for everyone. You can start from a suggested one.', 'workforce-one')); ?></p><div class="jr-do"><a class="jr-go" href="<?php echo esc_url($lists_url); ?>"><?php esc_html_e('Lists and people', 'workforce-one'); ?></a></div></section>
    <?php elseif ($next): include __DIR__ . '/journey-next.php'; else: ?>
    <section class="jr-hero is-ok"><h2><?php echo $me['hr'] ? esc_html__('Nobody is on the road now.', 'workforce-one') : esc_html__('Nothing is waiting for you now.', 'workforce-one'); ?></h2><?php if (!$me['hr']): ?><p><?php esc_html_e('You will hear of it when there is a step for you.', 'workforce-one'); ?></p><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($people || ($me['hr'] && !$first)): ?>
    <section class="jr-part" aria-labelledby="jr-people"><div class="jr-bar"><h2 id="jr-people"><?php esc_html_e('On the road', 'workforce-one'); ?></h2><?php if ($me['hr'] && !$missing['hr']): ?><p><a href="<?php echo esc_url($new_url); ?>"><?php echo Icons::svg('plus', 16, 2.4); ?><?php esc_html_e('Someone new', 'workforce-one'); ?></a><a href="<?php echo esc_url($bye_url); ?>"><?php echo Icons::svg('plus', 16, 2.4); ?><?php esc_html_e('A last day', 'workforce-one'); ?></a></p><?php endif; ?></div>
        <?php if ($people): ?><ul class="jr-people"><?php foreach (array_slice($people, 0, 12) as $x) $row($x); ?></ul>
        <?php if (count($people) > 12): ?><details class="jr-fold"><summary><?php echo esc_html(sprintf(/* translators: %d: people */ __('and %d more', 'workforce-one'), count($people) - 12)); ?></summary><ul class="jr-people"><?php foreach (array_slice($people, 12) as $x) $row($x); ?></ul></details><?php endif; ?>
        <?php else: ?><p class="jr-none"><?php esc_html_e('Nobody now', 'workforce-one'); ?></p><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($mine || $others || $where): ?>
    <section class="jr-part">
        <?php if ($mine): ?><details class="jr-fold"><summary id="jr-mine"><?php echo esc_html(sprintf(/* translators: %d: steps */ __('All that you have to do (%d)', 'workforce-one'), count($mine))); ?></summary><ul class="jr-steps"><?php foreach (array_slice($mine, 0, $most) as $s) { $remind = false; include __DIR__ . '/journey-step.php'; } ?></ul><?php $rest(count($mine)); ?></details><?php endif; ?>
        <?php if ($others || $where): ?><details class="jr-fold"><summary id="jr-others"><?php echo esc_html(sprintf(/* translators: %d: steps */ __('With others (%d)', 'workforce-one'), count($others))); ?></summary>
            <?php if ($where): ?><ul class="jr-where"><?php foreach ($owners as $k => $n): if (empty($where[$k])) continue; ?><li><b><?php echo esc_html($k === 'employee' ? __('The person themselves', 'workforce-one') : $n); ?></b><span><?php echo esc_html(sprintf(/* translators: %d: steps */ __('%d open', 'workforce-one'), $where[$k]['open'])); ?><?php if ($where[$k]['late']): ?> · <em class="is-bad"><?php echo esc_html(sprintf(/* translators: %d: steps */ _n('%d late', '%d late', $where[$k]['late'], 'workforce-one'), $where[$k]['late'])); ?></em><?php endif; ?></span></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($others): ?><ul class="jr-steps"><?php foreach (array_slice($others, 0, $most) as $s) { $remind = true; include __DIR__ . '/journey-step.php'; } ?></ul><?php $rest(count($others)); ?><?php else: ?><p class="jr-none"><?php esc_html_e('Nothing due with others in the next two weeks.', 'workforce-one'); ?></p><?php endif; ?></details><?php endif; ?>
    </section>
    <?php endif; ?>
</div>
