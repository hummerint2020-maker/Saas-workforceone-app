<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

/** Unix time (the licence's iat/exp are Unix seconds; Platform\Clock gives local MySQL time). */
interface Clock
{
    public function now(): int;
}
