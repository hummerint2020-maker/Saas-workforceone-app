<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): who wrote it, to whom and when.
 *
 * @var array<string,mixed> $an announce_view()
 */
if (!defined('ABSPATH')) exit;
?>
<div class="an-by"><span class="an-av is-<?php echo (int) $an['tone']; ?>" aria-hidden="true"><?php if ($an['picture'] !== ''): ?><img src="<?php echo esc_url($an['picture']); ?>" alt="" loading="lazy"><?php else: echo esc_html($an['initials']); endif; ?></span><span><b dir="auto"><?php echo esc_html($an['by']); ?></b><small><?php echo esc_html(implode(' · ', array_filter([$an['job'], sprintf(/* translators: %s: who it is for, e.g. "Everyone" or "Sales" */ __('To: %s', 'workforce-one'), $an['to']), $an['when']]))); ?></small></span></div>
