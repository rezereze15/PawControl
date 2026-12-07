<?php

namespace App\Http\Controllers;

use App\Support\CustomerFaqChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Customer → FAQ chat (App\Support\CustomerFaqChat), as JSON.
 */
class CustomerFaqChatController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*.role' => ['required', Rule::in(['user', 'model'])],
            'messages.*.text' => ['required', 'string', 'max:1000'],
        ]);

        $messages = array_map(fn (array $message) => ['role' => $message['role'], 'text' => trim($message['text'])], $data['messages']);

        abort_unless(end($messages)['role'] === 'user', 422, 'The last message must be the customer\'s.');

        return response()->json(CustomerFaqChat::reply($messages));
    }
}
