<?php
/**
 * Test only (tests/e2e_licensing.py): copied to the test site's mu-plugins and removed by the test; never part of the plugin.
 * While the option ews_e2e_hq is set it plays Workforce One HQ: it defines the licensing constants (WFO_HQ_URL and a test
 * key, and trusts the test-only signing key made from 32 x 0x07), logs every request to hq.e2e.test in ews_e2e_hq_log and
 * answers from the queue ews_e2e_hq_queue, in order. Each entry is {status, body, headers}, {error: true}, or {sign: {...}}:
 * a licence signed like HQ signs it (HQ's field order), for the request's own site and nonce unless the entry overrides them,
 * with optional tamper / kid / iat_offset / exp_offset / next_at_offset. ews_e2e_hq_enforce defines WFO_HQ_ENFORCE and
 * ews_e2e_hq_start = 'setup' defines WFO_HQ_START_MODE (phase 5). An empty queue answers 503.
 */
if (!get_option('ews_e2e_hq')) return;

$ews_e2e_pair = sodium_crypto_sign_seed_keypair(str_repeat("\x07", 32));
$ews_e2e_b64 = function ($b) { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); };
if (!defined('WFO_HQ_URL')) define('WFO_HQ_URL', 'https://hq.e2e.test');
if (!defined('WFO_HQ_LICENSE_KEY')) define('WFO_HQ_LICENSE_KEY', $ews_e2e_b64(str_repeat("\x11", 32)));
if (!defined('WFO_HQ_TRUSTED_KEYS')) define('WFO_HQ_TRUSTED_KEYS', ['e2e' => $ews_e2e_b64(sodium_crypto_sign_publickey($ews_e2e_pair))]);
// Phase 5 (tests/e2e_licensing_enforce.py): enforcement and the start mode, from test options.
if (get_option('ews_e2e_hq_enforce') && !defined('WFO_HQ_ENFORCE')) define('WFO_HQ_ENFORCE', true);
if (get_option('ews_e2e_hq_start') === 'setup' && !defined('WFO_HQ_START_MODE')) define('WFO_HQ_START_MODE', 'setup');

add_filter('pre_http_request', function ($pre, $args, $url) use ($ews_e2e_pair, $ews_e2e_b64) {
    if (parse_url((string) $url, PHP_URL_HOST) !== 'hq.e2e.test') return $pre;
    $log = (array) get_option('ews_e2e_hq_log', []);
    $log[] = ['method' => (string) ($args['method'] ?? ''), 'url' => (string) $url, 'headers' => (array) ($args['headers'] ?? []), 'body' => (string) ($args['body'] ?? ''),
              'redirection' => $args['redirection'] ?? null, 'sslverify' => $args['sslverify'] ?? null];
    update_option('ews_e2e_hq_log', $log, false);
    $queue = (array) get_option('ews_e2e_hq_queue', []);
    $next = array_shift($queue);
    update_option('ews_e2e_hq_queue', $queue, false);
    $reply = function ($code, $body, $headers = []) {
        return ['headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary($headers), 'body' => (string) $body, 'response' => ['code' => (int) $code, 'message' => ''], 'cookies' => [], 'filename' => null];
    };
    if (!is_array($next)) return $reply(503, '{"code":"unavailable","message":"empty test queue","data":{"status":503}}', ['retry-after' => '300']);
    if (!empty($next['error'])) return new WP_Error('http_request_failed', 'cURL error 28: timed out after hq.e2e.test');
    if (isset($next['sign'])) {
        $req = json_decode((string) ($args['body'] ?? ''), true);
        $s = (array) $next['sign'];
        $now = time();
        $payload = ['v' => 1, 'kid' => $s['kid'] ?? 'e2e', 'sub' => 'e2e-co', 'site' => $s['site'] ?? ($req['site'] ?? ''), 'nonce' => $s['nonce'] ?? ($req['nonce'] ?? ''),
            'mode' => $s['mode'] ?? 'full', 'status' => $s['status'] ?? 'active', 'next_mode' => $s['next_mode'] ?? null, 'next_at' => isset($s['next_at_offset']) ? $now + (int) $s['next_at_offset'] : ($s['next_at'] ?? null),
            'plan' => $s['plan'] ?? 'basic', 'plan_version' => 1, 'limits' => $s['limits'] ?? ['max_employees' => 25, 'max_daily_workers' => 10],
            'features' => $s['features'] ?? ['breaks' => true], 'period_end' => $s['period_end'] ?? null,
            'iat' => $now + (int) ($s['iat_offset'] ?? 0), 'exp' => $now + (int) ($s['exp_offset'] ?? 7 * 86400)];
        $enc = $ews_e2e_b64((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $token = $enc . '.' . $ews_e2e_b64(sodium_crypto_sign_detached('wfohq.licence.v1.' . $enc, sodium_crypto_sign_secretkey($ews_e2e_pair)));
        if (!empty($s['tamper'])) $token[5] = $token[5] === 'A' ? 'B' : 'A';
        return $reply(200, $token, ['content-type' => 'text/plain; charset=utf-8', 'date' => gmdate('D, d M Y H:i:s') . ' GMT']);
    }
    return $reply($next['status'] ?? 200, $next['body'] ?? '', (array) ($next['headers'] ?? []));
}, 10, 3);
