<?php

declare(strict_types=1);

namespace WfoAgent;

/** Whether anything already exists for a slug: then the site script must not run (it has no rollback). */
final class Resources
{
    public function __construct(private readonly Config $config, private readonly StateStore $states)
    {
    }

    /** @return list<string> what exists (empty: nothing) */
    public function existing(string $slug, int $exceptJob): array
    {
        $found = [];
        $user = 'wfo-' . $slug;
        if (function_exists('posix_getpwnam') && posix_getpwnam($user) !== false) {
            $found[] = 'linux user ' . $user;
        }
        if (file_exists($this->config->get('home_root') . '/' . $user)) {
            $found[] = 'home folder';
        }
        if (file_exists($this->config->get('creds_dir') . '/' . $slug . '.txt')) {
            $found[] = 'logins file';
        }
        if (file_exists($this->config->get('mysql_datadir') . '/wfo_' . str_replace('-', '_', $slug))) {
            $found[] = 'database';
        }
        if (file_exists($this->config->get('nginx_dir') . '/' . $slug . '.' . $this->config->get('base_domain') . '.conf')) {
            $found[] = 'nginx site';
        }
        foreach ($this->states->all() as $state) {
            if ((int) $state['job_id'] !== $exceptJob && ($state['slug'] ?? '') === $slug && in_array('creating', array_column(is_array($state['steps'] ?? null) ? $state['steps'] : [], 'step'), true)) {
                $found[] = 'an earlier agent job (' . (int) $state['job_id'] . ')';
            }
        }
        return $found;
    }
}
