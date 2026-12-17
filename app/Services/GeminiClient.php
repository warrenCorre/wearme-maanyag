<?php

namespace App\Services;

use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use LogicException;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

class GeminiClient
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/';

    /**
     * Bumped when the embedding request changes in a way that changes the vectors.
     * v2 sends taskType at the top level of the REST body, where Google applies it;
     * the earlier nested embedContentConfig.taskType was silently ignored.
     */
    private const EMBEDDING_REQUEST_VERSION = 'task-v2';

    /** A healthy connection opens well within a second; a stuck one is better started again. */
    private const CONNECT_TIMEOUT_SECONDS = 4;

    /** @var (callable(RequestInterface, array<string, mixed>): PromiseInterface)|null */
    private static $handler = null;

    /**
     * @param  array<string, mixed>|null  $responseSchema
     */
    public function generateText(
        string $prompt,
        ?string $systemInstruction = null,
        ?array $responseSchema = null,
        ?int $timeoutSeconds = null,
        bool $retryTransient = false,
    ): string {
        $payload = [
            'model' => config('services.gemini.model'),
            'input' => $prompt,
            'store' => false,
        ];

        if ($systemInstruction !== null) {
            $payload['system_instruction'] = $systemInstruction;
        }

        if ($responseSchema !== null) {
            $payload['response_format'] = [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $responseSchema,
            ];
        }

        $response = $this->postInteraction($payload, $timeoutSeconds, $retryTransient);

        if ($response->json('status') !== 'completed') {
            throw new RuntimeException('Gemini did not complete the text interaction.');
        }

        $text = collect($response->json('steps', []))
            ->where('type', 'model_output')
            ->flatMap(fn (array $step): array => $step['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode("\n");

        if ($text === '') {
            throw new RuntimeException('Gemini returned no text output.');
        }

        return $text;
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @param  list<array<string, mixed>>  $tools
     * @return list<array<string, mixed>>
     */
    public function interactWithTools(array $input, array $tools, string $systemInstruction, bool $allowTools = true, ?int $timeoutSeconds = null, bool $retryTransient = false, bool $requireToolCall = false, ?string $model = null): array
    {
        $payload = [
            'model' => $model ?? config('services.gemini.model'),
            'input' => $input,
            'store' => false,
            'system_instruction' => $systemInstruction,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['generation_config'] = ['tool_choice' => $requireToolCall ? 'any' : ($allowTools ? 'auto' : 'none')];
        }

        $response = $this->postInteraction($payload, $timeoutSeconds, $retryTransient);

        $steps = $response->json('steps');

        $status = $response->json('status');

        if (! in_array($status, ['completed', 'requires_action'], true)
            || ! is_array($steps) || ! array_is_list($steps) || $steps === []) {
            throw new RuntimeException('Gemini did not complete the tool interaction.');
        }

        if ($status === 'requires_action' && ! collect($steps)->contains(fn (mixed $step): bool => is_array($step) && ($step['type'] ?? null) === 'function_call')) {
            throw new RuntimeException('Gemini requested an unknown action.');
        }

        foreach ($steps as $step) {
            if (! is_array($step) || ! is_string($step['type'] ?? null)) {
                throw new RuntimeException('Gemini returned an invalid tool step.');
            }
        }

        return $steps;
    }

    /**
     * The model name stored with each embedding, including the request version, so
     * vectors made by an older request shape are treated as stale and re-embedded.
     */
    public static function embeddingIdentity(): string
    {
        return config('services.gemini.embedding_model').'#'.self::EMBEDDING_REQUEST_VERSION;
    }

    /**
     * @return array<int, float>
     */
    public function embedContent(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): array
    {
        $model = config('services.gemini.embedding_model');
        $response = $this->request()
            ->post("models/{$model}:embedContent", [
                'content' => [
                    'parts' => [
                        ['text' => $text],
                    ],
                ],
                'taskType' => $taskType,
            ])
            ->throw();

        $values = $response->json('embedding.values');

        if (! is_array($values) || $values === []) {
            throw new RuntimeException('Gemini returned no embedding values.');
        }

        return $values;
    }

    /**
     * Send one interaction. With $retryTransient, a failure is tried once more inside the time
     * allowance, and a connection that never opened may be tried twice more.
     *
     * @param  array<string, mixed>  $payload
     */
    private function postInteraction(array $payload, ?int $timeoutSeconds, bool $retryTransient): Response
    {
        $deadline = $timeoutSeconds !== null ? hrtime(true) + $timeoutSeconds * 1_000_000_000 : null;
        $remainingSeconds = $timeoutSeconds;
        $retriesLeft = $retryTransient ? 1 : 0;
        $reconnectsLeft = $retryTransient ? 1 : 0;

        while (true) {
            // One slow call must not use up the whole allowance, or the retry below could never start.
            $attemptSeconds = $retriesLeft > 0 && $remainingSeconds !== null && $remainingSeconds >= 8
                ? (int) ceil($remainingSeconds * 0.55) : $remainingSeconds;

            try {
                return $this->request($attemptSeconds, $retryTransient)->post('interactions', $payload)->throw();
            } catch (RequestException|ConnectionException $exception) {
                $delayMilliseconds = $exception instanceof ConnectionException ? 250 : $this->retryDelayMilliseconds($exception);
                $neverConnected = $exception instanceof ConnectionException && $this->neverConnected($exception);

                if ($deadline === null || $delayMilliseconds === null || ($retriesLeft === 0 && ! ($neverConnected && $reconnectsLeft > 0))
                    || $deadline - hrtime(true) < ($delayMilliseconds + 2000) * 1_000_000) {
                    throw $exception;
                }

                $neverConnected && $reconnectsLeft > 0 ? $reconnectsLeft-- : $retriesLeft--;
                Sleep::for($delayMilliseconds)->milliseconds();
                $remainingSeconds = intdiv($deadline - hrtime(true), 1_000_000_000);

                if ($remainingSeconds < 2) {
                    throw $exception;
                }
            }
        }
    }

    /** cURL reports a stalled connection as a "connection" timeout and a slow reply as an "operation" timeout. */
    private function neverConnected(ConnectionException $exception): bool
    {
        return preg_match('/connection timed out|connection timeout|failed to connect|could not connect/i', $exception->getMessage()) === 1;
    }

    private function retryDelayMilliseconds(RequestException $exception): ?int
    {
        $status = $exception->response->status();

        if (in_array($status, [500, 502, 503, 504], true)) {
            return 250;
        }

        if ($status !== 429) {
            return null;
        }

        $retryAfter = $exception->response->header('Retry-After');

        if (! is_string($retryAfter) || ! ctype_digit($retryAfter) || (int) $retryAfter > 1) {
            return null;
        }

        return max(250, (int) $retryAfter * 1000);
    }

    private function request(?int $timeoutSeconds = null, bool $retriesConnection = false): PendingRequest
    {
        $apiKey = config('services.gemini.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new LogicException('The Gemini API key is not configured.');
        }

        // The same handler keeps the connection open, so the second call of a turn skips the handshake.
        self::$handler ??= Utils::chooseHandler();
        $ipVersion = config('services.gemini.ip_version');

        return Http::baseUrl(self::BASE_URL)
            ->setHandler(self::$handler)
            ->when(in_array($ipVersion, ['v4', 'v6'], true), fn (PendingRequest $request): PendingRequest => $request->withOptions(['force_ip_resolve' => $ipVersion]))
            ->when($retriesConnection, fn (PendingRequest $request): PendingRequest => $request->connectTimeout(self::CONNECT_TIMEOUT_SECONDS))
            ->acceptJson()
            ->withHeader('x-goog-api-key', $apiKey)
            ->timeout($timeoutSeconds ?? 30);
    }
}
