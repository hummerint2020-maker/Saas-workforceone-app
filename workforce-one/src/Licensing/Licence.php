<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * The fields of a verified licence, shape-checked (unknown keys are ignored, so format v1 can grow).
 */
final class Licence
{
    public const MODES = ['full', 'limited', 'blocked', 'setup'];

    /** @var array<string,mixed> */
    private $data;

    /** @param array<string,mixed> $data */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    /** @param array<mixed,mixed> $p a payload that Token::verify accepted */
    public static function fromArray(array $p): ?self
    {
        $mode = $p['mode'] ?? null;
        if (!is_string($mode) || !in_array($mode, self::MODES, true)) return null;
        $status = $p['status'] ?? null;
        if (!is_string($status) || !preg_match('/^[a-z_]{1,20}$/D', $status)) return null;
        $nextMode = $p['next_mode'] ?? null;
        $nextAt = $p['next_at'] ?? null;
        if (!(($nextMode === null && $nextAt === null) || (is_string($nextMode) && in_array($nextMode, self::MODES, true) && is_int($nextAt)))) return null;
        $plan = $p['plan'] ?? null;
        if (!($plan === null || (is_string($plan) && $plan !== '' && strlen($plan) <= 40))) return null;
        $planVersion = $p['plan_version'] ?? null;
        if (!($planVersion === null || is_int($planVersion))) return null;
        $limits = self::map($p['limits'] ?? null, static function ($v): bool { return is_int($v) && $v >= 0; });
        $features = self::map($p['features'] ?? null, static function ($v): bool { return is_bool($v); });
        if ($limits === null || $features === null) return null;
        $periodEnd = $p['period_end'] ?? null;
        if (!($periodEnd === null || (is_string($periodEnd) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $periodEnd)))) return null;
        $sub = $p['sub'] ?? null;
        if (!is_string($sub) || !isset($p['iat'], $p['exp']) || !is_int($p['iat']) || !is_int($p['exp'])) return null;
        return new self([
            'mode' => $mode, 'status' => $status, 'next_mode' => $nextMode, 'next_at' => $nextAt, 'plan' => $plan, 'plan_version' => $planVersion,
            'limits' => $limits, 'features' => $features, 'period_end' => $periodEnd, 'sub' => $sub, 'iat' => $p['iat'], 'exp' => $p['exp'],
        ]);
    }

    /**
     * @param mixed $value
     * @return array<string,mixed>|null
     */
    private static function map($value, callable $ok): ?array
    {
        if (!is_array($value)) return null;
        foreach ($value as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-z_]{1,40}$/D', $k) || !$ok($v)) return null;
        }
        return $value;
    }

    public function mode(): string { return $this->data['mode']; }
    public function status(): string { return $this->data['status']; }
    public function nextMode(): ?string { return $this->data['next_mode']; }
    public function nextAt(): ?int { return $this->data['next_at']; }
    public function plan(): ?string { return $this->data['plan']; }
    public function planVersion(): ?int { return $this->data['plan_version']; }
    /** @return array<string,int> */
    public function limits(): array { return $this->data['limits']; }
    /** @return array<string,bool> */
    public function features(): array { return $this->data['features']; }
    public function periodEnd(): ?string { return $this->data['period_end']; }
    public function sub(): string { return $this->data['sub']; }
    public function iat(): int { return $this->data['iat']; }
    public function exp(): int { return $this->data['exp']; }

    /** @return array<string,mixed> as stored in ews_license_state */
    public function toArray(): array
    {
        return $this->data;
    }
}
