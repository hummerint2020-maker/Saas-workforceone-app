<?php

declare(strict_types=1);

namespace WfoAgent;

/**
 * One cycle of the agent (docs/tasks/phase-7-provisioning.md in the HQ repository, §4). Local work first: any job
 * whose state file is not finished is carried on, and no new job is claimed meanwhile. The fixed rule: the site
 * script never runs twice for a company, because it has no rollback.
 */
final class Agent
{
    public const EXIT_OK = 0;
    public const EXIT_FAILED_RESULT = 1;
    public const EXIT_HQ = 2;

    private const DONE_STEPS = ['acknowledged', 'closed_by_hq', 'conflict'];
    /** check_site.py's own limit, in seconds. */
    private const CHECK_TIMEOUT = 600;
    /** invite.php's limit, in seconds. */
    private const INVITE_TIMEOUT = 120;
    /** Before the script starts: HQ's claim runs out after 30 minutes, so after 2 hours with no "running" HQ has the job again. */
    private const GIVE_UP_BEFORE_START = 7200;
    /** A result HQ keeps refusing (not reachable is not a refusal) is set aside after 7 days, loudly. */
    private const GIVE_UP_RESULT = 604800;

    private float $lastRenew = 0.0;

    public function __construct(
        private readonly Config $config,
        private readonly Hq $hq,
        private readonly StateStore $states,
        private readonly Runner $runner,
        private readonly Resources $resources,
        private readonly Log $log,
    ) {
    }

    public function cycle(): int
    {
        foreach ($this->states->all() as $state) {
            if (!in_array($state['step'] ?? '', self::DONE_STEPS, true)) {
                return $this->resume($state);
            }
        }
        // Ask only for the kinds still under this server's limits, so one kind never holds the other back.
        $types = array_keys(array_filter(['create' => !$this->overLimit(), 'resend_invite' => !$this->invitesOverLimit()]));
        if ($types === []) {
            return self::EXIT_OK;
        }
        $answer = $this->hq->jobs($types);
        if ($answer['status'] === 503) {
            $this->log->info('HQ: provisioning is off (' . (string) ($answer['body']['code'] ?? '') . ')');
            return self::EXIT_OK;
        }
        if ($answer['status'] !== 200) {
            $this->log->error('HQ answered ' . $answer['status'] . ' ' . (string) ($answer['body']['code'] ?? '') . ' to the job list');
            return self::EXIT_HQ;
        }
        $job = $answer['body']['jobs'][0] ?? null;
        if (!is_array($job) || !is_int($job['id'] ?? null) || !in_array($job['type'] ?? '', $types, true)) {
            return self::EXIT_OK;
        }
        $id = $job['id'];
        $type = (string) $job['type'];
        $old = $this->states->load($id);
        if ($old !== null) {
            if (self::reached($old, 'starting') || self::reached($old, 'sending')) {
                $this->log->error('HQ offered a job whose site script this agent already started; not claiming it again (look at the job in HQ)', '-', (string) $id);
                return self::EXIT_OK;
            }
            // HQ took the job back before anything ran (its claim ran out) and offers it again: claim it afresh.
            // The resource checks still stop the script if anything exists for the company.
            $this->log->info('HQ offered again a job this agent never started; putting the old state aside', '-', (string) $id);
            $this->states->archive($id);
        }
        return $this->claim($id, $type);
    }

