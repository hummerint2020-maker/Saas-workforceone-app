<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

interface Http
{
    /**
     * One POST, no redirects followed.
     * @param array<string,string> $headers
     * @return array{error?:string, status:int, headers:array<string,string>, body:string} header names lower case
     */
    public function post(string $url, array $headers, string $body): array;
}
