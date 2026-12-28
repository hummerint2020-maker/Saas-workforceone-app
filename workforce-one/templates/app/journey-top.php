<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside another one, so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): the message after saving, and the tabs of whoever has more than one page.
 *
 * @var array<string,mixed> $me
 * @var array{type:string,text:string}|null $notice
 * @var string $home_url
 * @var string $lists_url
 * @var string $past_url
 * @var string $tab  road | lists | past | '' (a person)
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tabs = array_filter(['road' => [$home_url, __('The road', 'workforce-one')], 'lists' => $me['hr'] || $me['setup'] ? [$lists_url, __('Lists and people', 'workforce-one')] : null, 'past' => $me['hr'] ? [$past_url, __('Finished', 'workforce-one')] : null]);
?>
<?php if ($notice): ?><p class="jr-notice is-<?php echo esc_attr($notice['type']); ?>" role="<?php echo $notice['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo Icons::svg($notice['type'] === 'error' ? 'alert' : 'check', 18, 2); ?><span><?php echo esc_html($notice['text']); ?></span></p><?php endif; ?>
<?php if ($tab !== '' && count($tabs) > 1): /* a page under these has the way back instead */ ?><nav class="jr-tabs" aria-label="<?php esc_attr_e('Employee journey', 'workforce-one'); ?>"><?php foreach ($tabs as $k => [$u, $l]): ?><a href="<?php echo esc_url($u); ?>"<?php echo $tab === $k ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html($l); ?></a><?php endforeach; ?></nav><?php endif; ?>
