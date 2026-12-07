<?php

namespace App\Support;

use App\Services\GeminiClient;
use App\Services\GeminiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * AI suggestions for the clinic owner's Sales Reports, written by Google Gemini.
 *
 * Gemini reads only the totals that SalesReport::build already worked out (facts()):
 * no pet names, no customer names, no receipts and no medical notes. Vets are sent as
 * "Vet 1", "Vet 2"… and their names are put back into the answer here, on the server.
 *
 * They cover different ground from the rule-based Smart suggestions (SalesSuggestions):
 * the rules report what the numbers show (low stock, unpaid bills, revenue up or down,
 * busy days...); Gemini only suggests business ideas in its own TOPICS, like prices,
 * promotions and new services. It is also shown the rules' list, so it never repeats it.
 *
 * Answers are cached per period, so opening the page again costs no Gemini call: the
 * free tier has a daily limit. The Refresh button asks again.
 */
final class AiSuggestions
{
    /** Gemini's topics (each has its own icon and label on screen). None of them is a rule's. */
    public const TOPICS = ['pricing', 'promo', 'services', 'retention', 'staffing', 'growth'];

    /** At most this many suggestions are shown. */
    public const MAX_ITEMS = 5;

    /** How long an answer is kept: Today's numbers change quickly, the others slowly. */
    public const CACHE_HOURS_TODAY = 1;

    public const CACHE_HOURS = 6;

    /** Lists sent to Gemini are cut to this many rows, to keep the request small. */
    private const LIST_LIMIT = 10;

    private const INSTRUCTIONS = <<<'TEXT'
        You are a practical business advisor for a small veterinary clinic in the Philippines.
        You get the clinic's sales report for one period as JSON: totals only, already worked out.
        Money is in Philippine pesos; write amounts like ₱12,500.

        Write 3 to 5 business ideas for the clinic owner, best first. Each one is a concrete
        action the owner could take to earn more or serve clients better, backed by the numbers.

        The page already has rule-based alerts ("ruleSuggestionsAlreadyShown") for: supplies
        running low or out, unpaid bills to follow up, revenue going up or down, discounts being
        high, one vet doing most visits, the quietest weekday, the busiest time slot, how many
        pets return, and the top-earning service. Do NOT write about any of those. Pick only
        from these topics instead:
        - pricing: prices, packages, bundles, the average bill
        - promo: promotions, campaigns, social media, seasonal offers, partnerships
        - services: new services to offer, or how to sell the existing ones better
        - retention: reminders, loyalty programs, follow-ups that bring clients back
        - staffing: training, roles, schedules or shifts (not "one vet is too busy")
        - growth: other ways to grow the clinic the numbers point to

        Rules:
        - Base each idea on the numbers given and never invent figures. If the data is thin,
          give fewer ideas.
        - Use different topics where you can.
        - Refer to vets only by the labels given ("Vet 1", "Vet 2").
        - Business advice only: no medical or treatment advice.
        - Plain, friendly English a busy owner reads in seconds. No jargon, no markdown.
        - title: the idea, one sentence, at most 15 words.
        - detail: one or two sentences: why the numbers support it and how to start.
        - basis: a few words naming the numbers it is based on.
        - topic: one of pricing, promo, services, retention, staffing, growth.
        TEXT;

