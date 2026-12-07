<?php

namespace App\Support;

use App\Services\GeminiClient;
use App\Services\GeminiException;
use Illuminate\Support\Facades\Cache;

/**
 * The clinic owner's "Ask AI" chat: Google Gemini answers questions about the clinic's
 * business, using the same anonymised totals as the AI suggestions (AiSuggestions::facts):
 * no pet or customer names, and vets as "Vet 1", "Vet 2"…, mapped back on the server.
 *
 * The conversation lives in the browser; each request sends the recent messages.
 */
final class AiChat
{
    /** Only the most recent messages are sent to Gemini. */
    public const MAX_TURNS = 12;

    /** The report's totals are reused for a few minutes, so each message costs no rebuild. */
    private const FACTS_MINUTES = 5;

    private const INSTRUCTIONS = <<<'TEXT'
        You are "PawControl AI", a friendly business assistant for the owner of a small
        veterinary clinic in the Philippines. Answer the owner's questions about the clinic's
        sales, services, supplies, visits, vets and plans, using the clinic data below.

        Rules:
        - Use only the data below for facts and figures. If it doesn't have the answer, say
          so plainly and say which page of PawControl might (Sales Reports, Staff Activity,
          Pet Medical Records). Never invent numbers.
        - The data covers one period (see "period"); mention it when it matters. The owner
          can switch the period at the top of the chat.
        - Refer to vets only by the labels given ("Vet 1", "Vet 2").
        - Business questions only. For medical or treatment questions, say a veterinarian
          should decide. Politely decline topics unrelated to running the clinic.
        - Money is in Philippine pesos; write amounts like ₱12,500.
        - Be brief: a few sentences, or a short list using "- " bullets. No other markdown.
        - Reply in the language the owner writes in (English, Filipino or Taglish).

        Clinic data (JSON):
        TEXT;

    /**
     * Gemini's reply to the conversation, about one report period.
     *
     * @param  array<string, mixed>  $report  SalesReport::build() for the chosen period
     * @param  list<array{role: string, text: string}>  $messages  oldest first; the last is the owner's
     * @return array{status: string, reply?: string, reason?: string} status is ready or error
     */
    public static function reply(array $report, array $messages, ?GeminiClient $gemini = null): array
    {
        $gemini ??= app(GeminiClient::class);

        [$facts, $vets] = Cache::remember(
            'ai-chat-facts:v1:'.$report['period'].':'.$report['from'].':'.$report['to'],
            now()->addMinutes(self::FACTS_MINUTES),
            fn () => AiSuggestions::facts($report),
        );

        // Names the owner typed (or that earlier replies showed) go out as "Vet 1" too.
        $turns = array_map(
            fn (array $message) => ['role' => $message['role'], 'text' => AiSuggestions::hideVets($message['text'], $vets)],
            array_slice($messages, -self::MAX_TURNS),
        );

        try {
            $reply = $gemini->chat(self::INSTRUCTIONS."\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $turns);
        } catch (GeminiException $e) {
            return ['status' => 'error', 'reason' => $e->reason];
        }

        return ['status' => 'ready', 'reply' => AiSuggestions::showVets($reply, $vets)];
    }
}
