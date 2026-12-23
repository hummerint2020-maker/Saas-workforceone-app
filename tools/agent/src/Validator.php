<?php

declare(strict_types=1);

namespace WfoAgent;

/** The data HQ sends is checked here before anything runs; a field that does not fit = invalid_payload. */
final class Validator
{
    private const RESERVED = ['www', 'hq', 'admin', 'api', 'app', 'mail', 'staging', 'test'];

    /**
     * @param mixed $payload
     * @return string|null the first problem, or null when the payload is fine
     */
    public static function problem($payload, string $operatorEmail): ?string
    {
        if (!is_array($payload) || array_diff(array_keys($payload), ['slug', 'name', 'admin_email', 'plan_code']) !== []) {
            return 'payload fields';
        }
        foreach (['slug', 'name', 'admin_email', 'plan_code'] as $field) {
            if (!is_string($payload[$field] ?? null)) {
                return $field;
            }
        }
        $slug = $payload['slug'];
        if (!preg_match('/^[a-z][a-z0-9-]{1,27}$/D', $slug) || str_ends_with($slug, '-') || str_contains($slug, '--') || in_array($slug, self::RESERVED, true)) {
            return 'slug';
        }
        $name = $payload['name'];
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 100 || str_starts_with($name, '-')
            || preg_match('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name) === 1) {
            return 'name';
        }
        $email = $payload['admin_email'];
        if (!self::plainEmail($email) || ($operatorEmail !== '' && strcasecmp($email, $operatorEmail) === 0)) {
            return 'admin_email';
        }
        if (!preg_match('/^[a-z0-9_-]{1,32}$/D', $payload['plan_code'])) {
            return 'plan_code';
        }
        return null;
    }

    /**
     * Problems with an invite job's data (HQ sends the slug only), or null.
     *
     * @param array<mixed> $payload
     */
    public static function inviteProblem(array $payload): ?string
    {
        if (array_keys($payload) !== ['slug'] || !is_string($payload['slug'])) {
            return 'fields';
        }
        $slug = $payload['slug'];
        if (!preg_match('/^[a-z][a-z0-9-]{1,27}$/D', $slug) || str_ends_with($slug, '-') || str_contains($slug, '--')) {
            return 'slug';
        }
        return null;
    }

    /**
     * A plain address only: it reaches WP-CLI as an argument, where anything starting with "-" or holding shell-like
     * characters (which FILTER_VALIDATE_EMAIL allows in the local part) must never get through.
     */
    public static function plainEmail(string $email): bool
    {
        return strlen($email) <= 190 && preg_match('/^[A-Za-z0-9][A-Za-z0-9._%+-]{0,63}@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\.[A-Za-z]{2,24}$/D', $email) === 1;
    }
}
