<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use App\Services\GeminiClient;
use App\Services\GeminiException;
use App\Support\CustomerFaqChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The customers' FAQ chat (Google Gemini, faked with Http::fake).
 */
class CustomerFaqChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'test-key', 'services.gemini.customer_key' => null, 'services.gemini.model' => 'gemini-flash-latest', 'services.gemini.fallback_model' => null]);
        Sleep::fake();
    }

    private function fakeReply(string $text, int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => $status === 200
            ? Http::response(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]])
            : Http::response(['error' => ['message' => 'nope']], $status)]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'status' => 'Active', 'name' => 'Maria Santos']);
    }

    public function test_the_faq_and_active_services_are_sent_but_nothing_about_the_customer(): void
    {
        Service::create(['name' => 'Grooming', 'description' => 'Bath and trim', 'price' => 650, 'is_active' => true, 'show_in_booking' => true]);
        Service::create(['name' => 'Old Service', 'price' => 99, 'is_active' => false, 'show_in_booking' => true]);
        Service::create(['name' => 'Laser Therapy', 'description' => 'Light therapy for sore joints', 'price' => 12345, 'is_active' => true, 'show_in_booking' => false]);
        $this->fakeReply('The down payment is ₱200.');

        $this->actingAs($this->customer())
            ->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => 'How much is the down payment?']]])
            ->assertOk()
            ->assertExactJson(['status' => 'ready', 'reply' => 'The down payment is ₱200.']);

        Http::assertSent(function (Request $request) {
            $instructions = $request->data()['systemInstruction']['parts'][0]['text'];

            [$beforeOther, $other] = explode('Other services the clinic provides', $instructions, 2) + [1 => ''];

            return str_contains($instructions, 'A down payment of ₱200 is required')
                && str_contains($beforeOther, 'Grooming')
                && str_contains($beforeOther, 'Bath and trim')
                && ! str_contains($instructions, 'Old Service')
                // Not bookable online: listed apart, as one of the clinic's other services.
                && ! str_contains($beforeOther, '"Laser Therapy"')
                && str_contains($other, '"Laser Therapy"')
                && str_contains($other, 'Light therapy for sore joints')
                && ! str_contains($other, 'Grooming')
                // Prices are never sent.
                && ! str_contains($instructions, '650')
                && ! str_contains($instructions, '12345')
                && ! str_contains($request->body(), 'Maria Santos')
                && $request->data()['contents'][0]['parts'][0]['text'] === 'How much is the down payment?';
        });
    }

    public function test_customers_use_their_own_key_when_there_is_one(): void
    {
        $this->fakeReply('Hello!');
        config(['services.gemini.customer_key' => 'customer-key']);

        CustomerFaqChat::reply([['role' => 'user', 'text' => 'Hi']]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'customer-key'));
    }

    public function test_without_their_own_key_customers_share_the_main_one(): void
    {
        $this->fakeReply('Hello!');
        config(['services.gemini.customer_key' => null]);

        CustomerFaqChat::reply([['role' => 'user', 'text' => 'Hi']]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-key'));
    }

    public function test_the_owner_features_never_use_the_customer_key(): void
    {
        $this->fakeReply('{"suggestions": []}');
        config(['services.gemini.customer_key' => 'customer-key']);

        app(GeminiClient::class)->chat('rules', [['role' => 'user', 'text' => 'Hi']]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-key'));
    }

    public function test_only_the_latest_messages_are_sent(): void
    {
        $this->fakeReply('Okay.');
        $messages = array_map(fn (int $i) => ['role' => $i % 2 === 0 ? 'user' : 'model', 'text' => "Message {$i}"], range(0, 14));

        CustomerFaqChat::reply($messages);

        Http::assertSent(fn (Request $request) => count($request->data()['contents']) === CustomerFaqChat::MAX_TURNS
            && $request->data()['contents'][CustomerFaqChat::MAX_TURNS - 1]['parts'][0]['text'] === 'Message 14');
    }

    public function test_errors_say_why(): void
    {
        $this->fakeReply('', 429);
        $this->assertSame(['status' => 'error', 'reason' => GeminiException::BUSY], CustomerFaqChat::reply([['role' => 'user', 'text' => 'Hi']]));

        config(['services.gemini.key' => null]);
        $this->assertSame(['status' => 'error', 'reason' => GeminiException::NOT_CONFIGURED], CustomerFaqChat::reply([['role' => 'user', 'text' => 'Hi']]));
    }

    public function test_only_customers_can_use_it_and_bad_input_is_refused(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create(['role' => 'owner', 'status' => 'Active']))
            ->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => 'Hi']]])
            ->assertForbidden();

        $customer = $this->customer();
        $this->actingAs($customer)->postJson('/customer/faq-chat', ['messages' => []])->assertUnprocessable();
        $this->actingAs($customer)->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => str_repeat('a', 1001)]]])->assertUnprocessable();
        $this->actingAs($customer)->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => 'Hi'], ['role' => 'model', 'text' => 'Hello']]])->assertUnprocessable();

        Http::assertNothingSent();
    }

    public function test_visitors_on_the_landing_page_can_ask_without_an_account(): void
    {
        config(['services.gemini.customer_key' => 'customer-key']);
        $this->fakeReply('Click "Book now" to sign up.');

        $this->postJson('/faq-chat', ['messages' => [['role' => 'user', 'text' => 'Do I need an account?']]])
            ->assertOk()
            ->assertExactJson(['status' => 'ready', 'reply' => 'Click "Book now" to sign up.']);

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'customer-key')
            && str_contains($request->data()['systemInstruction']['parts'][0]['text'], 'public home page')
            && str_contains($request->data()['systemInstruction']['parts'][0]['text'], 'A down payment of ₱200 is required'));
    }

    public function test_the_customers_chat_is_not_told_they_are_a_visitor(): void
    {
        $this->fakeReply('Hello!');

        $this->actingAs($this->customer())
            ->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => 'Hi']]])
            ->assertOk();

        Http::assertSent(fn (Request $request) => ! str_contains($request->data()['systemInstruction']['parts'][0]['text'], 'public home page'));
    }

    public function test_the_landing_page_chat_refuses_bad_input_and_is_limited_per_ip(): void
    {
        $this->fakeReply('Okay.');

        $this->postJson('/faq-chat', ['messages' => []])->assertUnprocessable();
        $this->postJson('/faq-chat', ['messages' => [['role' => 'user', 'text' => str_repeat('a', 1001)]]])->assertUnprocessable();

        // 2 refused above + 4 answered = the 6 a minute allowed; the 7th is throttled.
        foreach (range(1, 4) as $i) {
            $this->postJson('/faq-chat', ['messages' => [['role' => 'user', 'text' => "Question {$i}"]]])->assertOk();
        }
        $this->postJson('/faq-chat', ['messages' => [['role' => 'user', 'text' => 'One more']]])->assertTooManyRequests();

        Http::assertSentCount(4);
    }
}
