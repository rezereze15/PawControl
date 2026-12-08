<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GeminiException;
use App\Support\AiSuggestions;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * AI suggestions on the Overview of the clinic owner's Sales Reports (Google Gemini).
 * Gemini is never really called: Http::fake stands in for it.
 */
class AiSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-27 04:00:00');
        // No fallback model here: the fallback has its own test.
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-flash-latest', 'services.gemini.fallback_model' => null]);
        Sleep::fake();
    }

    /**
     * An empty clinic's real report with some numbers, two vets and a payment for a named
     * pet, so the tests can check what is (and isn't) sent.
     *
     * @return array<string, mixed>
     */
    private function report(array $changes = [], string $period = 'month'): array
    {
        return array_replace_recursive(SalesReport::build($period), [
            'totals' => ['revenue' => 18500.0, 'bills' => 12, 'averageBill' => 1541.67],
            'latestPayments' => [['id' => 1, 'receiptNo' => 'OR-0001', 'pet' => 'Bantay', 'breed' => 'Aspin', 'service' => 'Consultation', 'amount' => 800.0]],
            'insights' => [
                'visits' => 12,
                'vets' => [
                    ['id' => 1, 'name' => 'Ana Cruz', 'visits' => 9, 'revenue' => 14000.0, 'averageBill' => 1555.56],
                    ['id' => 2, 'name' => 'Ben Reyes', 'visits' => 3, 'revenue' => 4500.0, 'averageBill' => 1500.0],
                ],
            ],
            'suggestions' => [['id' => 'busy-vet', 'kind' => 'people', 'title' => 'Dr. Ana Cruz handled 75% of the visits this month.', 'detail' => 'Share bookings.', 'basis' => 'visits']],
        ], $changes);
    }

    /** A Gemini reply whose answer is $answer (an array becomes JSON). */
    private function reply(array|string $answer): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => is_string($answer) ? $answer : json_encode($answer)]]], 'finishReason' => 'STOP']]];
    }

    private function fakeGemini(?array $answer = null): void
    {
        $answer ??= ['suggestions' => [
            ['topic' => 'staffing', 'title' => 'Vet 2 has room for more visits.', 'detail' => 'Give Dr. Vet 2 the walk-ins.', 'basis' => 'visits per vet'],
            ['topic' => 'pricing', 'title' => 'Bills average ₱1,542.', 'detail' => 'Offer a check-up bundle.', 'basis' => 'average bill'],
        ]];

        Http::fake([self::GEMINI => Http::response($this->reply($answer))]);
    }

    public function test_gemini_suggestions_come_back_with_the_vets_names(): void
    {
        $this->fakeGemini();

        $result = AiSuggestions::forReport($this->report());

        $this->assertSame('ready', $result['status']);
        $this->assertSame([
            ['id' => 'ai-0', 'topic' => 'staffing', 'title' => 'Dr. Ben Reyes has room for more visits.', 'detail' => 'Give Dr. Ben Reyes the walk-ins.', 'basis' => 'visits per vet'],
            ['id' => 'ai-1', 'topic' => 'pricing', 'title' => 'Bills average ₱1,542.', 'detail' => 'Offer a check-up bundle.', 'basis' => 'average bill'],
        ], $result['items']);
        $this->assertSame('Nov 27, 12:00 PM', $result['generatedLabel']);
    }

    public function test_only_totals_are_sent_without_names_and_the_key_stays_in_a_header(): void
    {
        $this->fakeGemini();

        AiSuggestions::forReport($this->report());

        Http::assertSent(function (Request $request) {
            $body = $request->body();

            return str_contains($request->url(), 'models/gemini-flash-latest:generateContent')
                && ! str_contains($request->url(), 'test-key')
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && str_contains($body, 'Vet 1')
                && str_contains($body, '18500')
                && ! str_contains($body, 'Ana Cruz')
                && ! str_contains($body, 'Ben Reyes')
                && ! str_contains($body, 'Bantay')
                && ! str_contains($body, 'OR-0001');
        });
    }

    public function test_answers_are_cached_per_period_until_refresh(): void
    {
        $this->fakeGemini();

        AiSuggestions::forReport($this->report());
        AiSuggestions::forReport($this->report());
        Http::assertSentCount(1);

        AiSuggestions::forReport($this->report([], 'week'));
        Http::assertSentCount(2);

        AiSuggestions::forReport($this->report(), refresh: true);
        Http::assertSentCount(3);
    }

    public function test_an_empty_clinic_does_not_ask_gemini(): void
    {
        Http::fake();

        $this->assertSame(['status' => 'empty', 'items' => []], AiSuggestions::forReport(SalesReport::build('month')));
        Http::assertNothingSent();
    }

    public function test_without_a_key_the_box_says_it_is_off(): void
    {
        Http::fake();
        config(['services.gemini.key' => null]);

        $result = AiSuggestions::forReport($this->report());

        $this->assertSame(['status' => 'error', 'reason' => GeminiException::NOT_CONFIGURED, 'items' => []], $result);
        Http::assertNothingSent();
    }

    public function test_the_free_limit_and_bad_answers_are_errors_and_not_cached(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push(['error' => ['message' => 'quota']], 429)
            ->push(['error' => ['message' => 'oops']], 500)
            ->push($this->reply('this is not json'))
            ->push($this->reply(['suggestions' => [['topic' => 'growth', 'title' => '   ']]]))]);

        $this->assertSame(GeminiException::BUSY, AiSuggestions::forReport($this->report())['reason']);
        $this->assertSame(GeminiException::FAILED, AiSuggestions::forReport($this->report())['reason']);
        $this->assertSame(GeminiException::FAILED, AiSuggestions::forReport($this->report())['reason']);
        $this->assertSame(GeminiException::FAILED, AiSuggestions::forReport($this->report())['reason']);
        Http::assertSentCount(4);

        $this->assertNull(Cache::get('ai-suggestions:v2:month:2026-11-01:2026-11-27:gemini-flash-latest'));
    }

    public function test_a_busy_model_is_retried_then_the_lighter_model_answers(): void
    {
        config(['services.gemini.fallback_model' => 'gemini-flash-lite-latest']);
        $busy = Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503);

        Http::fake([
            '*/models/gemini-flash-latest:*' => Http::sequence()->pushResponse($busy)->pushResponse($busy),
            '*/models/gemini-flash-lite-latest:*' => Http::response($this->reply(['suggestions' => [
                ['topic' => 'services', 'title' => 'Grooming is growing.', 'detail' => 'Add a slot.', 'basis' => 'services'],
            ]])),
        ]);

        $result = AiSuggestions::forReport($this->report());

        $this->assertSame('ready', $result['status']);
        $this->assertSame('Grooming is growing.', $result['items'][0]['title']);
        Http::assertSentCount(3);
    }

    public function test_a_model_that_times_out_hands_over_to_the_lighter_model(): void
    {
        config(['services.gemini.fallback_model' => 'gemini-flash-lite-latest']);

        Http::fake([
            '*/models/gemini-flash-latest:*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out after 14000 milliseconds'),
            '*/models/gemini-flash-lite-latest:*' => Http::response($this->reply(['suggestions' => [
                ['topic' => 'services', 'title' => 'Grooming is growing.', 'detail' => 'Add a slot.', 'basis' => 'services'],
            ]])),
        ]);

        $result = AiSuggestions::forReport($this->report());

        $this->assertSame('ready', $result['status']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'gemini-flash-lite-latest'));
    }

    public function test_when_every_model_is_busy_the_box_says_so(): void
    {
        config(['services.gemini.fallback_model' => 'gemini-flash-lite-latest']);
        Http::fake([self::GEMINI => Http::response(['error' => ['message' => 'high demand']], 503)]);

        $this->assertSame(GeminiException::BUSY, AiSuggestions::forReport($this->report())['reason']);
        // Two tries on each model.
        Http::assertSentCount(4);
    }

    public function test_answers_are_checked_unknown_topics_fixed_and_at_most_five_kept(): void
    {
        $many = array_map(fn (int $i) => ['topic' => $i === 0 ? 'rocket' : 'promo', 'title' => "Idea {$i}", 'detail' => 'Do it.', 'basis' => 'x'], range(0, 7));
        $this->fakeGemini(['suggestions' => [...$many, 'not a suggestion']]);

        $items = AiSuggestions::forReport($this->report())['items'];

        $this->assertCount(AiSuggestions::MAX_ITEMS, $items);
        $this->assertSame('growth', $items[0]['topic']);
    }

    public function test_the_rule_suggestions_are_sent_with_vets_hidden(): void
    {
        [$facts] = AiSuggestions::facts($this->report());

        $this->assertSame(['Vet 1 handled 75% of the visits this month. Share bookings.'], $facts['ruleSuggestionsAlreadyShown']);
        $this->assertSame('Vet 2', $facts['visits']['vets'][1]['vet']);
    }

    public function test_only_the_clinic_owner_can_ask(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']))
            ->getJson('/owner/ai-suggestions')
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'owner', 'status' => 'Active']))
            ->getJson('/owner/ai-suggestions?period=week')
            ->assertOk()
            ->assertExactJson(['status' => 'empty', 'items' => []]);

        Http::assertNothingSent();
    }
}
