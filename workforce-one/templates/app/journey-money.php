<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside another one, so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.224): the advance and the leave balance of someone who is leaving, for HR, payroll and themselves.
 *
 * @var array{rows:list<array{0:string,1:string}>,note:string}|null $money
 */
if (!defined('ABSPATH')) exit;
if ($money): foreach ($money['rows'] as [$k, $v]): ?><p class="jr-row"><span><?php echo esc_html($k); ?></span><b><bdi><?php echo esc_html($v); ?></bdi></b></p><?php endforeach; if ($money['note'] !== ''): ?><p class="jr-hint is-bad"><?php echo esc_html($money['note']); ?></p><?php endif; endif;
