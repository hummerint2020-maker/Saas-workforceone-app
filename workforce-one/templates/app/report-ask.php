<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * AI on reports: "Ask about the reports" in the Report Center (3.31.172, docs/tasks/ai-reports.md). Since 3.31.213 (owner's choice B,
 * docs/tasks/ai-ask-sheet.md; mockup docs/mockups/ai-ask): one slim bar and a row of ready questions in the page, and the conversation in a
 * sheet. assets/js/report-ask.js replaces only the parts marked data-ai-part, so the sheet and its field stay as they are; without it the
 * sheet shows in the page (#wfo-ai-sheet) and everything is a form.
 * Every value is escaped here: the person's question, the AI's words (already plain text) and the plugin's own numbers.
 *
 * @var list<array<string,mixed>> $chat     the last questions: q, text, status (ok|plain|withheld|unreadable|failed|late), result, link; on the last one ref, follow
 * @var int                       $left     questions left today
 * @var string                    $nonce
 * @var string                    $post_url
 * @var array{type:string,text:string}|null $message
 * @var string                  $ui_lang  ar|en: the page's language
 * @var array{requests:bool,schedule:bool}  $more    3.31.175: the sub-switches
 * @var array<string,string>    $ready    the ready questions, in order
 * @var bool                    $groq
 * @var bool                    $any_more from report-ask-table.php
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\AskButtons;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.

include __DIR__ . '/report-ask-table.php';
$off = $left > 0 ? '' : ' disabled';
$chip = function (string $q) use ($off) { return '<button type="submit" form="wfo-ai-quick" class="wfo-ai-chip" name="text" value="' . esc_attr($q) . '" data-ai-example data-ai-send' . $off . '>' . esc_html($q) . '</button>'; };
$intro = !empty($groq) ? __('Ask about your reports. Groq explains the figures calculated by the plugin.', 'workforce-one') : ($any_more ? __('Ask in your own words about attendance, leave, requests and the schedule. The plugin computes the numbers; Gemini explains them.', 'workforce-one') : __('Ask in your own words about attendance and leave. The plugin computes the numbers; Gemini explains them.', 'workforce-one'));
$sent = !empty($groq) ? __('Sent to Groq: your question, report context and a sample of matching rows with names and figures.', 'workforce-one') : ($any_more ? __('Sent to Google: your question, and the department and employee names in the answer with their numbers only.', 'workforce-one') : __('Sent to Google: your question, and the department and employee names in the report with their numbers only.', 'workforce-one'));
?>
<section class="wfo-ai-ask" data-ai-ask aria-label="<?php esc_attr_e('Ask about the reports', 'workforce-one'); ?>">
    <a class="wfo-ai-bar" href="#wfo-ai-sheet" data-ai-open role="button"><span class="wfo-ai-bar-i"><?php echo Icons::svg('sparkle', 20, 2); ?></span><span><?php esc_html_e('Ask about the reports…', 'workforce-one'); ?></span></a>
    <form class="wfo-ai-quick" id="wfo-ai-quick" method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews_ai_ask"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><?php
        foreach (array_slice($ready, 0, AskButtons::ROW) as $x) echo $chip($x);
        if (count($ready) > AskButtons::ROW): ?><a class="wfo-ai-chip" href="#wfo-ai-sheet" data-ai-open="ready" role="button"><?php esc_html_e('More questions', 'workforce-one'); ?></a><?php endif; ?></form>
    <dialog class="wfo-sheet wfo-ai-sheet" id="wfo-ai-sheet" aria-labelledby="wfo-ai-title">
        <header class="wfo-ai-head"><?php echo Icons::svg('sparkle', 20, 2); ?><h2 id="wfo-ai-title"><?php esc_html_e('Ask about the reports', 'workforce-one'); ?></h2>
            <div data-ai-part="clear"><?php if ($chat): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-ai-reset data-confirm="<?php esc_attr_e('Clear the conversation?', 'workforce-one'); ?>"><input type="hidden" name="action" value="ews_ai_chat_reset"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><button type="submit" class="wfo-ai-clear"><?php esc_html_e('Clear the conversation', 'workforce-one'); ?></button></form><?php endif; ?></div>
            <button type="button" class="wfo-sheet-x" data-wfo-sheet-close aria-label="<?php esc_attr_e('Close', 'workforce-one'); ?>"><?php echo Icons::svg('close', 20, 2); ?></button></header>
        <div class="wfo-ai-chat" data-ai-chat data-ai-part="log" tabindex="-1">
            <?php if (!$chat): ?><p class="wfo-ai-intro"><?php echo esc_html($intro); ?></p><?php endif; ?>
            <?php foreach ($chat as $ci => $c):
                $type = (string) ($c['type'] ?? ''); ?>
            <p class="wfo-ai-me" dir="auto"><?php echo esc_html((string) $c['q']); ?></p>
            <?php if ($type === 'clarify'): // 3.31.191 (docs/tasks/ai-prompts.md): a clarifying question, a suggestion, a name choice. ?>
            <div class="wfo-ai-a wfo-ai-clarify" data-ai-answer tabindex="-1"><p class="wfo-ai-text" dir="auto"><?php echo esc_html((string) $c['text']); ?></p><p class="wfo-ai-label"><?php esc_html_e('Reply in the box below.', 'workforce-one'); ?></p></div>
            <?php elseif ($type === 'suggest'): ?>
            <div class="wfo-ai-a is-refused" data-ai-answer tabindex="-1"><?php if (!empty($c['why']['text'])): ?><p class="wfo-ai-text"><?php echo esc_html((string) $c['why']['text']); ?></p><?php endif; ?>
                <div class="wfo-ai-try"><?php esc_html_e('Try:', 'workforce-one'); ?> <?php echo $chip((string) $c['text']); ?></div></div>
            <?php elseif ($type === 'choose'): $pending = $ci === count($chat) - 1; ?>
            <div class="wfo-ai-a wfo-ai-clarify" data-ai-answer tabindex="-1"><p class="wfo-ai-text"><?php
                /* translators: 1: how many people, 2: the name as typed */
                if ((string) ($c['who'] ?? '') !== '') echo esc_html(sprintf(__('%1$d employees in your reports match "%2$s". Which one?', 'workforce-one'), count((array) $c['ids']), (string) $c['who']));
                /* translators: %d: how many people */
                else echo esc_html(sprintf(__('%d employees in your reports match that name. Which one?', 'workforce-one'), count((array) $c['ids']))); ?></p>
                <?php if ($pending): ?><div class="wfo-ai-choices"><?php foreach ((array) $c['names'] as $i => $nm): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-ai-choice><input type="hidden" name="action" value="ews_ai_ask"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><input type="hidden" name="choice" value="<?php echo (int) $i; ?>"><button type="submit"><?php echo esc_html((string) $nm[0]); ?><?php if ((string) $nm[1] !== ''): ?> <span>· <?php echo esc_html((string) $nm[1]); ?></span><?php endif; ?></button></form><?php endforeach; ?></div>
                <p class="wfo-ai-label"><?php esc_html_e('This does not count as a new question.', 'workforce-one'); ?></p><?php endif; ?></div>
            <?php elseif (isset($c['result'])): include __DIR__ . '/report-ask-answer.php';
            endif; endforeach; ?>
            <details class="wfo-ai-ready" data-ai-ready<?php echo $chat ? '' : ' open'; ?>><summary><?php esc_html_e('Ready questions', 'workforce-one'); ?></summary><div><?php foreach ($ready as $x) echo $chip($x); ?></div></details>
        </div>
        <footer class="wfo-ai-ft">
            <div data-ai-part="msg"><?php if ($message && $message['text'] !== ''): ?><div class="ews-notice wfo-ai-msg is-<?php echo esc_attr($message['type']); ?>" role="<?php echo $message['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo esc_html($message['text']); ?></div><?php endif; ?></div>
            <form class="wfo-ai-row" method="post" action="<?php echo esc_url($post_url); ?>" data-ai-form data-thinking="<?php if (!empty($groq)) esc_attr_e('Groq is working on your question…', 'workforce-one'); else esc_attr_e('Gemini is working on it… This can take up to a minute.', 'workforce-one'); ?>" data-failed="<?php esc_attr_e('The question could not be sent. Try again.', 'workforce-one'); ?>">
                <input type="hidden" name="action" value="ews_ai_ask"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
                <input type="text" name="text" maxlength="300" required autocomplete="off" enterkeyhint="send" aria-label="<?php esc_attr_e('Your question', 'workforce-one'); ?>" placeholder="<?php esc_attr_e('Write your question…', 'workforce-one'); ?>"<?php echo $off; ?>>
                <button type="submit" class="wfo-ai-go" aria-label="<?php esc_attr_e('Ask', 'workforce-one'); ?>"<?php echo $off; ?>><?php echo Icons::svg('arrow', 20, 2.2); ?></button>
            </form>
            <div class="wfo-ai-small" data-ai-part="count" data-left="<?php echo (int) $left; ?>"><p><?php if (!empty($groq)) esc_html_e('Written by Groq from these numbers. It can be wrong.', 'workforce-one'); else esc_html_e('Written by Gemini from these numbers. It can be wrong.', 'workforce-one'); ?> <?php echo esc_html(\WorkforceOne\Ai\Wording::digits(sprintf(/* translators: %d: questions left today */ _n('%d question left today.', '%d questions left today.', $left, 'workforce-one'), $left), (string) $ui_lang)); ?></p>
                <details><summary><?php esc_html_e('What is sent?', 'workforce-one'); ?></summary><p><?php echo esc_html($sent); ?></p></details></div>
        </footer>
        <p class="screen-reader-text" data-ai-status role="status"></p>
        <template data-ai-wait><div class="wfo-ai-a wfo-ai-wait" data-ai-waiting><p class="wfo-ai-label"><?php echo Icons::svg('sparkle', 14, 2); ?><span data-ai-wait-text></span></p><i style="width:46%;height:38px"></i><i></i><i style="width:72%"></i></div></template>
    </dialog>
</section>
