<?php

namespace App\Http\Controllers;

use App\Support\CustomerFaqChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The FAQ chat (App\Support\CustomerFaqChat), as JSON: for logged-in customers and for
 * visitors on the public landing page. Both use the customers' Gemini key.
 */
class CustomerFaqChatController extends Controller
{
    /** Customer's dashboard. */
    public function store(Request $request): JsonResponse
    {
        return response()->json(CustomerFaqChat::reply($this->messages($request)));
    }

    /** Landing page: anyone, logged in or not (rate-limited by IP: the "landing-faq-chat" limiter). */
    public function visitor(Request $request): JsonResponse
    {
        return response()->json(CustomerFaqChat::reply($this->messages($request), visitor: true));
    }

    /**
     * @return list<array{role: string, text: string}>
     */
    private function messages(Request $request): array
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*.role' => ['required', Rule::in(['user', 'model'])],
            'messages.*.text' => ['required', 'string', 'max:1000'],
        ]);

        // Roles were checked to be "user" or "model" above.
        $messages = array_values(array_map(fn (array $message) => [
            'role' => $message['role'] === 'model' ? 'model' : 'user',
            'text' => trim($message['text']),
        ], $data['messages']));

        $last = end($messages);
        abort_unless($last !== false && $last['role'] === 'user', 422, 'The last message must be the customer\'s.');

        return $messages;
    }
}
