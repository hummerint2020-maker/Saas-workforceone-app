<?php

declare(strict_types=1);

namespace WfoAgent;

/**
 * HQ's agent endpoints, over HTTPS only (certificate and host checked, no redirects, answers capped at 64 KB).
 * Every address is the configured HQ address plus a fixed path and a whole-number job id.
 *
 * @phpstan-type Answer array{status: int, body: array<string, mixed>}
 */
final class Hq
{
    public const VERSION = '1.0.0';
    private const MAX_ANSWER = 65536;

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @param list<string> $types the job types to ask for
     * @return array{status: int, body: array<string, mixed>}
     */
    public function jobs(array $types): array
    {
        return $this->send('GET', '/agent/jobs?types=' . implode(',', array_intersect($types, ['create', 'resend_invite'])), null);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function claim(int $id, string $requestId): array
    {
        return $this->send('POST', '/agent/jobs/' . $id . '/claim', ['request_id' => $requestId]);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function renew(int $id, string $claimToken, string $traceId, string $stage): array
    {
        return $this->send('POST', '/agent/jobs/' . $id . '/renew', ['claim_token' => $claimToken, 'trace_id' => $traceId, 'stage' => $stage]);
    }

    /**
     * @param array<string, string> $result
     * @return array{status: int, body: array<string, mixed>}
     */
    public function result(int $id, array $result): array
    {
        return $this->send('POST', '/agent/jobs/' . $id . '/result', $result);
    }

    /**
     * @param array<string, string>|null $body
     * @return array{status: int, body: array<string, mixed>}
     */
    private function send(string $method, string $path, ?array $body): array
    {
        if (!function_exists('curl_init')) {
            throw new HqUnreachable('PHP has no curl extension (install php8.3-curl).');
        }
        $ch = curl_init($this->config->get('hq_url') . '/wp-json/wfo-hq/v1' . $path);
        if ($ch === false) {
            throw new HqUnreachable('curl could not start.');
        }
        $answer = '';
        $headers = ['Authorization: Bearer ' . $this->config->get('agent_token'), 'X-WFO-Agent: ' . self::VERSION, 'Accept: application/json'];
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$answer): int {
                if (strlen($answer) + strlen($chunk) > self::MAX_ANSWER) {
                    return 0; // stops the transfer
                }
                $answer .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($this->config->get('ca_file') !== '') {
            $options[CURLOPT_CAINFO] = $this->config->get('ca_file');
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_SLASHES);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($ok === false || $status === 0) {
            throw new HqUnreachable('HQ did not answer: ' . $error);
        }
        $decoded = json_decode($answer, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : []];
    }
}
