<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

final class SystemRandom implements Random
{
    public function bytes(int $length): string
    {
        return random_bytes(max(1, $length));
    }
}
