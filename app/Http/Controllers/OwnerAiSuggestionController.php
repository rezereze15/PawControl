<?php

namespace App\Http\Controllers;

use App\Support\AiSuggestions;
use App\Support\SalesReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clinic owner → Sales Reports → AI suggestions (App\Support\AiSuggestions), as JSON.
 * Loaded by the page on its own so the report never waits for Gemini.
 */
class OwnerAiSuggestionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // The same period (and custom dates) as the report on screen; SalesReport::build
        // checks them and falls back to This month.
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;
        $report = SalesReport::build($text('period') ?? SalesReport::DEFAULT_PERIOD, from: $text('from'), to: $text('to'));

        return response()->json(AiSuggestions::forReport($report, refresh: $request->boolean('refresh')));
    }
}
