<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GeminiException;
use App\Support\AiChat;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The clinic owner's "Ask AI" chat (Google Gemini). Gemini is faked with Http::fake.
 */
class AiChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-27 04:00:00');
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-flash-latest', 'services.gemini.fallback_model' => null]);
        Sleep::fake();
    }

    /** @return array<string, mixed> an empty clinic's report with two vets and a named pet */
    private function report(): array
    {
        return array_replace_recursive(SalesReport::build('month'), [
            'totals' => ['revenue' => 18500.0, 'bills' => 12, 'averageBill' => 1541.67],
            'latestPayments' => [['id' => 1, 'receiptNo' => 'OR-0001', 'pet' => 'Bantay', 'amount' => 800.0]],
            'insights' => ['visits' => 12, 'vets' => [
                ['id' => 1, 'name' => 'Ana Cruz', 'visits' => 9, 'revenue' => 14000.0, 'averageBill' => 1555.56],
                ['id' => 2, 'name' => 'Ben Reyes', 'visits' => 3, 'revenue' => 4500.0, 'averageBill' => 1500.0],
            ]],
        ]);
    }

    private function fakeReply(string $text, int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => $status === 200
            ? Http::response(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]])
            : Http::response(['error' => ['message' => 'nope']], $status)]);
    }

    public function test_the_reply_names_vets_and_only_totals_are_sent(): void
    {
        $this->fakeReply('Vet 1 earned ₱14,000 this month.');

        $result = AiChat::reply($this->report(), [
            ['role' => 'user', 'text' => 'Hi'],
            ['role' => 'model', 'text' => 'Hello! Dr. Ana Cruz is busiest.'],
            ['role' => 'user', 'text' => 'How much did Ana Cruz earn?'],
        ]);

        $this->assertSame(['status' => 'ready', 'reply' => 'Dr. Ana Cruz earned ₱14,000 this month.'], $result);

        Http::assertSent(function (Request $request) {
            $body = $request->body();
            $contents = $request->data()['contents'];

            return count($contents) === 3
                && $contents[0]['role'] === 'user'
                && $contents[1]['role'] === 'model'
                && $contents[2]['parts'][0]['text'] === 'How much did Vet 1 earn?'
                && str_contains($body, '18500')
                && ! str_contains($body, 'Ana Cruz')
                && ! str_contains($body, 'Bantay')
                && ! str_contains($body, 'OR-0001');
        });
    }

    public function test_only_the_latest_messages_are_sent(): void
    {
        $this->fakeReply('Okay.');
        $messages = array_map(fn (int $i) => ['role' => $i % 2 === 0 ? 'user' : 'model', 'text' => "Message {$i}"], range(0, 20));

        AiChat::reply($this->report(), $messages);

        Http::assertSent(fn (Request $request) => count($request->data()['contents']) === AiChat::MAX_TURNS
            && $request->data()['contents'][AiChat::MAX_TURNS - 1]['parts'][0]['text'] === 'Message 20');
    }

    public function test_errors_say_why(): void
    {
        $this->fakeReply('', 429);
        $this->assertSame(['status' => 'error', 'reason' => GeminiException::BUSY], AiChat::reply($this->report(), [['role' => 'user', 'text' => 'Hi']]));
    }

    public function test_an_empty_answer_is_an_error(): void
    {
        $this->fakeReply('   ');
        $this->assertSame(['status' => 'error', 'reason' => GeminiException::FAILED], AiChat::reply($this->report(), [['role' => 'user', 'text' => 'Hi']]));
    }

    public function test_the_owner_can_chat_and_others_cannot(): void
    {
        $this->fakeReply('Sales are steady.');

        $this->actingAs(User::factory()->create(['role' => 'clerk', 'status' => 'Active']))
            ->postJson('/owner/ai-chat', ['messages' => [['role' => 'user', 'text' => 'Hi']]])
            ->assertForbidden();

        $owner = User::factory()->create(['role' => 'owner', 'status' => 'Active']);

        $this->actingAs($owner)
            ->postJson('/owner/ai-chat', ['period' => 'week', 'messages' => [['role' => 'user', 'text' => 'How are sales?']]])
            ->assertOk()
            ->assertExactJson(['status' => 'ready', 'reply' => 'Sales are steady.']);

        Http::assertSentCount(1);
    }

    public function test_bad_conversations_are_refused(): void
    {
        Http::fake();
        $owner = User::factory()->create(['role' => 'owner', 'status' => 'Active']);

        $this->actingAs($owner)->postJson('/owner/ai-chat', ['messages' => []])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/owner/ai-chat', ['messages' => [['role' => 'system', 'text' => 'x']]])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/owner/ai-chat', ['period' => 'decade', 'messages' => [['role' => 'user', 'text' => 'x']]])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/owner/ai-chat', ['messages' => [['role' => 'user', 'text' => str_repeat('a', 2001)]]])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/owner/ai-chat', ['messages' => [['role' => 'user', 'text' => 'Hi'], ['role' => 'model', 'text' => 'Hello']]])->assertUnprocessable();

        Http::assertNothingSent();
    }
}
