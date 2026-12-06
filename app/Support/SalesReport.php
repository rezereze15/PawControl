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
use Illuminate\Support\Facades\DB;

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
    public const PERIODS = ['week', 'month', 'year'];

    public const DEFAULT_PERIOD = 'month';

    /** Unpaid bills older than this many days need a follow-up. */
    public const FOLLOW_UP_DAYS = 7;

    /** How many recent payments the Overview lists. */
    public const LATEST_PAYMENTS = 5;

    /** @return array<string, mixed> */
    public static function build(string $period, ?CarbonInterface $now = null): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD;
        $now = CarbonImmutable::instance($now ?? now())->setTimezone(self::timezone());
        [$start, $earlierStart, $earlierEnd] = self::range($period, $now);

        $paid = self::paidBills($start, $now);
        $totals = self::totals($paid);
        $earlierTotals = self::totals(self::paidBills($earlierStart, $earlierEnd));

        $report = [
            'period' => $period,
            'today' => $now->toDateString(),
            'rangeLabel' => self::rangeLabel($start, $now),
            'compareLabel' => self::rangeLabel($earlierStart, $earlierEnd),
            'totals' => $totals,
            // Percent change vs the same stretch of the previous period; null = nothing to compare.
            'change' => [
                'revenue' => self::percentChange($totals['revenue'], $earlierTotals['revenue']),
                'bills' => self::percentChange($totals['bills'], $earlierTotals['bills']),
                'averageBill' => self::percentChange($totals['averageBill'], $earlierTotals['averageBill']),
            ],
            'unpaid' => self::unpaid($now),
            'series' => self::series($period, $start, $now, $paid),
            'mix' => self::mix($paid),
            'latestPayments' => self::latestPayments(),
            'services' => self::services($start, $now, $paid),
            'supplies' => self::suppliesUsed($start, $now),
            'forecast' => SalesForecast::build($now),
            'insights' => SalesInsights::build($start, $now, $paid),
        ];

        // Last: these rules read the numbers above, so they need no queries of their own.
        // Smart suggestions, and "What this tells you" under the two Overview charts.
        $report['suggestions'] = SalesSuggestions::build($report);
        $report['readings'] = SalesReadings::build($report);

        return $report;
    }

    public static function timezone(): string
    {
        return config('app.clinic_timezone', 'Asia/Manila');
    }

    /**
     * Start of the period, and the same stretch of the previous period to compare with
     * (Nov 1 – 27 is compared with Oct 1 – 27, not all of October).
     * Public so the owner's Home (OwnerHome) compares months the same way.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    public static function range(string $period, CarbonImmutable $now): array
    {
        return match ($period) {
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
     * Revenue per day (week, month) or per month (year). Days or months still ahead
     * have no value (null), so the chart line stops at today; their "expected" value
     * (SalesForecast) draws the dashed line instead, when there is enough history.
     *
     * @param  Collection<int, Billing>  $paid
     * @return list<array{key: string, label: string, short: string, paid: float|null, expected: float|null}>
     */
    private static function series(string $period, CarbonImmutable $start, CarbonImmutable $now, Collection $paid): array
    {
        $byYear = $period === 'year';
        $keyFormat = $byYear ? 'Y-m' : 'Y-m-d';
        $totals = $paid
            ->groupBy(fn (Billing $billing) => $billing->paid_at->toImmutable()->setTimezone(self::timezone())->format($keyFormat))
            ->map(fn (Collection $bills) => round((float) $bills->sum(fn (Billing $billing) => self::amountCollected($billing)), 2));

        $steps = match ($period) {
            'week' => 7,
            'year' => 12,
            default => $start->daysInMonth,
        };
        $today = $now->format($keyFormat);
        $expected = SalesForecast::expectedFor($period, $now);
        $points = [];

        for ($i = 0; $i < $steps; $i++) {
            $day = $byYear ? $start->addMonthsNoOverflow($i) : $start->addDays($i);
            $key = $day->format($keyFormat);

            $points[] = [
                'key' => $key,
                'label' => $byYear ? $day->format('F Y') : $day->format('D, M j'),
                'short' => match ($period) {
                    'week' => $day->format('D'),
                    'year' => $day->format('M'),
                    default => $day->format('M j'),
                },
                'paid' => $key > $today ? null : ($totals[$key] ?? 0.0),
                // Dashed line: starts at today's point (so it joins the solid line), then the
                // forecast for each day or month ahead. Null everywhere with too little history.
                'expected' => match (true) {
                    $expected === null, $key < $today => null,
                    $key === $today => $totals[$key] ?? 0.0,
                    default => $expected($day),
                },
            ];
        }

        return $points;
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
                'medical_supplies.stock_quantity',
                'medical_supplies.reorder_level',
            )
            ->select([
                'medical_supplies.id',
                'medical_supplies.name',
                'medical_supplies.unit_of_measure',
                'medical_supplies.stock_quantity',
                'medical_supplies.reorder_level',
                DB::raw('SUM(medical_record_supplies.quantity) AS used'),
                DB::raw('SUM(medical_record_supplies.quantity * medical_record_supplies.unit_price) AS value'),
            ])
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
