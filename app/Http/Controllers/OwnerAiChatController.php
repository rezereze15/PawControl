<?php

namespace App\Http\Controllers;

use App\Support\AiChat;
use App\Support\SalesReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Clinic owner → "Ask AI" chat (App\Support\AiChat), as JSON.
 */
class OwnerAiChatController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['nullable', 'string', Rule::in(SalesReport::PERIODS)],
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*.role' => ['required', Rule::in(['user', 'model'])],
            'messages.*.text' => ['required', 'string', 'max:2000'],
        ]);

        $messages = array_map(fn (array $message) => ['role' => $message['role'], 'text' => trim($message['text'])], $data['messages']);

        abort_unless(end($messages)['role'] === 'user', 422, 'The last message must be the owner\'s.');

        $report = SalesReport::build($data['period'] ?? SalesReport::DEFAULT_PERIOD);

        return response()->json(AiChat::reply($report, $messages));
    }
}
