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
        // Working folder "/": the children run as a site user (sudo -u), and WP-CLI cannot start its own helpers
        // (rewrite flush, mysqldump, sendmail) from a folder that user cannot enter, such as cron's /root.
        $proc = proc_open(array_merge([$this->config->get('setsid')], $command), $spec, $pipes, '/', $env);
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
        if (!function_exists('posix_kill')) {
            return;
        }
        // Every process of the child's session, not only its process group: sudo can move its command to a group of its own.
        foreach (glob('/proc/[0-9]*/stat') ?: [] as $file) {
            $other = (int) basename(dirname($file));
            if ($other !== $pid && self::field($other, 3) === (string) $pid) {
                @posix_kill($other, 9);
            }
        }
        @posix_kill(-$pid, 9);
        @posix_kill($pid, 9);
    }

    /** A field of /proc/<pid>/stat counted from the state (0 = state, 1 = ppid, 2 = pgrp, 3 = session, 19 = start time). */
    private static function field(int $pid, int $index): string
    {
        $stat = @file_get_contents('/proc/' . $pid . '/stat');
        if (!is_string($stat) || ($close = strrpos($stat, ')')) === false) {
            return '';
        }
        return explode(' ', trim(substr($stat, $close + 2)))[$index] ?? '';
    }

    /** The process's start time in clock ticks (/proc/<pid>/stat field 22), '' when it is gone. */
    private static function startTime(int $pid): string
    {
        // After "pid (comm)" the fields start at 3 (state); field 22 is the 20th of these. A zombie counts as gone.
        return self::field($pid, 0) === 'Z' ? '' : self::field($pid, 19);
    }

    /**
     * The site script itself when the agent stopped between starting it and saving its pid: a session leader whose
     * command line holds $script and "--progress-file" followed by this job's progress file (so a "tail -f" of the
     * file, or anything else, never matches).
     *
     * @return array{pid: int, start: string}|null
     */
    public static function findByArgument(string $script, string $progressFile): ?array
    {
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
            $cmd = @file_get_contents($file);
            $args = is_string($cmd) ? explode("\0", $cmd) : [];
            $at = array_search('--progress-file', $args, true);
            $pid = (int) basename(dirname($file));
            if (in_array($script, $args, true) && $at !== false && ($args[$at + 1] ?? '') === $progressFile && self::field($pid, 3) === (string) $pid) {
                $start = self::startTime($pid);
                if ($start !== '') {
                    return ['pid' => $pid, 'start' => $start];
                }
            }
        }
        return null;
    }
}
