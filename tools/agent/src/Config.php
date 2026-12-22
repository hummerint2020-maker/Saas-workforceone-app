<?php

declare(strict_types=1);

namespace WfoAgent;

/**
 * /etc/wfo-agent.conf (INI). Refused unless only its owner can read it, the owner is the user running the agent,
 * and the HQ address is https. Paths have defaults for a CloudPanel server; tests point them into a temp folder.
 */
final class Config
{
    /** @var array<string, string> */
    private array $values;

    private const DEFAULTS = [
        'state_dir' => '/var/lib/wfo-agent',
        'log_file' => '/var/log/wfo-agent.log',
        'lock_file' => '/run/wfo-agent.lock',
        'new_company_script' => '/opt/wfo-agent/tools/new_company.sh',
        'check_site_script' => '/opt/wfo-agent/tools/lockdown/check_site.py',
        'creds_dir' => '/root/wfo-companies',
        'home_root' => '/home',
        'mysql_datadir' => '/var/lib/mysql',
        'nginx_dir' => '/etc/nginx/sites-enabled',
        'php_version' => '8.3',
        'admin_user' => 'admin',
        'operator_email' => '',
        'ca_file' => '',
        'max_create_per_hour' => '5',
        'max_create_per_day' => '20',
        'script_timeout' => '2700',
        'renew_every' => '300',
        'setsid' => '/usr/bin/setsid',
        'bash' => '/bin/bash',
        'python' => '/usr/bin/python3',
        'sudo' => '/usr/bin/sudo',
        'env' => '/usr/bin/env',
        'wp' => '/usr/local/bin/wp',
        'invite_script' => '/opt/wfo-agent/tools/agent/invite.php',
        'max_invites_per_hour' => '20',
    ];

    /** @param array<string, string> $values */
    private function __construct(array $values)
    {
        $this->values = $values;
    }

    public static function load(string $path): self
    {
        clearstatcache(true, $path);
        if (!is_file($path) || !is_readable($path)) {
            throw new ConfigError('The config file is missing or cannot be read: ' . $path);
        }
        $mode = fileperms($path) & 0777;
        if (($mode & 0077) !== 0) {
            throw new ConfigError(sprintf('The config file must be readable by its owner only (chmod 600 %s); it is %o.', $path, $mode));
        }
        if (function_exists('posix_geteuid') && fileowner($path) !== posix_geteuid()) {
            throw new ConfigError('The config file must belong to the user that runs the agent (root on the server).');
        }
        $ini = parse_ini_file($path, false, INI_SCANNER_RAW);
        if (!is_array($ini)) {
            throw new ConfigError('The config file is not a valid INI file.');
        }
        $values = self::DEFAULTS;
        foreach ($ini as $key => $value) {
            if (!is_string($value)) {
                throw new ConfigError('Config: "' . $key . '" must be a single value.');
            }
            $values[(string) $key] = trim($value);
        }
        foreach (['hq_url', 'agent_token', 'base_domain', 'plugin_zip'] as $required) {
            if (($values[$required] ?? '') === '') {
                throw new ConfigError('Config: "' . $required . '" is required.');
            }
        }
        if (!preg_match('#^https://[a-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~-]+)*/?$#D', $values['hq_url'])) {
            throw new ConfigError('Config: hq_url must be an https:// address such as https://hq.example.com.');
        }
        $values['hq_url'] = rtrim($values['hq_url'], '/');
        if (!preg_match('/^wfoa_[A-Za-z0-9_-]{43}$/D', $values['agent_token'])) {
            throw new ConfigError('Config: agent_token is not an agent token (it starts with wfoa_, as HQ showed it).');
        }
        if (!preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $values['base_domain'])) {
            throw new ConfigError('Config: base_domain is not a domain name.');
        }
        if ($values['operator_email'] !== '' && !Validator::plainEmail($values['operator_email'])) {
            throw new ConfigError('Config: operator_email must be a plain address (letters, digits and . _ % + - before the @).');
        }
        if (!preg_match('/^[a-z0-9_][a-z0-9_.]{0,59}$/D', $values['admin_user'])) {
            throw new ConfigError('Config: admin_user must be a plain login (lowercase letters, digits, _ and .; no @, not starting with -).');
        }
        foreach (['max_create_per_hour', 'max_create_per_day', 'max_invites_per_hour', 'script_timeout', 'renew_every'] as $number) {
            if (!ctype_digit($values[$number]) || (int) $values[$number] < 1) {
                throw new ConfigError('Config: ' . $number . ' must be a whole number above 0.');
            }
        }
        return new self($values);
    }

    public function get(string $key): string
    {
        return $this->values[$key] ?? '';
    }

    public function int(string $key): int
    {
        return (int) ($this->values[$key] ?? 0);
    }

    public function siteUrl(string $slug): string
    {
        return 'https://' . $slug . '.' . $this->values['base_domain'];
    }
}
