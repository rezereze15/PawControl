<?php

namespace App\Support;

use App\Models\Billing;
use App\Models\BillingItem;
use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The clinic owner's Sales Reports, worked out from the real bills for one period
 * (this week, this month or this year, up to now) and shaped for the Sales Reports page.
 *
 * Revenue means money received: bills the clerk marked Paid, counted on the day they
 * were paid in clinic time. Bills not paid yet are reported separately (unpaid).
 *
 * Two kinds of time are involved:
 *  - paid_at / issued_at are real moments saved in UTC, so they are converted to the
 *    clinic's timezone before grouping by day,
 *  - a range in clinic time is converted back to UTC before it goes into a query.
 */
final class SalesReport
{
    /** The quick buttons. "custom" (CUSTOM) is any range of days the owner picks. */
    public const PERIODS = ['today', 'week', 'month', 'year'];

    public const DEFAULT_PERIOD = 'month';

    public const CUSTOM = 'custom';

    /** The longest custom range, in days (2 years). */
    public const MAX_CUSTOM_DAYS = 731;

    /** A custom range up to this many days is charted per day; a longer one per month. */
    public const DAYS_BY_DAY = 92;

    /** Unpaid bills older than this many days need a follow-up. */
    public const FOLLOW_UP_DAYS = 7;

    /** How many recent payments the Overview lists. */
    public const LATEST_PAYMENTS = 5;

    /** A built report is reused for this long (and only while the data is unchanged). */
    public const CACHE_SECONDS = 60;

    /** The forecasts are reused for this long (and only while the data is unchanged). */
    public const FORECAST_CACHE_MINUTES = 10;

    private const CACHE_VERSION_KEY = 'sales-report:version';

    /**
     * @param  string  $period  one of PERIODS, or CUSTOM with $from and $to
     * @param  string|null  $from  a custom range's first day (Y-m-d, clinic time)
     * @param  string|null  $to  its last day; dates that are wrong, reversed, in the future
     *                           or too far apart fall back to the default period
     * @return array<string, mixed>
     */
    public static function build(string $period, ?CarbonInterface $now = null, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::instance($now ?? now())->setTimezone(self::timezone());

        // Kept briefly, so switching periods back and forth (and the AI features, which read
        // the same report) skip the queries. Valid for the same minute (the report runs up
        // to "now") and the same data version (forgetCache).
        return self::remember(
            'sales-report:'.md5(json_encode([$period, $from, $to])),
            self::cacheVersion().'|'.$now->format('Y-m-d H:i'),
            self::CACHE_SECONDS,
            fn () => self::compute($period, $now, $from, $to),
        );
    }

