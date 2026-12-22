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
        $state = json_decode((string) file_get_contents($file), true);
        return is_array($state) ? $state : null;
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
        fwrite($fh, (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fh);
        if (function_exists('fsync')) {
            fsync($fh);
        }
        fclose($fh);
        umask($old);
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

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            $state = json_decode((string) file_get_contents($file), true);
            if (is_array($state) && isset($state['job_id'])) {
                $out[] = $state;
            }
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
