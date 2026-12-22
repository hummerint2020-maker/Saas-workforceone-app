<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * A request's levels, who decides each and what became of it: in My requests, both layouts (templates/app/requests.php, requests-waiting.php).
 *
 * @var array<string,mixed> $p    approval_paths()
 * @var callable            $num  a number as the reader writes it
 */
if (!defined('ABSPATH')) exit;
?>
                <ol class="wfo-apv-path">
                    <?php foreach ($p['steps'] as $st): ?><li class="is-<?php echo esc_attr($st['state']); ?>"><span class="wfo-apv-dot" aria-hidden="true"><?php echo isset($st['mark']) && $st['state'] !== 'done' ? esc_html($st['mark']) : ($st['state'] === 'done' ? '✓' : ($st['state'] === 'rejected' ? '✕' : esc_html($num($st['order'])))); ?></span><div><b><?php echo esc_html($st['label'] . ($st['who'] !== '' ? ' · ' . $st['who'] : '')); ?></b><small><?php echo esc_html($st['sub']); ?></small><?php if (($st['why'] ?? '') !== ''): ?><small class="wfo-apv-pwhy"><?php echo esc_html($st['why']); ?></small><?php endif; ?></div></li><?php endforeach; ?>
                </ol>
