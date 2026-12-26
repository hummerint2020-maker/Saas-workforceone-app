<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * Groq chat completions for the Report Center questions (owner's build 3.31.175.3): the same two calls as Gemini (pick a query, explain
 * the plugin's numbers), through Groq's OpenAI-compatible API. The key goes in the Authorization header only.
 *
 * Pure: no WordPress calls.
 */
final class Groq
{
    public const MODEL = 'openai/gpt-oss-120b';
    public const URL = 'https://api.groq.com/openai/v1/chat/completions';

    /** @param array<string,mixed> $data @param array<string,mixed> $schema @return array<string,mixed> */
    public static function body(string $instruction, array $data, array $schema): array
    {
        $schema['type'] = 'object';
        foreach ($schema['properties'] as &$property) {
            $property['type'] = strtolower($property['type']);
            if (isset($property['items']['type'])) $property['items']['type'] = strtolower($property['items']['type']);   // a list of texts (3.31.201)
        }
        unset($property);
        unset($schema['propertyOrdering']);   // Gemini's own word (3.31.211)
        $schema['additionalProperties'] = false;
        return [
            'model' => self::MODEL,
            'messages' => [
                ['role' => 'system', 'content' => $instruction],
                ['role' => 'user', 'content' => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)],
            ],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'report', 'strict' => false, 'schema' => $schema]],
            'reasoning_effort' => 'low',
            'max_completion_tokens' => 4096,
        ];
    }

    /** The JSON the model wrote, only for a finished answer. @return array<string,mixed>|null */
    public static function json(string $body): ?array
    {
        $response = json_decode($body, true);
        $choice = $response['choices'][0] ?? null;
        if (($choice['finish_reason'] ?? '') !== 'stop' || !is_string($choice['message']['content'] ?? null)) return null;
        $answer = json_decode($choice['message']['content'], true);
        return is_array($answer) ? $answer : null;
    }
}