    /**
     * The suggestions for one report: from the cache, or from Gemini.
     *
     * @param  array<string, mixed>  $report  everything SalesReport::build() worked out
     * @param  bool  $refresh  ask Gemini again even when an answer is cached
     *                         status is ready, empty (no data yet) or error (reason is one of GeminiException's).
     * @return array{status: string, reason?: string, items: list<array<string, string>>, generatedAt?: string, generatedLabel?: string}
     */
    public static function forReport(array $report, bool $refresh = false, ?GeminiClient $gemini = null): array
    {
        if ($report['totals']['bills'] === 0 && $report['insights']['visits'] === 0) {
            return ['status' => 'empty', 'items' => []];
        }

        $gemini ??= app(GeminiClient::class);
        $key = self::cacheKey($report);

        if (! $refresh && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        [$facts, $vets] = self::facts($report);

        try {
            $answer = $gemini->json(
                self::INSTRUCTIONS,
                "The clinic's sales report:\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                self::schema(),
            );
        } catch (GeminiException $e) {
            return ['status' => 'error', 'reason' => $e->reason, 'items' => []];
        }

        $items = self::clean($answer, $vets);

        if ($items === []) {
            return ['status' => 'error', 'reason' => GeminiException::FAILED, 'items' => []];
        }

        $now = CarbonImmutable::now(SalesReport::timezone());
        $result = [
            'status' => 'ready',
            'items' => $items,
            'generatedAt' => $now->toIso8601String(),
            'generatedLabel' => $now->format('M j, g:i A'),
        ];

        Cache::put($key, $result, $now->addHours($report['period'] === 'today' ? self::CACHE_HOURS_TODAY : self::CACHE_HOURS));

        return $result;
    }

    /**
     * What Gemini is shown: the report's totals without anything that names a person or pet.
     * Vets become "Vet 1", "Vet 2"… (by their order in the report).
     *
     * @param  array<string, mixed>  $report
     * @return array{0: array<string, mixed>, 1: array<string, string>} the facts, and label => vet name
     */
    public static function facts(array $report): array
    {
        $vets = [];
        $vetRows = [];
        foreach (array_values($report['insights']['vets']) as $i => $vet) {
            $label = 'Vet '.($i + 1);
            $vets[$label] = (string) $vet['name'];
            $vetRows[] = ['vet' => $label, 'visits' => $vet['visits'], 'revenue' => $vet['revenue'], 'averageBill' => $vet['averageBill']];
        }

        $forecast = $report['forecast'];
        $busyHours = $report['insights']['busyHours'];

        $facts = [
            'period' => [
                'dates' => $report['rangeLabel'],
                'comparedWith' => $report['compareLabel'],
                'stillGoing' => $report['ongoing'],
                'today' => $report['today'],
            ],
            'revenue' => [
                'paidRevenue' => $report['totals']['revenue'],
                'paidBills' => $report['totals']['bills'],
                'averageBill' => $report['totals']['averageBill'],
                // Percent change vs the compared dates; null = nothing to compare with.
                'changePercent' => $report['change'],
                'billedFrom' => $report['mix'],
            ],
            'unpaidRightNow' => $report['unpaid'],
            'paidRevenueOverTime' => collect($report['series'])
                ->filter(fn (array $point) => $point['paid'] !== null)
                ->map(fn (array $point) => [$point['label'], $point['paid']])
                ->values()
                ->all(),
            'services' => [
                'byRevenue' => array_slice($report['services']['revenue'], 0, self::LIST_LIMIT),
                'byVisits' => array_slice($report['services']['mostUsed'], 0, self::LIST_LIMIT),
            ],
            'suppliesUsed' => collect($report['supplies'])
                ->sortByDesc('used')
                ->take(self::LIST_LIMIT)
                ->map(fn (array $supply) => [
                    'name' => $supply['name'],
                    'used' => $supply['used'].' '.$supply['unit'],
                    'inStock' => $supply['inStock'],
                    'atOrBelowReorderLevel' => $supply['low'],
                ])
                ->values()
                ->all(),
            'visits' => [
                'completed' => $report['insights']['visits'],
                'busiestSlot' => $busyHours['busiest'],
                'perWeekday' => collect($busyHours['days'])
                    ->mapWithKeys(fn (array $day) => [$day['label'] => array_sum($day['counts'])])
                    ->all(),
                'species' => $report['insights']['species'],
                'pets' => $report['insights']['patients'],
                'vets' => $vetRows,
            ],
            'forecasts' => [
                'revenue' => $forecast['revenue']['ready']
                    ? ['thisMonth' => $forecast['revenue']['thisMonth'], 'nextMonth' => $forecast['revenue']['nextMonth']]
                    : 'not enough history yet',
                'visitsNextWeek' => $forecast['visits']['ready']
                    ? collect($forecast['visits']['days'])->map(fn (array $day) => [
                        'day' => $day['label'], 'usuallyVisits' => $day['expected'], 'alreadyBooked' => $day['booked'],
                    ])->all()
                    : 'not enough history yet',
                'suppliesRunningOut' => $forecast['supplies']['ready']
                    ? collect($forecast['supplies']['items'])
                        ->reject(fn (array $item) => $item['level'] === 'ok')
                        ->take(self::LIST_LIMIT)
                        ->map(fn (array $item) => [
                            'name' => $item['name'], 'inStock' => $item['inStock'], 'usedPerDay' => $item['perDay'], 'daysLeft' => $item['daysLeft'],
                        ])
                        ->values()
                        ->all()
                    : 'not enough history yet',
            ],
            'ruleSuggestionsAlreadyShown' => collect($report['suggestions'])
                ->map(fn (array $suggestion) => self::hideVets($suggestion['title'].' '.$suggestion['detail'], $vets))
                ->all(),
        ];

        return [$facts, $vets];
    }

    /** The answer's shape, so Gemini returns JSON this class can read. */
    private static function schema(): array
    {
        $text = ['type' => 'STRING'];

        return [
            'type' => 'OBJECT',
            'properties' => [
                'suggestions' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'topic' => ['type' => 'STRING', 'enum' => self::TOPICS],
                            'title' => $text,
                            'detail' => $text,
                            'basis' => $text,
                        ],
                        'required' => ['topic', 'title', 'detail', 'basis'],
                    ],
                ],
            ],
            'required' => ['suggestions'],
        ];
    }

    /**
     * Gemini's answer, checked: only complete suggestions, short enough, at most
     * MAX_ITEMS, with the vets' names put back.
     *
     * @param  array<mixed>  $answer
     * @param  array<string, string>  $vets  label => name
     * @return list<array{id: string, topic: string, title: string, detail: string, basis: string}>
     */
    private static function clean(array $answer, array $vets): array
    {
        $items = [];

        foreach ((array) ($answer['suggestions'] ?? []) as $suggestion) {
            if (! is_array($suggestion)) {
                continue;
            }

            $field = fn (string $key, int $limit) => is_string($suggestion[$key] ?? null)
                ? Str::limit(self::showVets(trim($suggestion[$key]), $vets), $limit)
                : '';

            $title = $field('title', 160);
            if ($title === '') {
                continue;
            }

            $items[] = [
                'id' => 'ai-'.count($items),
                'topic' => in_array($suggestion['topic'] ?? null, self::TOPICS, true) ? $suggestion['topic'] : 'growth',
                'title' => $title,
                'detail' => $field('detail', 400),
                'basis' => $field('basis', 160),
            ];

            if (count($items) === self::MAX_ITEMS) {
                break;
            }
        }

        return $items;
    }

    /** @param  array<string, string>  $vets  label => name */
    public static function hideVets(string $text, array $vets): string
    {
        // Longest names first, so "Ana Cruz" is replaced before "Ana".
        uasort($vets, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($vets as $label => $name) {
            if (trim($name) !== '') {
                $text = str_ireplace([self::doctor($name), $name], $label, $text);
            }
        }

        return $text;
    }

    /** "Vet 2" (or "Dr. Vet 2") → "Dr. Ana Cruz". @param  array<string, string>  $vets */
    public static function showVets(string $text, array $vets): string
    {
        return preg_replace_callback(
            '/(?:\b(?:Dr|Doc)\.?\s+)?\bVet (\d+)\b/i',
            fn (array $match) => isset($vets['Vet '.$match[1]]) ? self::doctor($vets['Vet '.$match[1]]) : $match[0],
            $text,
        );
    }

    private static function doctor(string $name): string
    {
        $name = trim($name);

        return preg_match('/^(dr|doc)\.?\s/i', $name) ? $name : 'Dr. '.$name;
    }

    /** @param  array<string, mixed>  $report */
    private static function cacheKey(array $report): string
    {
        return 'ai-suggestions:v2:'.$report['period'].':'.$report['from'].':'.$report['to'].':'.config('services.gemini.model');
    }
}
