<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/** What one check came to, and when to try once more (only after a first network or HQ failure in a row). */
final class Outcome
{
    /** @var string */ public $result;
    /** @var string */ public $reason;
    /** @var int|null */ public $retryAt;

    public function __construct(string $result, string $reason = '', ?int $retryAt = null)
    {
        $this->result = $result;
        $this->reason = $reason;
        $this->retryAt = $retryAt;
    }
}
