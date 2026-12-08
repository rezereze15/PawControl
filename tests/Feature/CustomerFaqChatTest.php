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
        Service::create(['name' => 'Secret Surgery', 'price' => 12345, 'is_active' => true, 'show_in_booking' => false]);
        $this->fakeReply('The down payment is ₱200.');

        $this->actingAs($this->customer())
            ->postJson('/customer/faq-chat', ['messages' => [['role' => 'user', 'text' => 'How much is the down payment?']]])
            ->assertOk()
            ->assertExactJson(['status' => 'ready', 'reply' => 'The down payment is ₱200.']);

        Http::assertSent(function (Request $request) {
            $instructions = $request->data()['systemInstruction']['parts'][0]['text'];

            return str_contains($instructions, 'A down payment of ₱200 is required')
                && str_contains($instructions, 'Grooming')
                && str_contains($instructions, 'Bath and trim')
                && ! str_contains($instructions, 'Old Service')
                // Hidden from booking: not sent. Prices are never sent.
                && ! str_contains($instructions, 'Secret Surgery')
                && ! str_contains($instructions, '650')
                && ! str_contains($instructions, '12345')
                && ! str_contains($instructions, 'ICU')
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
}
