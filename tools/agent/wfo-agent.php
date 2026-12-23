<?php
/**
 * Workforce One agent: makes company sites that HQ queues (docs: tools/agent/README.md).
 *
 *   php /opt/wfo-agent/tools/agent/wfo-agent.php [--config /etc/wfo-agent.conf] [--check] [--verbose]
 *
 * Run every minute by cron as root. One run at a time (a lock file). HQ gives data only (slug, name, email, plan);
 * every command, path and option comes from this file and /etc/wfo-agent.conf.
 * Exit codes: 0 done or nothing to do, 1 a failure result was sent, 2 HQ not reachable, 70 internal error, 78 config.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['Errors', 'Config', 'Log', 'Hq', 'StateStore', 'Validator', 'Resources', 'Runner', 'Agent'] as $class) {
    require __DIR__ . '/src/' . $class . '.php';
}

use WfoAgent\Agent;
use WfoAgent\Config;
use WfoAgent\ConfigError;
use WfoAgent\Hq;
use WfoAgent\HqUnreachable;
use WfoAgent\Log;
use WfoAgent\Resources;
use WfoAgent\Runner;
use WfoAgent\StateStore;

$args = getopt('', ['config:', 'check', 'verbose']);
$configPath = is_string($args['config'] ?? null) ? $args['config'] : '/etc/wfo-agent.conf';
umask(077);
try {
    $config = Config::load($configPath);
} catch (ConfigError $e) {
    fwrite(STDERR, 'wfo-agent: ' . $e->getMessage() . "\n");
    exit(78);
}
$log = new Log($config->get('log_file'), isset($args['verbose']) || isset($args['check']));
$hq = new Hq($config);

if (isset($args['check'])) {
    try {
        $answer = $hq->jobs(['create', 'resend_invite']);
    } catch (HqUnreachable $e) {
        fwrite(STDERR, 'HQ: ' . $e->getMessage() . "\n");
        exit(2);
    }
    $messages = [200 => 'OK: HQ answered and the token works.', 401 => 'HQ refused the token (check agent_token, or the server IP set for it in HQ).', 503 => 'HQ answered, the token is fine; provisioning is off in HQ.'];
    echo ($messages[$answer['status']] ?? 'HQ answered ' . $answer['status'] . '.') . "\n";
    exit($answer['status'] === 200 || $answer['status'] === 503 ? 0 : 2);
}

$lock = fopen($config->get('lock_file'), 'ce'); // e: close-on-exec, so the site script never holds the agent's lock
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // another run is still working
}
try {
    $states = new StateStore($config->get('state_dir'));
    $agent = new Agent($config, $hq, $states, new Runner($config), new Resources($config, $states), $log);
    $code = $agent->cycle();
} catch (HqUnreachable $e) {
    $log->error($e->getMessage());
    $code = 2;
} catch (\Throwable $e) {
    $log->error('internal error: ' . get_class($e) . ': ' . $e->getMessage());
    $code = 70;
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
exit($code);
