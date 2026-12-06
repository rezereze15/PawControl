<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Smart suggestions for the clinic owner's Sales Reports, written by simple rules: each
 * rule looks at numbers the report already worked out and, when they cross a line, says
 * what it saw and what to do. No guessing and no outside service, and every suggestion
 * names what it is based on, so the owner can check it.
 *
 * The rules only read the finished report (SalesReport::build), so they need no queries
 * of their own, and any set of numbers can be tested.
 */
final class SalesSuggestions
{
    /** A revenue change (%) big enough to mention. */
    public const BIG_CHANGE = 10.0;

    /** Discounts at or above this share (%) of the amount billed. */
    public const DISCOUNT_SHARE = 10;

    /** One vet doing at least this share (%) of the visits, once there are enough visits. */
    public const BUSY_VET_SHARE = 60;

    public const BUSY_VET_MIN_VISITS = 10;

    /** New vs returning pets: only with enough pets, below LOW (%) or at least HIGH (%). */
    public const RETURNING_MIN_PETS = 5;

    public const RETURNING_LOW = 30;

    public const RETURNING_HIGH = 60;

    /** The quietest weekday gets this share (or less) of the busiest weekday's visits. */
    public const QUIET_DAY_RATIO = 0.5;

    public const BUSY_SLOT_MIN_VISITS = 3;

    /**
     * Every rule that fires, most urgent first (the order of the list below).
     *
     * @param  array<string, mixed>  $report  everything SalesReport::build() worked out
     * @return list<array{id: string, kind: string, title: string, detail: string, basis: string}>
     */
    public static function build(array $report): array
    {
        return array_values(array_filter([
            self::suppliesRunningOut($report),
            self::unpaidBills($report),
            self::revenueChange($report, up: false),
            self::bigDiscounts($report),
            self::busyVet($report),
            self::fewPetsReturn($report),
            self::quietDay($report),
            self::busySlot($report),
            self::revenueChange($report, up: true),
            self::petsKeepReturning($report),
            self::topService($report),
        ]));
    }

    // ─── The rules (each returns a suggestion, or null when it doesn't apply) ─────

