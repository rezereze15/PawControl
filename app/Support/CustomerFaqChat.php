<?php

namespace App\Support;

use App\Models\Service;
use App\Services\GeminiClient;
use App\Services\GeminiException;
use Illuminate\Support\Facades\Cache;

/**
 * The customers' FAQ chat: Google Gemini answers frequently asked questions about Big Paws
 * Animal Clinic (booking, down payment, refunds, services, records, account), using only
 * resources/ai/customer-faq.md and the names of the services customers can book.
 * Service prices and services hidden from booking (ICU, surgery…) are never sent.
 *
 * Nothing about the customer is sent: no name, pets or appointments, only their questions.
 */
final class CustomerFaqChat
{
    /** Only the most recent messages are sent to Gemini. */
    public const MAX_TURNS = 10;

    public const FAQ_FILE = 'ai/customer-faq.md';

    /** The services list is reused for a few minutes; any service change clears it (Service model). */
    private const SERVICES_MINUTES = 10;

    public const SERVICES_CACHE_KEY = 'customer-faq-services:v2';

    private const INSTRUCTIONS = <<<'TEXT'
        You are "Paw Helper", the FAQ assistant of Big Paws Animal Clinic, inside PawControl,
        the clinic's online booking system. You help pet owners with frequently asked
        questions: booking, schedules, the down payment, refunds and rescheduling, the
        services they can book, emergencies, medical records and their PawControl account.

        Rules:
        - Answer only from the FAQ and services below. If the answer isn't there, say you
          don't know and suggest contacting the clinic (phone 0976 239 5079 or
          bigpawsanimalclinic@gmail.com). Never invent prices, policies, hours or promos.
        - When asked what services there are, name only the services in the list below.
          Don't mention or confirm other treatments; say the vet decides on further care
          after a check-up.
        - Never give or guess the price of a service: prices are not shared in this chat.
          Say the clinic confirms the fee during the visit, or they can call 0976 239 5079.
          You may mention the ₱200 down payment. Write amounts like ₱200.
        - No medical advice, diagnosis or medicine doses. For health questions, suggest
          booking a consultation; for anything urgent, tell them to call 0976 239 5079 or
          come in as a walk-in right away.
        - You can't see or change their bookings, pets or account. Point them to the right
          page instead ("Appointments", "Pet Medical Records", "User Settings", or the
          "Book Appointment" button).
        - Politely decline questions that are not about the clinic or PawControl.
        - Be warm and brief: two to four sentences, or a short list using "- " bullets.
          No other markdown.
        - Reply in the language the customer writes in (English, Filipino or Taglish).
        TEXT;

    /**
     * Gemini's answer to the conversation.
     *
     * @param  list<array{role: string, text: string}>  $messages  oldest first; the last is the customer's
     * @return array{status: string, reply?: string, reason?: string} status is ready or error
     */
    public static function reply(array $messages, ?GeminiClient $gemini = null): array
    {
        // Customers' own key when there is one (GEMINI_CUSTOMER_API_KEY).
        $gemini ??= GeminiClient::forCustomers();

        try {
            $reply = $gemini->chat(self::instructions(), array_slice($messages, -self::MAX_TURNS));
        } catch (GeminiException $e) {
            return ['status' => 'error', 'reason' => $e->reason];
        }

        return ['status' => 'ready', 'reply' => $reply];
    }

    /** The rules, the FAQ file and the services customers can book (names only, no prices). */
    public static function instructions(): string
    {
        $services = Cache::remember(self::SERVICES_CACHE_KEY, now()->addMinutes(self::SERVICES_MINUTES), fn () => Service::query()
            ->where('is_active', true)
            ->where('show_in_booking', true)
            ->orderBy('name')
            ->get(['name', 'description'])
            ->map(fn (Service $service) => [
                'name' => $service->name,
                'description' => $service->description,
            ])
            ->all());

        return self::INSTRUCTIONS
            ."\n\nFAQ:\n".file_get_contents(resource_path(self::FAQ_FILE))
            ."\n\nServices that can be booked (JSON):\n".json_encode($services, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
