<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * Google Gemini, shared by every AI feature (docs/tasks/ai-reports.md §3): the schedule planner's assistant (3.31.170) and AI on
 * reports (3.31.172). The address, the model choice, the thinking setting, Google's refusals and the cleaning of written text.
 * The planner's GeminiContract delegates here, unchanged in behaviour.
 *
 * Pure: no WordPress calls.
 */
final class Gemini
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';
    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public static function url(string $model): string
    {
        return sprintf(self::ENDPOINT, rawurlencode($model));
    }

    public static function validModel(string $model): bool
    {
        return (bool) preg_match('/^[a-z0-9.\-]{3,60}$/', $model);
    }

    /** The models this key may use (Google's list), asked when the model in use is not available to it. */
    public static function modelsUrl(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000';
    }

    /**
     * The model to use, from Google's list: one that answers generateContent, a "flash" model first (fast, in the free tier),
     * "flash-lite" before it (the free tier gives it about 25 times as many requests a day: 500 against 20, seen 2026-12), a
     * stable one before a preview or an experiment, the newest version first. '' when none fits.
     * @param string[] $exclude models not to pick (one that is busy now)
     */
    public static function pickModel(int $status, string $body, array $exclude = []): string
    {
        if ($status !== 200) return '';
        $json = json_decode($body, true);
        if (!is_array($json) || !is_array($json['models'] ?? null)) return '';
        $best = ''; $bestKey = null;
        foreach ($json['models'] as $m) {
            if (!is_array($m) || !in_array('generateContent', (array) ($m['supportedGenerationMethods'] ?? []), true)) continue;
            $name = preg_replace('#^models/#', '', (string) ($m['name'] ?? ''));
            if (!self::validModel($name) || strpos($name, 'gemini') !== 0 || in_array($name, $exclude, true)) continue;
            if (preg_match('/(embedding|image|tts|audio|live|vision|thinking|robotics|computer)/', $name)) continue;
            preg_match('/gemini-(\d+(?:\.\d+)?)/', $name, $v);
            $key = [
                strpos($name, 'flash') !== false ? 1 : 0,
                strpos($name, 'lite') !== false ? 1 : 0,
                preg_match('/(preview|exp)/', $name) ? 0 : 1,
                (float) ($v[1] ?? 0),
                -strlen($name),
            ];
            if ($bestKey === null || $key > $bestKey) { $bestKey = $key; $best = $name; }
        }
        return $best;
    }

    /**
     * Light thinking for the models that think before answering (they were slow enough to time out, 2026-12): Gemini 2.5 Flash
     * without thinking, Gemini 3 and later at a low level. Others: nothing is asked.
     * @return array<string,mixed>
     */
    public static function thinking(string $model): array
    {
        if (strpos($model, 'gemini-2.5-flash') === 0) return ['thinkingBudget' => 0];
        if (self::major($model) >= 3) return ['thinkingLevel' => 'low'];
        return [];
    }

    /** The model's main version (gemini-3.5-flash-lite → 3), 0 when its name has none. */
    private static function major(string $model): int
    {
        return preg_match('/^gemini-(\d+)/', $model, $m) ? (int) $m[1] : 0;
    }

    /** Google's own reason for a refusal, for the Audit Log (never the key: Google does not echo it). */
    public static function errorText(string $body): string
    {
        $json = json_decode($body, true);
        $msg = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
        return mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($msg))), 0, 200); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- a pure class that runs without WordPress (unit tests)
    }

    /**
     * A refusal or an unreachable Google, read the same way for every feature. $status 0 = not reached. null when the status is 200.
     * @return array{ok:false,error:string,retry?:int}|null
     */
    public static function failure(int $status, string $body, string $retryAfter = ''): ?array
    {
        if ($status === 0) return ['ok' => false, 'error' => 'reach'];
        if ($status === 200) return null;
        $json = json_decode($body, true);
        $reason = is_array($json) ? (string) ($json['error']['status'] ?? '') . ' ' . json_encode($json['error']['details'] ?? []) : '';
        if ($status === 429 || strpos($reason, 'RESOURCE_EXHAUSTED') !== false) {
            $retry = ctype_digit(trim($retryAfter)) ? (int) trim($retryAfter) : 0;
            if (!$retry && preg_match('/"retryDelay":"(\d+)(?:\.\d+)?s"/', $reason, $m)) $retry = (int) $m[1];
            return ['ok' => false, 'error' => 'quota', 'retry' => $retry];
        }
        if ($status === 401 || $status === 403 || ($status === 400 && strpos($reason, 'API_KEY_INVALID') !== false)) return ['ok' => false, 'error' => 'key'];
        if ($status === 404) return ['ok' => false, 'error' => 'model'];
        if ($status >= 500) return ['ok' => false, 'error' => 'busy'];
        return ['ok' => false, 'error' => 'unreadable'];
    }

    /** The JSON object Gemini wrote (a finished answer only), or null. @return array<string,mixed>|null */
    public static function json(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) return null;
        $cand = $json['candidates'][0] ?? null;
        if (!is_array($cand) || ($cand['finishReason'] ?? '') !== 'STOP') return null;
        $text = $cand['content']['parts'][0]['text'] ?? null;
        if (!is_string($text)) return null;
        $out = json_decode($text, true);
        return is_array($out) ? $out : null;
    }

    /**
     * Gemini's written words: plain text only (no tags, links, control or direction-override characters), at most $max characters;
     * always shown escaped.
     */
    public static function cleanText(string $text, int $max): string
    {
        $text = strip_tags($text); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- a pure class that runs without WordPress (unit tests)
        $text = preg_replace('#\b(?:https?|ftp|javascript|data):\S*#i', '', $text);
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]|\x{202A}|\x{202B}|\x{202C}|\x{202D}|\x{202E}|\x{2066}|\x{2067}|\x{2068}|\x{2069}/u', '', (string) $text);
        $text = trim((string) preg_replace('/[ \t]+/u', ' ', (string) $text));
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }

    /**
     * A request body: the fixed instruction, the data as JSON, a JSON answer of $schema, light thinking. Temperature 0 up to Gemini 2.5;
     * Gemini 3 and later keep Google's own (it asks not to change it for them). $maxTokens covers the thinking too, so the limit
     * leaves room for it: with 1024 a model that thought first could be cut before it wrote a word (3.31.201). $steady: temperature 0
     * for every model, for choosing a report (call 1), where it was measured (docs/tasks/ai-understanding.md: 101 of 101).
     * @param array<string,mixed> $data @param array<string,mixed> $schema @return array<string,mixed>
     */
    public static function body(string $instruction, array $data, array $schema, string $model, int $maxTokens = 4096, bool $light = true, bool $steady = false): array
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]],
            'generationConfig' => ($steady || self::major($model) < 3 ? ['temperature' => 0] : []) + ['responseMimeType' => 'application/json', 'maxOutputTokens' => $maxTokens, 'responseSchema' => $schema],
        ];
        $thinking = self::thinking($model);
        if ($light && $thinking) $body['generationConfig']['thinkingConfig'] = $thinking;
        return $body;
    }
}