    /**
     * A supply at "Reorder now" in the forecast. Until the forecast has enough history,
     * a supply used in the period that is at or below its reorder level.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function suppliesRunningOut(array $report): ?array
    {
        $forecast = $report['forecast']['supplies'];

        if ($forecast['ready']) {
            // Sorted by days left, so the first item is the most urgent.
            [$first, $next] = [$forecast['items'][0] ?? null, $forecast['items'][1] ?? null];

            if ($first === null || $first['level'] !== 'now') {
                return null;
            }

            $detail = 'Reorder it now.';
            if ($next !== null && $next['level'] !== 'ok') {
                $detail .= $next['daysLeft'] === 0
                    ? " {$next['name']} is out of stock too."
                    : " {$next['name']} follows in about ".self::plural($next['daysLeft'], 'day').'.';
            }

            return self::suggestion(
                'supplies',
                'stock',
                $first['daysLeft'] === 0
                    ? "{$first['name']} is out of stock."
                    : "{$first['name']} runs out in about ".self::plural($first['daysLeft'], 'day').'.',
                $detail,
                "stock left vs daily use in the last {$forecast['daysUsed']} days",
            );
        }

        $low = collect($report['supplies'])
            ->where('low', true)
            ->sortBy([['inStock', 'asc'], ['name', 'asc']])
            ->values();

        if ($low->isEmpty()) {
            return null;
        }

        $first = $low->first();
        $more = $low->count() - 1;

        return self::suggestion(
            'supplies',
            'stock',
            "{$first['name']} is low on stock ({$first['inStock']} left).",
            'It is at or below its reorder level, so reorder it soon.'
                .($more > 0 ? ' '.self::plural($more, 'other supply', 'other supplies').' used '.self::periodWords($report).' '.($more === 1 ? 'is' : 'are').' low too.' : ''),
            'reorder levels in Medical Supplies',
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function unpaidBills(array $report): ?array
    {
        ['amount' => $amount, 'bills' => $bills, 'olderThanWeek' => $old] = $report['unpaid'];

        if ($old === 0) {
            return null;
        }

        $days = SalesReport::FOLLOW_UP_DAYS;

        return self::suggestion(
            'unpaid',
            'money',
            self::peso($amount).' is still unpaid across '.self::plural($bills, 'bill').'.',
            match (true) {
                $bills === 1 => "It is older than {$days} days. Ask the clerk to follow up on it.",
                $old === $bills => "All of them are older than {$days} days. Ask the clerk to follow up on them.",
                $old === 1 => "1 of them is older than {$days} days. Ask the clerk to follow up on it first.",
                default => "{$old} of them are older than {$days} days. Ask the clerk to follow up on those first.",
            },
            "unpaid bills right now, older than {$days} days",
        );
    }

    /**
     * Revenue up or down by BIG_CHANGE % or more vs the same days of the period before,
     * and the main reason: the number of paid bills or the size of the average bill.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function revenueChange(array $report, bool $up): ?array
    {
        $change = $report['change']['revenue'];

        if ($change === null || ($up ? $change < self::BIG_CHANGE : $change > -self::BIG_CHANGE)) {
            return null;
        }

        return self::suggestion(
            $up ? 'revenue-up' : 'revenue-down',
            $up ? 'up' : 'down',
            'Revenue is '.($up ? 'up ' : 'down ').self::number($change)."% compared with {$report['compareLabel']}.",
            self::whyRevenueChanged($report['change']),
            'paid revenue vs the same days of the period before',
        );
    }

    /** @param  array{bills: float|null, averageBill: float|null}  $change */
    private static function whyRevenueChanged(array $change): string
    {
        ['bills' => $bills, 'averageBill' => $average] = $change;
        $direction = fn (float $value) => ($value >= 0 ? 'up ' : 'down ').self::number($value).'%';

        // Whichever moved more is the main reason.
        if ($bills !== null && ($average === null || abs($bills) >= abs($average))) {
            return 'Paid bills are '.$direction($bills).', so the number of visits made the biggest difference.'
                .($bills < 0 ? ' Check whether bookings dropped or bills are still unpaid.' : '');
        }

        if ($average !== null) {
            return 'The average bill is '.$direction($average).', so each visit brought in '.($average >= 0 ? 'more' : 'less').'.'
                .($average < 0 ? ' Check the discounts and which services were given.' : '');
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function bigDiscounts(array $report): ?array
    {
        ['billed' => $billed, 'discounts' => $discounts] = $report['mix'];

        if ($billed <= 0 || $discounts / $billed * 100 < self::DISCOUNT_SHARE) {
            return null;
        }

        return self::suggestion(
            'discounts',
            'money',
            'Discounts took '.self::number($discounts / $billed * 100, 0).'% of what was billed '.self::periodWords($report).' ('.self::peso($discounts).').',
            "Check that each discount follows the clinic's rules.",
            'discounts vs the amount billed on paid bills',
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function busyVet(array $report): ?array
    {
        $vets = collect($report['insights']['vets']);
        $total = $vets->sum('visits');
        $top = $vets->sortByDesc('visits')->first();

        if ($vets->count() < 2 || $total < self::BUSY_VET_MIN_VISITS || $top['visits'] / $total * 100 < self::BUSY_VET_SHARE) {
            return null;
        }

        return self::suggestion(
            'busy-vet',
            'people',
            self::doctor($top['name']).' handled '.self::number($top['visits'] / $total * 100, 0).'% of the visits '.self::periodWords($report).'.',
            'Sharing bookings between the '.$vets->count().' vets can cut waiting time.',
            'completed visits per vet',
        );
    }

    /**
     * Few pets came back. Waits until the revenue forecast is ready (3 full months of
     * paid bills): before that, nearly every pet looks new because the history is short.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function fewPetsReturn(array $report): ?array
    {
        ['pets' => $pets, 'returning' => $returning] = $report['insights']['patients'];

        if (! $report['forecast']['revenue']['ready'] || $pets < self::RETURNING_MIN_PETS || $returning / $pets * 100 >= self::RETURNING_LOW) {
            return null;
        }

        return self::suggestion(
            'few-returning',
            'people',
            "Only {$returning} of ".self::plural($pets, 'pet').' seen '.self::periodWords($report).' had visited before.',
            'Remind owners about follow-up check-ups and vaccine schedules so their pets come back.',
            'new vs returning patients',
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function quietDay(array $report): ?array
    {
        $visits = $report['forecast']['visits'];

        if (! $visits['ready']) {
            return null;
        }

        // Days with no visits at all are left out: the clinic is likely closed then.
        $open = collect($visits['days'])->filter(fn (array $day) => $day['expected'] > 0)->values();

        if ($open->count() < 2) {
            return null;
        }

        // On a tie, the earlier day of the week.
        $quiet = $open->reduce(fn (?array $best, array $day) => $best === null || $day['expected'] < $best['expected'] ? $day : $best);
        $busy = $open->reduce(fn (?array $best, array $day) => $best === null || $day['expected'] > $best['expected'] ? $day : $best);

        if ($quiet['expected'] > $busy['expected'] * self::QUIET_DAY_RATIO) {
            return null;
        }

        $quietDay = CarbonImmutable::parse($quiet['date'])->format('l');
        $busyDay = CarbonImmutable::parse($busy['date'])->format('l');

        return self::suggestion(
            'quiet-day',
            'calendar',
            "{$quietDay} is your quietest day (about ".self::number($quiet['expected']).' '.($quiet['expected'] == 1 ? 'visit' : 'visits').').',
            "{$busyDay} gets about ".self::number($busy['expected']).". Consider a {$quietDay} offer, like a vaccination day.",
            "average visits per weekday over the last {$visits['weeksUsed']} weeks",
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function busySlot(array $report): ?array
    {
        $busiest = $report['insights']['busyHours']['busiest'];

        if ($busiest === null || $busiest['visits'] < self::BUSY_SLOT_MIN_VISITS) {
            return null;
        }

        return self::suggestion(
            'busy-slot',
            'calendar',
            "{$busiest['label']} is your busiest time ".self::periodWords($report).' ('.self::plural($busiest['visits'], 'visit').').',
            'Make sure enough vets and staff are on duty then.',
            'completed visits by the time they were booked',
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function petsKeepReturning(array $report): ?array
    {
        ['pets' => $pets, 'returning' => $returning] = $report['insights']['patients'];

        if ($pets < self::RETURNING_MIN_PETS || $returning / $pets * 100 < self::RETURNING_HIGH) {
            return null;
        }

        return self::suggestion(
            'many-returning',
            'people',
            "{$returning} of ".self::plural($pets, 'pet').' seen '.self::periodWords($report).' had visited before.',
            'Owners keep coming back, a good sign of trust in the clinic.',
            'new vs returning patients',
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>|null
     */
    private static function topService(array $report): ?array
    {
        $revenue = $report['services']['revenue'];

        if (count($revenue) < 2) {
            return null;
        }

        $top = $revenue[0];
        $visits = collect($report['services']['mostUsed'])->firstWhere('name', $top['name'])['visits'] ?? 0;

        return self::suggestion(
            'top-service',
            'up',
            "{$top['name']} earned the most ".self::periodWords($report).': '.self::peso($top['amount'])
                .($visits > 0 ? ' from '.self::plural($visits, 'visit') : '').'.',
            'Keep its time slots and supplies ready.',
            'service lines on the bills paid '.self::periodWords($report),
        );
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────────

    /**
     * kind picks the icon and colour on screen: stock, money, down, up, calendar or people.
     *
     * @return array{id: string, kind: string, title: string, detail: string, basis: string}
     */
    private static function suggestion(string $id, string $kind, string $title, string $detail, string $basis): array
    {
        return ['id' => $id, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'basis' => $basis];
    }

    /**
     * The chosen dates in words: "today", "this week", "from Dec 1 to Dec 7", "on Dec 1"
     * (with the years when the dates aren't in this year).
     *
     * @param  array<string, mixed>  $report
     */
    private static function periodWords(array $report): string
    {
        if ($report['period'] === SalesReport::CUSTOM) {
            [$from, $to] = [CarbonImmutable::parse($report['from']), CarbonImmutable::parse($report['to'])];
            $thisYear = CarbonImmutable::parse($report['today'])->year;
            $format = $from->year === $thisYear && $to->year === $thisYear ? 'M j' : 'M j, Y';

            return $from->isSameDay($to) ? 'on '.$from->format($format) : 'from '.$from->format($format).' to '.$to->format($format);
        }

        return match ($report['period']) {
            'today' => 'today',
            'week' => 'this week',
            'year' => 'this year',
            default => 'this month',
        };
    }

    /** ₱1,500 (whole pesos, like the rest of the report). */
    private static function peso(float|int $amount): string
    {
        return '₱'.number_format($amount);
    }

    /** 18.5, 20, 2.5 (no sign: the words say up or down). */
    private static function number(float|int $value, int $decimals = 1): string
    {
        $rounded = round(abs($value), $decimals);

        return number_format($rounded, $rounded == floor($rounded) ? 0 : $decimals);
    }

    /** "1 bill", "3 bills". */
    private static function plural(int $count, string $one, ?string $many = null): string
    {
        return $count.' '.($count === 1 ? $one : ($many ?? $one.'s'));
    }

    /** "Dr. Ana" (names already titled "Dr. …" or "Doc …" are kept), as on the screen. */
    private static function doctor(string $name): string
    {
        $name = trim($name);

        return preg_match('/^(dr|doc)\.?\s/i', $name) ? $name : 'Dr. '.$name;
    }
}
