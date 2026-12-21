<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

/** ews_license_state. */
interface StateStore
{
    /** @return array<string,mixed> */
    public function load(): array;

    /** @param array<string,mixed> $state */
    public function save(array $state): void;
}
