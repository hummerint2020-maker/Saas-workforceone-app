<?php

declare(strict_types=1);

namespace WfoAgent;

/**
 * Runs the site script and the checks with proc_open and an argument array (never a shell string), in a session of
 * their own, with a fixed environment and no input. Their output goes to a file beside the job's state (not a pipe),
 * so the script keeps running and finishes even if the agent is stopped half-way.
 */
final class Runner
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Starts a command in its own session. Returns the child's pid and its start time (to recognise it later).
     *
     * @param list<string> $command
     * @return array{proc: resource, pid: int, start: string}
     */
    public function start(array $command, string $outFile): array
    {
        $old = umask(077);
        touch($outFile);
        umask($old);
        chmod($outFile, 0600);
        $spec = [0 => ['file', '/dev/null', 'r'], 1 => ['file', $outFile, 'a'], 2 => ['file', $outFile, 'a']];
        $env = ['PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', 'LANG' => 'C.UTF-8', 'HOME' => '/root'];
        $proc = proc_open(array_merge([$this->config->get('setsid')], $command), $spec, $pipes, null, $env);
        if (!is_resource($proc)) {
            throw new \RuntimeException('Could not start ' . basename($command[1] ?? $command[0]));
        }
        $pid = (int) proc_get_status($proc)['pid'];
        return ['proc' => $proc, 'pid' => $pid, 'start' => self::startTime($pid)];
    }

    /**
     * Waits for a child this process started; $tick runs every few seconds (it renews the claim) and may return
     * false to give up. Returns the exit code, or null after a timeout (the whole session is then killed).
     *
     * @param array{proc: resource, pid: int, start: string} $child
     * @param callable(): bool $tick
     */
    public function wait(array $child, int $timeout, callable $tick): ?int
    {
        $deadline = time() + $timeout;
        $exit = null;
        while (true) {
            $status = proc_get_status($child['proc']);
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                break;
            }
            if (time() > $deadline || !$tick()) {
                $this->kill($child['pid']);
                break;
            }
            usleep(200000);
        }
        proc_close($child['proc']);
        return $exit;
    }

    /**
     * Runs a short command to the end and returns its exit code (null after a timeout).
     *
     * @param list<string> $command
     */
    public function run(array $command, string $outFile, int $timeout): ?int
    {
        return $this->wait($this->start($command, $outFile), $timeout, static fn (): bool => true);
    }

    /** Whether the process from an earlier run of the agent is still the same one, still running. */
    public static function alive(int $pid, string $start): bool
    {
        return $pid > 0 && $start !== '' && self::startTime($pid) === $start;
    }

    public function kill(int $pid): void
    {
        if ($pid <= 1) {
            return;
        }
        if (function_exists('posix_kill')) {
            @posix_kill(-$pid, 9); // the whole session (setsid made the child its leader)
            @posix_kill($pid, 9);
        }
    }

    /** The process's start time in clock ticks (/proc/<pid>/stat field 22), '' when it is gone. */
    private static function startTime(int $pid): string
    {
        $stat = @file_get_contents('/proc/' . $pid . '/stat');
        if (!is_string($stat) || ($close = strrpos($stat, ')')) === false) {
            return '';
        }
        $fields = explode(' ', trim(substr($stat, $close + 2)));
        // After "pid (comm)" the fields start at 3 (state); field 22 is the 20th of these.
        if (($fields[0] ?? '') === 'Z') {
            return '';
        }
        return $fields[19] ?? '';
    }

    /**
     * A running process whose command line holds $argument (the job's progress file): finds the site script when the
     * agent stopped between starting it and saving its pid.
     *
     * @return array{pid: int, start: string}|null
     */
    public static function findByArgument(string $argument): ?array
    {
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
            $cmd = @file_get_contents($file);
            if (is_string($cmd) && in_array($argument, explode("\0", $cmd), true)) {
                $pid = (int) basename(dirname($file));
                $start = self::startTime($pid);
                if ($start !== '') {
                    return ['pid' => $pid, 'start' => $start];
                }
            }
        }
        return null;
    }
}