    /**
     * Cache::remember with the version and time it is valid for ($stamp) stored inside the
     * entry instead of in its key, so each period keeps ONE entry that is overwritten in
     * place. (Stamps in the key would leave a new file behind every minute and every
     * change, as the file cache only deletes an expired file when it is read again.)
     *
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>
     */
    private static function remember(string $key, string $stamp, int $seconds, callable $build): array
    {
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['stamp'] ?? null) === $stamp) {
            return $cached['value'];
        }

        $value = $build();
        Cache::put($key, ['stamp' => $stamp, 'value' => $value], $seconds);

        return $value;
    }

    /**
     * Makes every cached report and forecast out of date. Called whenever a model the
     * reports read is saved or deleted (AppServiceProvider).
     */
    public static function forgetCache(): void
    {
        // After the save is committed (right away outside a transaction), so a report built
        // meanwhile can't be cached under the new version with the old data.
        DB::afterCommit(fn () => Cache::forever(self::CACHE_VERSION_KEY, (string) Str::uuid()));
    }

    private static function cacheVersion(): string
    {
        return (string) Cache::get(self::CACHE_VERSION_KEY, '0');
    }

    /**
     * The forecasts don't depend on the chosen period, so every period shares them for a
     * few minutes (until the data changes, see forgetCache).
     *
     * @return array<string, mixed>
     */
    private static function forecast(CarbonImmutable $now): array
    {
        return self::remember(
            'sales-forecast',
            self::cacheVersion().'|'.$now->toDateString(),
            self::FORECAST_CACHE_MINUTES * 60,
            fn () => SalesForecast::build($now),
        );
    }

    /** @return array<string, mixed> the report, worked out from the database */
    private static function compute(string $period, CarbonImmutable $now, ?string $from, ?string $to): array
    {
        [$period, $start, $end, $earlierStart, $earlierEnd] = self::resolve($period, $now, $from, $to);

        $days = (int) round($start->startOfDay()->diffInDays($end->startOfDay())) + 1;
        $unit = match (true) {
            $period === 'today' => 'hour',
            $period === 'year', $period === self::CUSTOM && $days > self::DAYS_BY_DAY => 'month',
            default => 'day',
        };

        $paid = self::paidBills($start, $end);
        $totals = self::totals($paid);
        $earlierTotals = self::totals(self::paidBills($earlierStart, $earlierEnd));

        $report = [
            'period' => $period,
            'today' => $now->toDateString(),
            // The dates shown, to fill in the Custom dates picker.
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            // Chart points: hour (Today), month (This year, long custom ranges) or day.
            'unit' => $unit,
            // True while the range runs up to right now (its last day or hour is still going).
            'ongoing' => $end->equalTo($now),
            'rangeLabel' => self::rangeLabel($start, $end),
            // Today is compared with the same weekday last week ("last Monday"), up to the same time.
            'compareLabel' => $period === 'today' ? 'last '.$earlierStart->format('l') : self::rangeLabel($earlierStart, $earlierEnd),
            'compareNote' => $period === 'today'
                ? 'Today is compared with the same weekday last week: '.$earlierStart->format('l, M j').', up to '.$now->format('g:i A').'.'
                : null,
            'totals' => $totals,
            // Percent change vs the same stretch of the previous period; null = nothing to compare.
            'change' => [
                'revenue' => self::percentChange($totals['revenue'], $earlierTotals['revenue']),
                'bills' => self::percentChange($totals['bills'], $earlierTotals['bills']),
                'averageBill' => self::percentChange($totals['averageBill'], $earlierTotals['averageBill']),
            ],
            'unpaid' => self::unpaid($now),
            'series' => self::series($period, $unit, $start, $end, $now, $paid),
            'mix' => self::mix($paid),
            'latestPayments' => self::latestPayments(),
            'services' => self::services($start, $end, $paid),
            'supplies' => self::suppliesUsed($start, $end),
            'forecast' => self::forecast($now),
            'insights' => SalesInsights::build($start, $end, $paid),
        ];

        // Last: these rules read the numbers above, so they need no queries of their own.
        // Smart suggestions, and "What this tells you" under the two Overview charts.
        $report['suggestions'] = SalesSuggestions::build($report);
        $report['readings'] = SalesReadings::build($report);

        return $report;
    }

    /**
     * The period actually shown (wrong or missing custom dates fall back to the default
     * period), its first and last moment, and the stretch it is compared with. Public so
     * the PDF export (SalesReportPdf) lists exactly the bills behind the report's totals.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable, 4: CarbonImmutable}
     */
    public static function resolve(string $period, CarbonImmutable $now, ?string $from = null, ?string $to = null): array
    {
        $custom = $period === self::CUSTOM ? self::customDays($from, $to, $now) : null;

        if ($custom !== null) {
            return [self::CUSTOM, ...self::customRange($custom[0], $custom[1], $now)];
        }

        $period = in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD;
        [$start, $earlierStart, $earlierEnd] = self::range($period, $now);

        return [$period, $start, $now, $earlierStart, $earlierEnd];
    }

    public static function timezone(): string
    {
        return config('app.clinic_timezone', 'Asia/Manila');
    }

    /**
     * Start of the period, and the same stretch of the previous period to compare with
     * (Nov 1 – 27 is compared with Oct 1 – 27, not all of October; today until 10 AM with
     * the same weekday last week until 10 AM).
     * Public so the owner's Home (OwnerHome) compares months the same way.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    public static function range(string $period, CarbonImmutable $now): array
    {
        return match ($period) {
            'today' => [
                $now->startOfDay(),
                $now->subWeek()->startOfDay(),
                $now->subWeek(),
            ],
            'week' => [
                $now->startOfWeek(CarbonInterface::MONDAY),
                $now->startOfWeek(CarbonInterface::MONDAY)->subWeek(),
                $now->subWeek(),
            ],
            'year' => [
                $now->startOfYear(),
                $now->subYearNoOverflow()->startOfYear(),
                $now->subYearNoOverflow(),
            ],
            default => [
                $now->startOfMonth(),
                $now->subMonthNoOverflow()->startOfMonth(),
                $now->subMonthNoOverflow(),
            ],
        };
    }

    /**
     * A custom range's first and last day (midnight, clinic time), or null when the dates
     * can't be used: not real dates, the first after the last, the last after today, or
     * more than MAX_CUSTOM_DAYS days.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function customDays(?string $from, ?string $to, CarbonImmutable $now): ?array
    {
        [$first, $last] = [self::day($from), self::day($to)];

        if ($first === null || $last === null || $first->gt($last) || $last->gt($now->startOfDay())) {
            return null;
        }

        return $first->diffInDays($last) + 1 > self::MAX_CUSTOM_DAYS ? null : [$first, $last];
    }

    /** "2026-12-01" as midnight in clinic time; null for anything that isn't a real date. */
    private static function day(?string $value): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::create((int) $parts[1], (int) $parts[2], (int) $parts[3], 0, 0, 0, self::timezone());
    }

    /**
     * A custom range up to its last moment (right now when it ends today), and the same
     * number of days just before it to compare with (Dec 1 – 7 with Nov 24 – 30).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    private static function customRange(CarbonImmutable $first, CarbonImmutable $last, CarbonImmutable $now): array
    {
        $days = (int) round($first->diffInDays($last)) + 1;
        $end = $last->isSameDay($now) ? $now : $last->endOfDay();

        return [$first, $end, $first->subDays($days), $end->subDays($days)];
    }

    /**
     * Bills marked Paid between two moments, with their lines. Public, like totals(),
     * percentChange() and unpaid() below: the owner's Home (OwnerHome) uses them too,
     * so Home and Sales Reports always show the same money.
     *
     * @return Collection<int, Billing>
     */
    public static function paidBills(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Billing::query()
            ->with('items')
            ->where('status', Billing::STATUS_PAID)
            // The database keeps UTC moments: a Manila midnight is 16:00 UTC the day before.
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->get();
    }

    /** Lines minus the discount and the online down payment: what the clerk still has to collect. */
    private static function billTotal(Billing $billing): float
    {
        $subtotal = $billing->items->sum(fn (BillingItem $item) => $item->quantity * (float) $item->unit_price);

        return Billing::amountDue($subtotal, (float) $billing->discount, (float) $billing->down_payment);
    }

    /** Revenue from a bill: paid at the desk plus the down payment already paid online. */
    public static function amountCollected(Billing $billing): float
    {
        $desk = $billing->amount_paid === null ? self::billTotal($billing) : (float) $billing->amount_paid;

        return $desk + (float) $billing->down_payment;
    }

    /**
     * @param  Collection<int, Billing>  $bills
     * @return array{revenue: float, bills: int, averageBill: float}
     */
    public static function totals(Collection $bills): array
    {
        $revenue = round((float) $bills->sum(fn (Billing $billing) => self::amountCollected($billing)), 2);
        $count = $bills->count();

        return [
            'revenue' => $revenue,
            'bills' => $count,
            'averageBill' => $count > 0 ? round($revenue / $count, 2) : 0.0,
        ];
    }

    public static function percentChange(float|int $current, float|int $earlier): ?float
    {
        return $earlier > 0 ? round(($current - $earlier) / $earlier * 100, 1) : null;
    }

    /**
     * Bills not paid yet, right now (not limited to the period).
     *
     * @return array{amount: float, bills: int, olderThanWeek: int, olderThanWeekAmount: float}
     */
    public static function unpaid(CarbonImmutable $now): array
    {
        $bills = Billing::query()
            ->with('items')
            ->where('status', '!=', Billing::STATUS_PAID)
            ->get();
        $cutoff = $now->subDays(self::FOLLOW_UP_DAYS);
        $old = $bills->filter(fn (Billing $billing) => $billing->issued_at->lt($cutoff));

        return [
            'amount' => round((float) $bills->sum(fn (Billing $billing) => self::billTotal($billing)), 2),
            'bills' => $bills->count(),
            'olderThanWeek' => $old->count(),
            // What those older bills still owe (the owner's Home: "Needs your attention").
            'olderThanWeekAmount' => round((float) $old->sum(fn (Billing $billing) => self::billTotal($billing)), 2),
        ];
    }

    /**
     * Revenue per chart point: per hour (Today), per day (week, month, a custom range up to
     * DAYS_BY_DAY days) or per month (year, longer custom ranges). Points still ahead have
     * no value (null), so the chart line stops now; for the week, month and year their
     * "expected" value (SalesForecast) draws the dashed line instead, with enough history.
     *
     * @param  Collection<int, Billing>  $paid
     * @return list<array{key: string, label: string, short: string, paid: float|null, expected: float|null}>
     */
    private static function series(string $period, string $unit, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now, Collection $paid): array
    {
        $keyFormat = match ($unit) {
            'hour' => 'Y-m-d H',
            'month' => 'Y-m',
            default => 'Y-m-d',
        };
        $paidAt = fn (Billing $billing) => $billing->paid_at->toImmutable()->setTimezone(self::timezone());
        $totals = $paid
            ->groupBy(fn (Billing $billing) => $paidAt($billing)->format($keyFormat))
            ->map(fn (Collection $bills) => round((float) $bills->sum(fn (Billing $billing) => self::amountCollected($billing)), 2));

        $current = $now->format($keyFormat);
        // Only the quick periods that run on past today get the dashed line.
        $expected = in_array($period, ['week', 'month', 'year'], true) ? SalesForecast::expectedFor($period, $now) : null;
        $points = [];

        foreach (self::chartSteps($period, $unit, $start, $end, $paid->map($paidAt)) as $step) {
            $key = $step->format($keyFormat);

            $points[] = [
                'key' => $key,
                'label' => self::pointLabel($period, $unit, $step, $start, $end),
                'short' => match (true) {
                    $unit === 'hour' => $step->format('g A'),
                    $period === 'week' => $step->format('D'),
                    $period === 'year' => $step->format('M'),
                    // A custom range over two years: "Dec ’25", "Jan ’26".
                    $unit === 'month' => $start->year === $end->year ? $step->format('M') : $step->format('M').' ’'.$step->format('y'),
                    default => $step->format('M j'),
                },
                'paid' => $key > $current ? null : ($totals[$key] ?? 0.0),
                // Dashed line: starts at today's point (so it joins the solid line), then the
                // forecast for each day or month ahead. Null everywhere with too little history.
                'expected' => match (true) {
                    $expected === null, $key < $current => null,
                    $key === $current => $totals[$key] ?? 0.0,
                    default => $expected($step),
                },
            ];
        }

        return $points;
    }

    /**
     * Where each chart point starts. Today: each hour of the booking day (9 AM – 5 PM, wider
     * when a payment came in outside it); week: Monday to Sunday; month: each of its days;
     * year: January to December; custom: each day, or each month, of the range.
     *
     * @param  Collection<int, CarbonImmutable>  $paidTimes
     * @return list<CarbonImmutable>
     */
    private static function chartSteps(string $period, string $unit, CarbonImmutable $start, CarbonImmutable $end, Collection $paidTimes): array
    {
        if ($unit === 'hour') {
            $first = min(SalesInsights::FIRST_HOUR, $paidTimes->min(fn (CarbonImmutable $at) => $at->hour) ?? SalesInsights::FIRST_HOUR);
            $last = max(SalesInsights::LAST_HOUR, $paidTimes->max(fn (CarbonImmutable $at) => $at->hour) ?? SalesInsights::LAST_HOUR);

            return array_map(fn (int $hour) => $start->setTime($hour, 0), range($first, $last));
        }

        $last = match ($period) {
            'week' => $start->addDays(6),
            'month' => $start->endOfMonth(),
            'year' => $start->endOfYear(),
            default => $end,
        };
        $byMonth = $unit === 'month';
        $steps = [];

        for ($step = $byMonth ? $start->startOfMonth() : $start->startOfDay(); $step->lte($last); $step = $byMonth ? $step->addMonthNoOverflow() : $step->addDay()) {
            $steps[] = $step;
        }

        return $steps;
    }

    /**
     * A chart point's full name, for the tooltip and the table: "10 AM – 11 AM", "Mon, Dec 7",
     * "November 2026", or "Sep 15 – 30, 2026" for a month a custom range only partly covers.
     */
    private static function pointLabel(string $period, string $unit, CarbonImmutable $step, CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($unit === 'hour') {
            return $step->format('g A').' – '.$step->addHour()->format('g A');
        }

        if ($unit === 'day') {
            return $step->format('D, M j');
        }

        $first = $step->max($start);
        $last = $step->endOfMonth()->min($end);
        $whole = $period !== self::CUSTOM || ($first->isSameDay($step) && $last->isSameDay($step->endOfMonth()));

        return $whole ? $step->format('F Y') : self::rangeLabel($first, $last);
    }

    /**
     * Where the money came from: each line of the paid bills, matched by name to the
     * Services and Medical Supplies lists. Lines the clerk added or renamed count as Others.
     *
     * @param  Collection<int, Billing>  $paid
     * @return array{services: float, supplies: float, others: float, billed: float, discounts: float}
     */
    private static function mix(Collection $paid): array
    {
        $services = self::lowercaseNames(Service::query()->pluck('name'));
        $supplies = self::lowercaseNames(MedicalSupply::query()->pluck('name'));
        $mix = ['services' => 0.0, 'supplies' => 0.0, 'others' => 0.0];

        foreach ($paid as $billing) {
            foreach ($billing->items as $item) {
                $name = mb_strtolower(trim($item->description));
                $kind = match (true) {
                    isset($services[$name]) => 'services',
                    isset($supplies[$name]) => 'supplies',
                    default => 'others',
                };
                $mix[$kind] += $item->quantity * (float) $item->unit_price;
            }
        }

        $mix = array_map(fn (float $amount) => round($amount, 2), $mix);

        return [
            ...$mix,
            'billed' => round(array_sum($mix), 2),
            'discounts' => round((float) $paid->sum(fn (Billing $billing) => (float) $billing->discount), 2),
        ];
    }

    /**
     * Names keyed in lower case, for matching whatever the capitals ("consultation" =>
     * "Consultation"); the value keeps the spelling from the list.
     *
     * @param  Collection<int, string>  $names
     * @return array<string, string>
     */
    private static function lowercaseNames(Collection $names): array
    {
        return $names->mapWithKeys(fn (string $name) => [mb_strtolower(trim($name)) => $name])->all();
    }

    /**
     * Services tab: how often each service was given (records the vets completed in the
     * period) and how much each brought in (service lines on the bills paid in the period).
     *
     * @param  Collection<int, Billing>  $paid
     * @return array{mostUsed: list<array{name: string, visits: int}>, revenue: list<array{name: string, amount: float}>}
     */
    private static function services(CarbonImmutable $from, CarbonImmutable $to, Collection $paid): array
    {
        $names = self::lowercaseNames(Service::query()->pluck('name'));

        $visits = [];
        $records = MedicalRecord::query()
            ->with('services')
            ->where('status', MedicalRecord::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$from->utc(), $to->utc()])
            ->get(['id', 'service_type']);

        foreach ($records as $record) {
            // Same rule as the bill: the services the vet ticked, else the booked service.
            $given = $record->services->pluck('name')->all()
                ?: array_filter([$names[mb_strtolower(trim((string) $record->service_type))] ?? null]);

            foreach ($given as $name) {
                $visits[$name] = ($visits[$name] ?? 0) + 1;
            }
        }

        return [
            'mostUsed' => self::ranked($visits, 'visits'),
            'revenue' => self::serviceRevenue($paid, $names),
        ];
    }

    /**
     * How much each service brought in: the service lines on the paid bills, matched by
     * name to the Services list, biggest first. Also the owner's Home "Top services".
     *
     * @param  Collection<int, Billing>  $paid
     * @param  array<string, string>|null  $names  lowercaseNames() of the Services list; loaded when null
     * @return list<array{name: string, amount: float}>
     */
    public static function serviceRevenue(Collection $paid, ?array $names = null): array
    {
        $names ??= self::lowercaseNames(Service::query()->pluck('name'));
        $revenue = [];

        foreach ($paid as $billing) {
            foreach ($billing->items as $item) {
                $name = $names[mb_strtolower(trim($item->description))] ?? null;

                if ($name !== null) {
                    $revenue[$name] = ($revenue[$name] ?? 0) + $item->quantity * (float) $item->unit_price;
                }
            }
        }

        return self::ranked(array_map(fn (float|int $amount) => round((float) $amount, 2), $revenue), 'amount');
    }

    /**
     * [name => number] as a list, biggest first; equal numbers in name order.
     *
     * @param  array<string, int|float>  $values
     * @return list<array<string, string|int|float>>
     */
    private static function ranked(array $values, string $key): array
    {
        return collect($values)
            ->map(fn (int|float $value, string $name) => ['name' => $name, $key => $value])
            ->sortBy([[$key, 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Supplies the vets used on the records completed in the period: one SQL GROUP BY
     * adds up the amount and its value (at the price saved on each record), next to
     * today's stock. Low = at or below the reorder level, as in the Medical Supplies module.
     *
     * @return list<array{id: int, name: string, unit: string, used: int, value: float, inStock: int, low: bool}>
     */
    private static function suppliesUsed(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('medical_record_supplies')
            ->join('medical_records', 'medical_records.id', '=', 'medical_record_supplies.medical_record_id')
            ->join('medical_supplies', 'medical_supplies.id', '=', 'medical_record_supplies.medical_supply_id')
            ->where('medical_records.status', MedicalRecord::STATUS_COMPLETED)
            ->whereBetween('medical_records.completed_at', [$from->utc(), $to->utc()])
            ->groupBy(
                'medical_supplies.id',
                'medical_supplies.name',
                'medical_supplies.unit_of_measure',
                'medical_supplies.reorder_level',
            )
            ->select([
                'medical_supplies.id',
                'medical_supplies.name',
                'medical_supplies.unit_of_measure',
                'medical_supplies.reorder_level',
                DB::raw('SUM(medical_record_supplies.quantity) AS used'),
                DB::raw('SUM(medical_record_supplies.quantity * medical_record_supplies.unit_price) AS value'),
            ])
            // Today's usable stock: the total left in the supply's batches that aren't expired or disposed.
            ->selectSub(MedicalSupply::usableStockQuery(), 'stock_quantity')
            ->get()
            ->map(fn (object $row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'unit' => $row->unit_of_measure,
                'used' => (int) $row->used,
                'value' => round((float) $row->value, 2),
                'inStock' => (int) $row->stock_quantity,
                'low' => (int) $row->stock_quantity <= (int) $row->reorder_level,
            ])
            ->sortBy([['value', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * The most recent payments, whatever the period. Also on the owner's Home.
     *
     * @return list<array<string, mixed>>
     */
    public static function latestPayments(): array
    {
        return Billing::query()
            ->with(['items', 'medicalRecord.pet'])
            ->where('status', Billing::STATUS_PAID)
            ->whereNotNull('paid_at')
            ->latest('paid_at')
            ->latest('id')
            ->limit(self::LATEST_PAYMENTS)
            ->get()
            ->map(function (Billing $billing) {
                $record = $billing->medicalRecord;
                $pet = $record?->pet;
                $paidAt = $billing->paid_at->toImmutable()->setTimezone(self::timezone());

                return [
                    'id' => $billing->id,
                    'receiptNo' => $billing->receiptNumber(),
                    'pet' => $pet?->petName ?? 'Unknown pet',
                    'breed' => $pet?->breed ?: $pet?->species,
                    'service' => $record?->service_type ?: ($billing->items->first()?->description ?? 'Visit'),
                    'amount' => round(self::amountCollected($billing), 2),
                    'paidOn' => $paidAt->format('M j, Y'),
                    // Clinic clock time, so Home can say "Today, 9:52 AM".
                    'paidAt' => $paidAt->format('Y-m-d\TH:i:s'),
                ];
            })
            ->values()
            ->all();
    }

    /** "Nov 1 – 27, 2026", "Oct 26 – Nov 1, 2026", "Dec 29, 2025 – Jan 4, 2026". */
    public static function rangeLabel(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return match (true) {
            $from->isSameDay($to) => $from->format('M j, Y'),
            $from->year !== $to->year => $from->format('M j, Y').' – '.$to->format('M j, Y'),
            $from->month !== $to->month => $from->format('M j').' – '.$to->format('M j, Y'),
            default => $from->format('M j').' – '.$to->format('j, Y'),
        };
    }
}
