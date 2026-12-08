<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * A small client for the Google Gemini API (generateContent), used with the free tier
 * from Google AI Studio: json() asks for JSON that follows a schema, chat() for a plain
 * text reply to a conversation.
 *
 * The key stays on the server (config/services.php → gemini); the browser never sees it.
 */
class GeminiClient
{
    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Wait before retrying a busy (503) model, in milliseconds. */
    public const RETRY_MS = 1500;

    /**
     * The most one answer may take, every try and model included, in seconds. PHP stops a
     * request at max_execution_time (30 s; on Windows that counts time spent waiting too),
     * so this leaves room for building the report and sending the page.
     */
    public const BUDGET_SECONDS = 24;

    /** The most one try may wait, so a slow model leaves time for the fallback. */
    public const TRY_SECONDS = 14;

    /** A try isn't started with less time than this left. */
    public const MIN_TRY_SECONDS = 4;

    /** @param  string|null  $key  an API key other than the main one (null: GEMINI_API_KEY) */
    public function __construct(private readonly ?string $key = null) {}

    /**
     * The client for customer-facing features (the FAQ chat): their own key
     * (GEMINI_CUSTOMER_API_KEY), so customers can't use up the owner's free daily limit.
     * Without one, they share the main key.
     */
    public static function forCustomers(): self
    {
        return new self(config('services.gemini.customer_key') ?: null);
    }

    public function configured(): bool
    {
        return filled($this->apiKey());
    }

    private function apiKey(): ?string
    {
        return $this->key ?? config('services.gemini.key');
    }

    /**
     * @param  string  $instructions  the system instruction: the model's role and rules
     * @param  string  $prompt  the question, with the data it is about
     * @param  array<string, mixed>  $schema  the answer's shape (Gemini's OpenAPI-style responseSchema)
     * @return array<mixed> the decoded JSON answer
     *
     * @throws GeminiException
     */
    public function json(string $instructions, string $prompt, array $schema): array
    {
        $text = $this->generate([
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.4,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ]);

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            Log::warning('Gemini gave an answer that is not JSON.');

            throw new GeminiException(GeminiException::FAILED, 'Gemini gave an answer that is not JSON.');
        }

        return $decoded;
    }

    /**
     * The model's next message in a conversation.
     *
     * @param  string  $instructions  the system instruction: the model's role, rules and data
     * @param  list<array{role: string, text: string}>  $turns  oldest first; role is user or model
     *
     * @throws GeminiException
     */
    public function chat(string $instructions, array $turns): string
    {
        $text = trim($this->generate([
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => array_map(fn (array $turn) => ['role' => $turn['role'], 'parts' => [['text' => $turn['text']]]], $turns),
            'generationConfig' => ['temperature' => 0.5],
        ]));

        if ($text === '') {
            throw new GeminiException(GeminiException::FAILED, 'Gemini gave an empty answer.');
        }

        return $text;
    }

    /**
     * Sends one request and returns the answer's text. The free tier is sometimes overloaded
     * (503) or over its limit (429): each model gets one quick retry, then the next model
     * (the lighter fallback) is tried.
     *
     * @param  array<string, mixed>  $body
     *
     * @throws GeminiException
     */
    private function generate(array $body): string
    {
        if (! $this->configured()) {
            throw new GeminiException(GeminiException::NOT_CONFIGURED);
        }

        $request = Http::connectTimeout(5)
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => (string) $this->apiKey()]);

        if ($caBundle = config('services.gemini.ca_bundle')) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $models = array_values(array_unique(array_filter([
            (string) config('services.gemini.model'),
            (string) config('services.gemini.fallback_model'),
        ])));

        // Every try on every model shares one budget, so the page gets a "busy" answer
        // instead of PHP killing the request at max_execution_time.
        $deadline = microtime(true) + self::BUDGET_SECONDS;

        /** @var Response|null $response */
        $response = null;

        foreach ($models as $model) {
            for ($try = 1; $try <= 2; $try++) {
                $left = $deadline - microtime(true);

                if ($left < self::MIN_TRY_SECONDS) {
                    break 2;
                }

                try {
                    $response = $request
                        ->timeout((int) min(self::TRY_SECONDS, floor($left)))
                        ->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body);
                } catch (ConnectionException $e) {
                    if (! self::timedOut($e)) {
                        Log::warning('Gemini could not be reached.', ['error' => $e->getMessage()]);

                        throw new GeminiException(GeminiException::FAILED, 'Gemini could not be reached.');
                    }

                    // Too slow: give the (lighter) next model the time that is left.
                    Log::info('Gemini model too slow.', ['model' => $model]);
                    $response = null;

                    continue 2;
                }

                // Only a busy (503) model is worth a second try; 429 means its limit is used up.
                if ($response->status() !== 503 || $try === 2
                    || $deadline - microtime(true) < self::MIN_TRY_SECONDS + self::RETRY_MS / 1000) {
                    break;
                }

                Sleep::for(self::RETRY_MS)->milliseconds();
            }

            if ($response !== null && ! in_array($response->status(), [429, 503], true)) {
                break;
            }

            if ($response !== null) {
                Log::info('Gemini model busy.', ['model' => $model, 'status' => $response->status()]);
            }
        }

        if ($response === null || in_array($response->status(), [429, 503], true)) {
            throw new GeminiException(GeminiException::BUSY);
        }

        if ($response->failed()) {
            // Google's error message, never the key (it is sent in a header, not the URL).
            Log::warning('Gemini returned an error.', ['status' => $response->status(), 'error' => $response->json('error.message')]);

            throw new GeminiException(GeminiException::FAILED, 'Gemini returned HTTP '.$response->status().'.');
        }

        // The answer's text parts, leaving out any "thought" parts of thinking models.
        return collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => ! is_array($part) || ($part['thought'] ?? false))
            ->pluck('text')
            ->filter(fn ($value) => is_string($value))
            ->implode('');
    }

    /** Whether the request gave up waiting (cURL error 28), not that Google was unreachable. */
    private static function timedOut(ConnectionException $e): bool
    {
        return str_contains($e->getMessage(), 'cURL error 28') || str_contains(strtolower($e->getMessage()), 'timed out');
    }
}
