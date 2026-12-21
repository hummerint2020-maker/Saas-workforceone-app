<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

interface Random
{
    public function bytes(int $length): string;
}
