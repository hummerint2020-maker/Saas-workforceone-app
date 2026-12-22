<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/** What EffectiveMode::decide() found: the mode the rules give, why, and whether the site applies it. */
final class Effective
{
    /** @var string full | limited | blocked | setup */ public $mode;
    /** @var string observe-independent reason: no_trusted_keys | licence | scheduled | unconfirmed | unverified | first_wait | first_overdue | awaiting_setup */
    public $reason;
    /** @var string a token refusal such as unknown_kid, or '' */ public $detail;
    /** @var bool the site applies the mode (WFO_HQ_ENFORCE and a trusted key) */ public $enforced;
    /** @var Licence|null the stored licence, verified again now */ public $licence;
    /** @var int|null the next moment the result changes by itself */ public $changesAt;
    /** @var string|null */ public $nextMode;
    /** @var int|null */ public $nextAt;
    /** @var bool the verified licence is past its exp */ public $expired;

    public function __construct(string $mode, string $reason, bool $enforced, ?Licence $licence = null, string $detail = '',
                                ?int $changesAt = null, ?string $nextMode = null, ?int $nextAt = null, bool $expired = false)
    {
        $this->mode = $mode;
        $this->reason = $reason;
        $this->enforced = $enforced;
        $this->licence = $licence;
        $this->detail = $detail;
        $this->changesAt = $changesAt;
        $this->nextMode = $nextMode;
        $this->nextAt = $nextAt;
        $this->expired = $expired;
    }

    /** The mode this request runs in. */
    public function applied(): string
    {
        return $this->enforced ? $this->mode : 'full';
    }

    /** What the check reports to HQ as mode_applied. */
    public function reported(): string
    {
        return $this->enforced ? $this->mode : 'none';
    }

    /** A limit from the verified licence; null when there is none (no limit). */
    public function limit(string $key): ?int
    {
        if (!$this->enforced || $this->licence === null) return null;
        $limits = $this->licence->limits();
        return isset($limits[$key]) ? (int) $limits[$key] : null;
    }
}