    private function claim(int $id, string $type): int
    {
        $requestId = bin2hex(random_bytes(16));
        $answer = $this->hq->claim($id, $requestId);
        if ($answer['status'] !== 200) {
            $this->log->info('claim refused: ' . $answer['status'] . ' ' . (string) ($answer['body']['code'] ?? ''), '-', (string) $id);
            return in_array($answer['status'], [404, 409], true) ? self::EXIT_OK : self::EXIT_HQ;
        }
        $b = $answer['body'];
        $key = $b['licence']['key'] ?? null;
        $answeredType = is_array($b['job'] ?? null) ? (string) ($b['job']['type'] ?? '') : '';
        if (!is_string($b['claim_token'] ?? null) || !is_string($b['trace_id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $b['trace_id'])
            || $answeredType !== $type
            || ($type === 'create' && (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $key)))) {
            $this->log->error('HQ\'s claim answer is not usable; leaving the job (HQ takes it back when the claim runs out)', '-', (string) $id);
            return self::EXIT_HQ;
        }
        $payload = is_array($b['payload'] ?? null) ? $b['payload'] : [];
        $state = [
            'v' => 1, 'job_id' => $id, 'type' => $type, 'trace_id' => $b['trace_id'], 'claim_token' => $b['claim_token'], 'request_id' => $requestId,
            'payload' => $payload, 'slug' => is_string($payload['slug'] ?? null) ? $payload['slug'] : '', 'steps' => [], 'result' => null, 'child' => null,
        ];
        $state = $this->states->step($state, 'claimed');
        $this->log->info('claimed (' . $type . ')', $state['trace_id'], (string) $id);
        if ($type === 'resend_invite') {
            return $this->invite($state);
        }
        $this->states->writeKey($id, (string) $key);
        return $this->create($state);
    }

    /**
     * 7.3: asks the company site to email its admin a link to set a password (wp eval-file invite.php as the site
     * user). Harmless to repeat, but a run stopped while sending is reported, not sent again, so the admin never gets
     * two emails without Ahmed asking.
     *
     * @param array<string, mixed> $state
     */
    private function invite(array $state): int
    {
        $id = (int) $state['job_id'];
        $problem = Validator::inviteProblem(is_array($state['payload'] ?? null) ? $state['payload'] : []);
        if ($problem !== null) {
            $this->log->error('invite payload refused: ' . $problem, (string) $state['trace_id'], (string) $id);
            return $this->finish($state, 'invalid_payload', 'validate');
        }
        $state = $this->states->step($state, 'validated');
        $user = 'wfo-' . $state['slug'];
        $configs = glob($this->config->get('home_root') . '/' . $user . '/htdocs/*/wp-config.php') ?: [];
        if (count($configs) !== 1) {
            return $this->finish($state, 'site_not_found', 'site');
        }
        $renew = $this->hq->renew($id, (string) $state['claim_token'], (string) $state['trace_id'], 'running');
        if ($renew['status'] !== 200) {
            if (in_array($renew['status'], [404, 409, 422], true) || $this->age($state) > self::GIVE_UP_BEFORE_START) {
                $this->log->info('HQ did not let the invitation go (' . $renew['status'] . ' ' . (string) ($renew['body']['code'] ?? '') . '); nothing was sent', (string) $state['trace_id'], (string) $id);
                $this->states->forget($id);
                return self::EXIT_OK;
            }
            return self::EXIT_HQ;
        }
        $out = $this->outFile($id);
        @unlink($out);
        // A fresh word for this run: invite.php prints it back, so no other line can pose as its answer.
        $state['invite_nonce'] = bin2hex(random_bytes(8));
        $state = $this->states->step($state, 'sending');
        // WP-CLI's own config is not read (the site user could plant one that runs code); no packages either.
        $child = $this->runner->start(
            [$this->config->get('sudo'), '-u', $user, '-H', '--', $this->config->get('env'), 'WP_CLI_CONFIG_PATH=/dev/null', $this->config->get('wp'),
                '--path=' . dirname($configs[0]), '--skip-themes', '--skip-packages',
                'eval-file', $this->config->get('invite_script'), $this->config->get('admin_user'), (string) $state['invite_nonce']],
            $out
        );
        $state['child'] = ['pid' => $child['pid'], 'start' => $child['start'], 'at' => time()];
        $this->states->save($state);
        $exit = $this->runner->wait($child, self::INVITE_TIMEOUT, static fn (): bool => true);
        return $this->inviteOutcome($state, $exit === null ? 'timeout' : 'exit ' . $exit);
    }

    /**
     * Judges an invitation by the one line invite.php printed (it wins over the exit code: the email may have gone
     * even if WP-CLI failed afterwards). No line: the email is reported as not sent.
     *
     * @param array<string, mixed> $state
     */
    private function inviteOutcome(array $state, string $how): int
    {
        $id = (int) $state['job_id'];
        $out = $this->outFile($id);
        $nonce = preg_quote((string) ($state['invite_nonce'] ?? ''), '/');
        $said = [];
        foreach (is_file($out) ? (file($out, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
            if (preg_match('/^result=(ok|user_not_found|not_company_admin|mail_failed) ' . $nonce . '$/D', $line, $m)) {
                $said[] = $m[1];
            }
        }
        if (count($said) !== 1) {
            $this->log->error('invite.php gave ' . count($said) . ' answers (' . $how . ')', (string) $state['trace_id'], (string) $id);
            return $this->finish($state, 'mail_failed', count($said) === 0 ? 'wp_cli' : 'answers');
        }
        if ($how !== 'exit 0') {
            $this->log->error('invite.php answered ' . $said[0] . ' but ended with ' . $how, (string) $state['trace_id'], (string) $id);
        }
        return $this->finish($state, $said[0], $said[0] === 'ok' ? '' : 'invite');
    }

    /**
     * An invitation started by an earlier run of the agent: let it end (or stop it after its time), then read its
     * answer. It is never started a second time.
     *
     * @param array<string, mixed> $state
     */
    private function resumeInvite(array $state): int
    {
        $child = is_array($state['child'] ?? null) ? $state['child'] : [];
        $pid = (int) ($child['pid'] ?? 0);
        while (Runner::alive($pid, (string) ($child['start'] ?? ''))) {
            if (time() > (int) ($child['at'] ?? 0) + self::INVITE_TIMEOUT) {
                $this->runner->kill($pid);
                break;
            }
            usleep(200000);
        }
        return $this->inviteOutcome($state, 'interrupted');
    }

    /** @param array<string, mixed> $state */
    private function create(array $state): int
    {
        $id = (int) $state['job_id'];
        $problem = Validator::problem($state['payload'], $this->config->get('operator_email'));
        if ($problem !== null) {
            $this->log->error('payload refused: ' . $problem, (string) $state['trace_id'], (string) $id);
            return $this->finish($state, 'invalid_payload', 'validate');
        }
        $state = $this->states->step($state, 'validated');
        $existing = $this->resources->existing((string) $state['slug'], $id);
        if ($existing !== []) {
            $this->log->error('already exists: ' . implode(', ', $existing) . '; the site script is not run', (string) $state['trace_id'], (string) $id);
            return $this->finish($state, 'site_exists', 'resources');
        }
        $state = $this->states->step($state, 'resources_checked');
        if (!is_file($this->states->keyFile($id))) {
            $this->log->error('the licence key file is gone; leaving the job to HQ', (string) $state['trace_id'], (string) $id);
            $this->states->forget($id);
            return self::EXIT_OK;
        }
        $renew = $this->hq->renew($id, (string) $state['claim_token'], (string) $state['trace_id'], 'running');
        if ($renew['status'] !== 200) {
            // Nothing has run. HQ refusing the job, or no answer long after its own claim ran out (HQ then queues the
            // job again), ends this attempt and removes the licence key from the disk.
            if (in_array($renew['status'], [404, 409, 422], true) || $this->age($state) > self::GIVE_UP_BEFORE_START) {
                $this->log->info('HQ did not let the job start (' . $renew['status'] . ' ' . (string) ($renew['body']['code'] ?? '') . '); nothing was run', (string) $state['trace_id'], (string) $id);
                $this->states->forget($id);
                return self::EXIT_OK;
            }
            return self::EXIT_HQ;
        }
        $this->lastRenew = microtime(true);
        $state = $this->states->step($state, 'starting');
        $progress = $this->states->progressFile($id);
        @unlink($progress);
        $payload = $state['payload'];
        $command = [
            $this->config->get('bash'), $this->config->get('new_company_script'),
            '--slug', (string) $payload['slug'], '--name', (string) $payload['name'], '--email', (string) $payload['admin_email'],
            '--base', $this->config->get('base_domain'), '--plugin', $this->config->get('plugin_zip'), '--php', $this->config->get('php_version'),
            '--admin-user', $this->config->get('admin_user'), '--hq-url', $this->config->get('hq_url'),
            '--license-key-file', $this->states->keyFile($id), '--progress-file', $progress,
        ];
        if ($this->config->get('operator_email') !== '') {
            array_push($command, '--operator-email', $this->config->get('operator_email'));
        }
        $child = $this->runner->start($command, $this->outFile($id));
        $state['child'] = ['pid' => $child['pid'], 'start' => $child['start'], 'at' => time()];
        $state = $this->states->step($state, 'creating');
        $this->log->info('site script started (pid ' . $child['pid'] . ')', (string) $state['trace_id'], (string) $id);
        $exit = $this->runner->wait($child, $this->config->int('script_timeout'), fn (): bool => $this->tick($state, 'running'));
        $this->log->info('site script ended: ' . ($exit === null ? 'timeout' : 'exit ' . $exit), (string) $state['trace_id'], (string) $id);
        // A timeout, or a script killed by a signal (exit -1), did not fail on its own: it was stopped.
        return $this->afterScript($state, $exit === null || $exit < 0 ? 'interrupted' : 'script_failed');
    }

    /**
     * @param array<string, mixed> $state
     * @param string $failure the result when the script did not reach its end
     */
    private function afterScript(array $state, string $failure): int
    {
        $id = (int) $state['job_id'];
        $this->states->deleteKey($id);
        $progress = $this->states->progress($id);
        if (($progress['done'] ?? '') !== '1') {
            return $this->finish($state, $failure, $progress['step'] ?? 'preflight');
        }
        $state = $this->states->step($state, 'script_done');
        return $this->checks($state);
    }

    /** @param array<string, mixed> $state */
    private function checks(array $state): int
    {
        $id = (int) $state['job_id'];
        $state = $this->states->step($state, 'checking');
        try {
            $this->hq->renew($id, (string) $state['claim_token'], (string) $state['trace_id'], 'checking');
        } catch (HqUnreachable $e) {
            $this->log->error('renew failed: ' . $e->getMessage(), (string) $state['trace_id'], (string) $id);
        }
        $p = $this->states->progress($id);
        foreach ([['cert', 'ok', 'certificate'], ['private', 'bad', 'private_check'], ['uploads_php', 'runs', 'uploads_check'], ['hq', 'failed', 'first_check']] as [$key, $value, $step]) {
            $bad = $key === 'cert' ? ($p[$key] ?? '') !== $value : ($p[$key] ?? '') === $value;
            if ($bad) {
                return $this->finish($state, 'checks_failed', $step);
            }
        }
        // Checks left running by an earlier run of the agent finish (or are stopped) first: two at once would trip
        // over each other's test user. Then they run again from the start.
        $old = is_array($state['check_child'] ?? null) ? $state['check_child'] : [];
        while (Runner::alive((int) ($old['pid'] ?? 0), (string) ($old['start'] ?? ''))) {
            if (time() > (int) ($old['at'] ?? 0) + self::CHECK_TIMEOUT) {
                $this->runner->kill((int) $old['pid']);
                break;
            }
            usleep(500000);
        }
        $check = $this->runner->start([$this->config->get('python'), $this->config->get('check_site_script'), (string) $state['slug']], $this->outFile($id));
        $state['check_child'] = ['pid' => $check['pid'], 'start' => $check['start'], 'at' => time()];
        $this->states->save($state);
        $exit = $this->runner->wait($check, self::CHECK_TIMEOUT, fn (): bool => $this->tick($state, 'checking'));
        if ($exit !== 0) {
            $this->log->error('check_site.py failed (' . ($exit === null ? 'timeout' : 'exit ' . $exit) . ')', (string) $state['trace_id'], (string) $id);
            return $this->finish($state, 'checks_failed', 'check_site');
        }
        return $this->finish($state, 'ok', '');
    }

    /** @param array<string, mixed> $state */
    private function finish(array $state, string $code, string $step): int
    {
        $id = (int) $state['job_id'];
        $made = ($state['type'] ?? 'create') === 'create' && in_array($code, ['ok', 'checks_failed'], true);
        $state['result'] = [
            'claim_token' => (string) $state['claim_token'], 'trace_id' => (string) $state['trace_id'], 'result_code' => $code,
            'failed_step' => $step, 'site_url' => $made && $state['slug'] !== '' ? $this->config->siteUrl((string) $state['slug']) : '',
        ];
        $this->states->deleteKey($id);
        $state = $this->states->step($state, 'result_pending');
        $this->log->info('result: ' . $code . ($step !== '' ? ' at ' . $step : ''), (string) $state['trace_id'], (string) $id);
        return $this->send($state);
    }

    /** @param array<string, mixed> $state */
    private function send(array $state): int
    {
        $id = (int) $state['job_id'];
        /** @var array<string, string> $result */
        $result = $state['result'];
        try {
            $answer = $this->hq->result($id, $result);
        } catch (HqUnreachable $e) {
            $this->log->error('result not sent yet: ' . $e->getMessage(), (string) $state['trace_id'], (string) $id);
            return self::EXIT_HQ;
        }
        $code = (string) ($answer['body']['code'] ?? '');
        if ($answer['status'] === 200) {
            $this->states->step($state, 'acknowledged');
            $this->log->info('HQ took the result' . (($answer['body']['repeat'] ?? false) === true ? ' (repeat)' : ''), (string) $state['trace_id'], (string) $id);
            return $result['result_code'] === 'ok' ? self::EXIT_OK : self::EXIT_FAILED_RESULT;
        }
        if ($answer['status'] === 409 && $code === 'claim_lost') {
            $this->states->step($state, 'closed_by_hq');
            $this->log->error('HQ closed this job meanwhile; the result was not taken', (string) $state['trace_id'], (string) $id);
            return self::EXIT_FAILED_RESULT;
        }
        if (in_array($answer['status'], [404, 409, 422], true) || $this->age($state) > self::GIVE_UP_RESULT) {
            $this->states->step($state, 'conflict');
            $this->log->error('HQ refused the result: ' . $answer['status'] . ' ' . $code . ' (look at the job in HQ; result ' . $result['result_code'] . ')', (string) $state['trace_id'], (string) $id);
            return self::EXIT_FAILED_RESULT;
        }
        $this->log->error('HQ answered ' . $answer['status'] . ' to the result; sending it again next time', (string) $state['trace_id'], (string) $id);
        return self::EXIT_HQ;
    }

    /** @param array<string, mixed> $state */
    private function resume(array $state): int
    {
        $id = (int) $state['job_id'];
        $trace = (string) $state['trace_id'];
        $this->log->info('carrying on from step ' . (string) $state['step'], $trace, (string) $id);
        if (($state['type'] ?? 'create') === 'resend_invite') {
            switch ($state['step']) {
                case 'claimed':
                case 'validated':
                    return $this->invite($state);
                case 'sending':
                    // Stopped while the site was sending: read what it answered, never send a second email.
                    return $this->resumeInvite($state);
                case 'result_pending':
                    return $this->send($state);
            }
            return self::EXIT_OK;
        }
        switch ($state['step']) {
            case 'claimed':
            case 'validated':
            case 'resources_checked':
                return $this->create($state);
            case 'starting':
                $found = Runner::findByArgument($this->config->get('new_company_script'), $this->states->progressFile($id));
                if ($found !== null) {
                    $state['child'] = $found + ['at' => time()];
                    return $this->waitForOrphan($this->states->step($state, 'creating'));
                }
                if ($this->states->progress($id) === []) {
                    // The script never started: carry on from the checks before it (they stop it if anything exists).
                    return $this->create($state);
                }
                return $this->afterScript($state, 'interrupted');
            case 'creating':
                return $this->waitForOrphan($state);
            case 'script_done':
            case 'checking':
                return $this->checks($state);
            case 'result_pending':
                return $this->send($state);
        }
        return self::EXIT_OK;
    }

    /**
     * The script started by an earlier run of the agent: wait while it lives, then judge it by its progress file.
     *
     * @param array<string, mixed> $state
     */
    private function waitForOrphan(array $state): int
    {
        $child = is_array($state['child'] ?? null) ? $state['child'] : [];
        $pid = (int) ($child['pid'] ?? 0);
        $start = (string) ($child['start'] ?? '');
        // Measured from when the script started, so a hung script is stopped even if the agent restarts many times.
        $deadline = (int) ($child['at'] ?? time()) + $this->config->int('script_timeout');
        while (Runner::alive($pid, $start)) {
            if (time() > $deadline) {
                $this->runner->kill($pid);
                break;
            }
            $this->tick($state, 'running');
            usleep(500000);
        }
        return $this->afterScript($state, 'interrupted');
    }

    /**
     * Renews the claim every renew_every seconds while the script runs. Never stops the script.
     *
     * @param array<string, mixed> $state
     */
    private function tick(array $state, string $stage): bool
    {
        if (microtime(true) - $this->lastRenew < $this->config->int('renew_every')) {
            return true;
        }
        $this->lastRenew = microtime(true);
        try {
            $answer = $this->hq->renew((int) $state['job_id'], (string) $state['claim_token'], (string) $state['trace_id'], $stage);
            if ($answer['status'] !== 200) {
                $this->log->error('renew answered ' . $answer['status'] . ' ' . (string) ($answer['body']['code'] ?? '') . '; the script goes on', (string) $state['trace_id'], (string) $state['job_id']);
            }
        } catch (HqUnreachable $e) {
            $this->log->error('renew failed: ' . $e->getMessage(), (string) $state['trace_id'], (string) $state['job_id']);
        }
        return true;
    }

    /** @param array<string, mixed> $state */
    private static function reached(array $state, string $step): bool
    {
        foreach (is_array($state['steps'] ?? null) ? $state['steps'] : [] as $done) {
            if (($done['step'] ?? '') === $step) {
                return true;
            }
        }
        return false;
    }

    /**
     * Seconds since the job was claimed.
     *
     * @param array<string, mixed> $state
     */
    private function age(array $state): int
    {
        $first = is_array($state['steps'] ?? null) ? ($state['steps'][0]['at'] ?? '') : '';
        $at = strtotime((string) $first);
        return $at === false ? 0 : time() - $at;
    }

    private function invitesOverLimit(): bool
    {
        $count = 0;
        foreach ($this->states->all() as $state) {
            foreach (is_array($state['steps'] ?? null) ? $state['steps'] : [] as $step) {
                $at = strtotime((string) ($step['at'] ?? '')) ?: 0;
                $count += ($step['step'] ?? '') === 'sending' && $at > time() - 3600 ? 1 : 0;
            }
        }
        if ($count >= $this->config->int('max_invites_per_hour')) {
            $this->log->info(sprintf('local limit reached (%d invitations this hour); not taking new ones', $count));
            return true;
        }
        return false;
    }

    private function overLimit(): bool
    {
        $hour = 0;
        $day = 0;
        $now = time();
        foreach ($this->states->all() as $state) {
            foreach (is_array($state['steps'] ?? null) ? $state['steps'] : [] as $step) {
                if (($step['step'] ?? '') === 'creating') {
                    $at = strtotime((string) ($step['at'] ?? '')) ?: 0;
                    $hour += $at > $now - 3600 ? 1 : 0;
                    $day += $at > $now - 86400 ? 1 : 0;
                }
            }
        }
        if ($hour >= $this->config->int('max_create_per_hour') || $day >= $this->config->int('max_create_per_day')) {
            $this->log->info(sprintf('local limit reached (%d this hour, %d today); not taking new sites', $hour, $day));
            return true;
        }
        return false;
    }

    private function outFile(int $id): string
    {
        return rtrim($this->config->get('state_dir'), '/') . '/jobs/' . $id . '.out';
    }
}
