<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * The licensing setup from wp-config.php, checked. Data\ConstantsConfig reads WordPress and gives the values;
 * this class only decides. The module is on only when WFO_HQ_URL is a non-empty string and the site is not multisite.
 */
final class Config
{
    /** Problems that stop the check (nothing is sent). */
    public const BLOCKING = ['bad_url', 'http_url', 'no_key', 'key_twice', 'bad_key', 'key_file_unreadable', 'bad_site_host', 'no_sodium'];

    public const PATH = '/wp-json/wfo-hq/v1/license/check';

    /** @var bool */ private $enabled;
    /** @var list<string> */ private $problems = [];
    /** @var string */ private $endpoint = '';
    /** @var string|null */ private $key = null;
    /** @var string */ private $keyPrefix = '';
    /** @var string */ private $keySource = '';
    /** @var string|null */ private $site;
    /** @var TrustedKeys */ private $trusted;
    /** @var bool */ private $allowHttp;
    /** @var bool */ private $enforce = false;
    /** @var string */ private $startMode = 'full';

    /**
     * @param array{url?:mixed, key?:mixed, key_file?:mixed, key_file_contents?:string|null, trusted?:mixed, allow_http?:bool, multisite?:bool, home?:string, sodium?:bool} $c
     */
    public static function fromValues(array $c): self
    {
        $self = new self();
        $url = isset($c['url']) && is_string($c['url']) ? trim($c['url']) : '';
        $self->enabled = $url !== '' && empty($c['multisite']);
        $self->allowHttp = !empty($c['allow_http']);
        // Phase 5: WFO_HQ_ENFORCE === true applies the mode; without it the module only observes, as in phase 4.
        $self->enforce = $self->enabled && ($c['enforce'] ?? false) === true;
        $self->startMode = ($c['start_mode'] ?? null) === 'setup' ? 'setup' : 'full';
        $self->trusted = TrustedKeys::fromValues(isset($c['trusted']) && is_array($c['trusted']) ? $c['trusted'] : null);
        $self->site = SiteHost::fromUrl((string) ($c['home'] ?? ''));
        if (!$self->enabled) {
            return $self;
        }

        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        if (!is_array($parts) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($scheme, ['https', 'http'], true) || SiteHost::normalize((string) $parts['host']) === null) {
            $self->problems[] = 'bad_url';
        } elseif ($scheme === 'http' && !$self->allowHttp) {
            $self->problems[] = 'http_url';
        } else {
            $self->endpoint = rtrim($url, '/') . self::PATH;
        }

        $inline = isset($c['key']) && is_string($c['key']) && $c['key'] !== '' ? $c['key'] : null;
        $hasFile = isset($c['key_file']) && is_string($c['key_file']) && $c['key_file'] !== '';
        if ($inline !== null && $hasFile) {
            $self->problems[] = 'key_twice';
        } elseif ($hasFile) {
            $contents = $c['key_file_contents'] ?? null;
            if (!is_string($contents)) {
                $self->problems[] = 'key_file_unreadable';
            } else {
                $self->setKey(trim($contents), 'file');
            }
        } elseif ($inline !== null) {
            $self->setKey(trim($inline), 'constant');
        } else {
            $self->problems[] = 'no_key';
        }

        if ($self->site === null) {
            $self->problems[] = 'bad_site_host';
        }
        if (empty($c['sodium'])) {
            $self->problems[] = 'no_sodium';
        }
        if (isset($c['trusted']) && !is_array($c['trusted'])) {
            $self->problems[] = 'bad_trusted_keys'; // not an array: the shipped list is used, and said so
        }
        if ($self->trusted->kids() === []) {
            $self->problems[] = 'no_trusted_keys';
        }
        return $self;
    }

    private function setKey(string $text, string $source): void
    {
        $this->keySource = $source;
        $raw = preg_match('/^[A-Za-z0-9_-]{43}$/D', $text) ? Base64Url::decode($text) : null;
        if ($raw === null || strlen($raw) !== 32) {
            $this->problems[] = 'bad_key';
            return;
        }
        $this->key = $text;
        $this->keyPrefix = substr($text, 0, 8);
    }

    public function enabled(): bool { return $this->enabled; }

    /** @return list<string> */
    public function problems(): array { return $this->problems; }

    /** @return list<string> the problems that stop the check */
    public function blocking(): array
    {
        return array_values(array_intersect($this->problems, self::BLOCKING));
    }

    public function endpoint(): string { return $this->endpoint; }

    /** The key text for the Authorization header (43 characters); never shown or stored. */
    public function key(): ?string { return $this->key; }

    public function keyPrefix(): string { return $this->keyPrefix; }

    /** constant | file | '' */
    public function keySource(): string { return $this->keySource; }

    public function site(): ?string { return $this->site; }

    public function keys(): TrustedKeys { return $this->trusted; }

    /** WFO_HQ_ENFORCE is true: the site applies the mode (phase 5). */
    public function enforce(): bool { return $this->enforce; }

    /** WFO_HQ_START_MODE: 'setup' for a new company until its first licence, otherwise 'full'. */
    public function startMode(): string { return $this->startMode; }

    /** WFO_HQ_ALLOW_HTTP is set (tests only). */
    public function insecureTestMode(): bool { return $this->allowHttp; }
}
