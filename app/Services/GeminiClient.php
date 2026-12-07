<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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

        $request = Http::timeout(30)
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => (string) $this->apiKey()]);

        if ($caBundle = config('services.gemini.ca_bundle')) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $models = array_values(array_unique(array_filter([
            (string) config('services.gemini.model'),
            (string) config('services.gemini.fallback_model'),
        ])));

        /** @var Response $response */
        foreach ($models as $model) {
            try {
                $response = $request
                    ->retry(2, self::RETRY_MS, fn ($e) => $e instanceof RequestException && $e->response->status() === 503, throw: false)
                    ->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body);
            } catch (ConnectionException $e) {
                Log::warning('Gemini could not be reached.', ['error' => $e->getMessage()]);

                throw new GeminiException(GeminiException::FAILED, 'Gemini could not be reached.');
            }

            if (! in_array($response->status(), [429, 503], true)) {
                break;
            }

            Log::info('Gemini model busy.', ['model' => $model, 'status' => $response->status()]);
        }

        if (in_array($response->status(), [429, 503], true)) {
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
}
