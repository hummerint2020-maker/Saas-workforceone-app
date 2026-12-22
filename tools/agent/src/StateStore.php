<?php

declare(strict_types=1);

namespace WfoAgent;

/**
 * One state file per job (jobs/<id>.json, mode 0600, written atomically) so a cut at any moment leaves the last
 * step on disk. The licence key waits in jobs/<id>.key (0600) until the site script has finished.
 */
final class StateStore
{
    private string $dir;

    public function __construct(string $stateDir)
    {
        $this->dir = rtrim($stateDir, '/') . '/jobs';
        if (!is_dir($this->dir)) {
            $old = umask(077);
            if (!mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
                umask($old);
                throw new \RuntimeException('Cannot create the state folder ' . $this->dir);
            }
            umask($old);
        }
    }

    /** @return array<string, mixed>|null */
    public function load(int $id): ?array
    {
        $file = $this->path($id, 'json');
        if (!is_file($file)) {
            return null;
        }
        return $this->read($file);
    }

    /**
     * Reads one state file. One that cannot be read is fatal: skipping it would drop a job that may have started.
     *
     * @return array<string, mixed>
     */
    private function read(string $file): array
    {
        $text = @file_get_contents($file);
        $state = is_string($text) ? json_decode($text, true) : null;
        if (!is_array($state) || !isset($state['job_id'], $state['step'])) {
            throw new \RuntimeException('The state file ' . $file . ' cannot be read. Look at it by hand; the agent takes no new jobs meanwhile.');
        }
        return $state;
    }

    /** @param array<string, mixed> $state */
    public function save(array $state): void
    {
        $id = (int) $state['job_id'];
        $file = $this->path($id, 'json');
        $tmp = $file . '.tmp';
        $old = umask(077);
        $fh = fopen($tmp, 'wb');
        if ($fh === false) {
            umask($old);
            throw new \RuntimeException('Cannot write ' . $tmp);
        }
        $json = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $written = fwrite($fh, $json);
        $flushed = fflush($fh) && (!function_exists('fsync') || fsync($fh));
        fclose($fh);
        umask($old);
        if ($written !== strlen($json) || !$flushed) {
            @unlink($tmp); // a full disk: keep the last good state, never replace it with a cut one
            throw new \RuntimeException('Cannot write ' . $tmp . ' (disk full?)');
        }
        chmod($tmp, 0600);
        if (!rename($tmp, $file)) {
            throw new \RuntimeException('Cannot write ' . $file);
        }
    }

    /**
     * Moves to the next step and saves at once.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public function step(array $state, string $step): array
    {
        $state['step'] = $step;
        $steps = is_array($state['steps'] ?? null) ? $state['steps'] : [];
        $steps[] = ['step' => $step, 'at' => gmdate('Y-m-d\TH:i:s\Z')];
        $state['steps'] = $steps;
        $this->save($state);
        return $state;
    }

    public function writeKey(int $id, string $key): string
    {
        $file = $this->path($id, 'key');
        $old = umask(077);
        file_put_contents($file, $key . "\n");
        umask($old);
        chmod($file, 0600);
        return $file;
    }

    public function keyFile(int $id): string
    {
        return $this->path($id, 'key');
    }

    public function deleteKey(int $id): void
    {
        $file = $this->path($id, 'key');
        if (is_file($file)) {
            unlink($file);
        }
    }

    public function progressFile(int $id): string
    {
        return $this->path($id, 'progress');
    }

    /** Deletes what a job left (the claim was lost before anything ran). */
    public function forget(int $id): void
    {
        foreach (['json', 'key', 'progress'] as $ext) {
            $file = $this->path($id, $ext);
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Puts aside the state of a job that never reached the site script (HQ offered the job again after taking it
     * back), so the job can be claimed again. Kept beside the others as <id>.json.<time>.old for the record.
     */
    public function archive(int $id): void
    {
        $file = $this->path($id, 'json');
        if (is_file($file) && !rename($file, $file . '.' . gmdate('Ymd\THis') . '.old')) {
            throw new \RuntimeException('Cannot put aside ' . $file);
        }
        foreach (['key', 'progress'] as $ext) {
            $other = $this->path($id, $ext);
            if (is_file($other)) {
                unlink($other);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            $out[] = $this->read($file);
        }
        usort($out, static fn (array $a, array $b): int => (int) $a['job_id'] <=> (int) $b['job_id']);
        return $out;
    }

    /** @return array<string, string> the lines of the progress file (key=value; the last step= wins) */
    public function progress(int $id): array
    {
        $file = $this->path($id, 'progress');
        $out = [];
        foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
            if (preg_match('/^([a-z_]{1,20})=([A-Za-z0-9_.-]{0,40})$/D', $line, $m)) {
                $out[$m[1]] = $m[2];
            }
        }
        return $out;
    }

    private function path(int $id, string $ext): string
    {
        return $this->dir . '/' . $id . '.' . $ext;
    }
}
