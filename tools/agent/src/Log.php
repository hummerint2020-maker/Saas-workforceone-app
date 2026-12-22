<?php

declare(strict_types=1);

namespace WfoAgent;

/** One line per event with the trace id. Never pass a token, a claim token or a key here. */
final class Log
{
    public function __construct(private readonly string $file, private readonly bool $echo = false)
    {
    }

    public function info(string $message, string $trace = '-', string $job = '-'): void
    {
        $this->write('info', $message, $trace, $job);
    }

    public function error(string $message, string $trace = '-', string $job = '-'): void
    {
        $this->write('error', $message, $trace, $job);
    }

    private function write(string $level, string $message, string $trace, string $job): void
    {
        $message = (string) preg_replace('/wfoa_[A-Za-z0-9_-]{20,}|[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048](?![A-Za-z0-9_-])/', '[hidden]', $message);
        $message = str_replace(["\r", "\n"], ' ', $message);
        $line = sprintf("%s trace=%s job=%s %s %s\n", gmdate('Y-m-d\TH:i:s\Z'), $trace, $job, $level, $message);
        @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);
        if ($this->echo) {
            fwrite(STDERR, $line);
        }
    }
}
