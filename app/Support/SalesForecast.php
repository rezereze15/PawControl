<?php

namespace App\Support;

use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Forecasts tab of the clinic owner's Sales Reports: what is likely to happen next,
 * worked out with simple math anyone can check from the clinic's own history.
 *
 *  - revenue: a trend line through the last full months of paid revenue, continued
 *    to this month and next month, with a likely range,
 *  - visits: next week, the average visits per weekday over the last full weeks,
 *    next to what is already booked,
 *  - supplies: days of stock left at the rate the vets used them in the last 4 weeks.
 *
 * Each part needs some history first; until then it says when it will be ready.
 *
 * Times: paid_at is a real moment (UTC), converted to clinic time. visit_date is the
 * clinic's clock time as booked, so it is read and queried as it is, without converting.
 */
final class SalesForecast
{
    /** Full months of paid bills before a revenue forecast, and the most months used. */
    public const MONTHS_NEEDED = 3;

    public const MONTHS_USED = 6;

    /** Full weeks of history before weekday averages, and the most weeks used. */
    public const WEEKS_NEEDED = 4;

    public const WEEKS_USED = 8;

    /** Supply use is measured over the last 4 weeks, once there is at least 1 week. */
    public const SUPPLY_DAYS = 28;

    public const SUPPLY_DAYS_NEEDED = 7;

    /** Days of stock left at which a supply needs reordering now / soon. */
    public const REORDER_NOW_DAYS = 7;

    public const REORDER_SOON_DAYS = 21;

    /** The likely range is never narrower than ±10% of the forecast. */
    public const MIN_RANGE = 0.10;

    public const SUPPLIES_LISTED = 8;

    /** @return array{revenue: array<string, mixed>, visits: array<string, mixed>, supplies: array<string, mixed>} */
    public static function build(CarbonImmutable $now): array
    {
        $now = $now->setTimezone(SalesReport::timezone());

        return [
            'revenue' => self::revenue($now),
            'visits' => self::visits($now),
            'supplies' => self::supplies($now),
        ];
    }

    /**
     * For the Overview chart's dashed line: the expected revenue of a day ahead (week and
     * month views: that weekday's average) or a month ahead (year view: the trend line).
     * Null when there is not enough history yet.
     *
     * @return (Closure(CarbonImmutable): float)|null
     */
    public static function expectedFor(string $period, CarbonImmutable $now): ?Closure
    {
        $now = $now->setTimezone(SalesReport::timezone());

        if ($period === 'year') {
            $months = self::fullMonths($now);

            if (count($months) < self::MONTHS_NEEDED) {
                return null;
            }

            [$start, $slope] = self::trendLine(array_values($months));
            $count = count($months);
            $thisMonth = $now->startOfMonth();

            return fn (CarbonImmutable $month) => round(max(0, $start + $slope * ($count + self::monthsBetween($thisMonth, $month))), 2);
        }

        $averages = self::weekdayRevenue($now);

        return $averages === null ? null : fn (CarbonImmutable $day) => $averages[$day->dayOfWeekIso];
    }

    // ─── Revenue ────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function revenue(CarbonImmutable $now): array
    {
        $first = self::firstPaidAt();
        $months = self::fullMonths($now);

        if (count($months) < self::MONTHS_NEEDED) {
            return [
                'ready' => false,
                'monthsNeeded' => self::MONTHS_NEEDED,
                'monthsSoFar' => count($months),
                // First paid month (partial) + the full months needed: ready the month after.
                'readyOn' => $first?->startOfMonth()->addMonthsNoOverflow(self::MONTHS_NEEDED + 1)->format('F Y'),
            ];
        }

        $values = array_values($months);
        [$start, $slope] = self::trendLine($values);
        $spread = self::spread($values, $start, $slope);
        $count = count($values);
        $points = [];

        foreach (array_keys($months) as $x => $key) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $key, SalesReport::timezone());
            $last = $x === $count - 1;

            $points[] = [
                'key' => $key,
                'label' => $month->format('F Y'),
                'short' => $month->format('M'),
                'actual' => $months[$key],
                // The last finished month also starts the dashed line and the range, so they join.
                'forecast' => $last ? $months[$key] : null,
                'range' => $last ? [$months[$key], $months[$key]] : null,
                'soFar' => null,
            ];
        }

        $thisMonth = $now->startOfMonth();
        $soFar = self::revenueOf(self::paidBetween($thisMonth, $now->addSecond()));
        $ahead = [];

        foreach ([0, 1] as $step) {
            $month = $thisMonth->addMonthsNoOverflow($step);
            $value = max(0, $start + $slope * ($count + $step));
            $margin = max(2 * $spread, self::MIN_RANGE * $value);
            $ahead[$step] = [
                'label' => $month->format('F Y'),
                'forecast' => round($value, 2),
                'low' => round(max(0, $value - $margin), 2),
                'high' => round($value + $margin, 2),
            ];

            $points[] = [
                'key' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
                'short' => $month->format('M'),
                'actual' => null,
                'forecast' => $ahead[$step]['forecast'],
                'range' => [$ahead[$step]['low'], $ahead[$step]['high']],
                'soFar' => $step === 0 ? $soFar : null,
            ];
        }

        return [
            'ready' => true,
            'monthsUsed' => $count,
            'points' => $points,
            'thisMonth' => [...$ahead[0], 'soFar' => $soFar],
            'nextMonth' => $ahead[1],
        ];
    }

    /**
     * The straight line closest to all the points (least squares): y = a + b·x, where
     * x = 0, 1, 2 … is the month. Returns [a, b]; b is how much revenue grows per month.
     *
     * @param  list<float>  $values
     * @return array{0: float, 1: float}
     */
    private static function trendLine(array $values): array
    {
        $count = count($values);
        $meanX = ($count - 1) / 2;
        $meanY = array_sum($values) / $count;
        $up = 0.0;
        $down = 0.0;

        foreach ($values as $x => $y) {
            $up += ($x - $meanX) * ($y - $meanY);
            $down += ($x - $meanX) ** 2;
        }

        $slope = $down > 0 ? $up / $down : 0.0;

        return [$meanY - $slope * $meanX, $slope];
    }

    /**
     * How far the real months usually land from the trend line (the standard error).
     *
     * @param  list<float>  $values
     */
    private static function spread(array $values, float $start, float $slope): float
    {
        $squares = 0.0;

        foreach ($values as $x => $y) {
            $squares += ($y - ($start + $slope * $x)) ** 2;
        }

        return sqrt($squares / max(1, count($values) - 2));
    }

    /**
     * Paid revenue per full month, oldest first: the months after the first month with a
     * paid bill (usually partial) and before this month (still running), at most MONTHS_USED.
     *
     * @return array<string, float> ['2026-12' => 152000.0, …]
     */
    private static function fullMonths(CarbonImmutable $now): array
    {
        $first = self::firstPaidAt();

        if ($first === null) {
            return [];
        }

        $thisMonth = $now->startOfMonth();
        $from = $first->startOfMonth()->addMonthNoOverflow()->max($thisMonth->subMonthsNoOverflow(self::MONTHS_USED));

        if ($from->greaterThanOrEqualTo($thisMonth)) {
            return [];
        }

        $totals = self::paidBetween($from, $thisMonth)
            ->groupBy(fn (Billing $billing) => self::clinicTime($billing)->format('Y-m'))
            ->map(fn (Collection $bills) => self::revenueOf($bills));
        $months = [];

        for ($month = $from; $month->lessThan($thisMonth); $month = $month->addMonthNoOverflow()) {
            $months[$month->format('Y-m')] = $totals[$month->format('Y-m')] ?? 0.0;
        }

        return $months;
    }

    private static function monthsBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return ($to->year - $from->year) * 12 + $to->month - $from->month;
    }

    /**
     * Average paid revenue per weekday (1 = Monday … 7 = Sunday) over the last full weeks,
     * or null with fewer than WEEKS_NEEDED full weeks of paid bills.
     *
     * @return array<int, float>|null
     */
    private static function weekdayRevenue(CarbonImmutable $now): ?array
    {
        $weeks = self::fullWeeks(self::firstPaidAt(), $now);

        if ($weeks < self::WEEKS_NEEDED) {
            return null;
        }

        $thisWeek = $now->startOfWeek(CarbonInterface::MONDAY);
        $sums = array_fill(1, 7, 0.0);

        foreach (self::paidBetween($thisWeek->subWeeks($weeks), $thisWeek) as $billing) {
            $sums[self::clinicTime($billing)->dayOfWeekIso] += SalesReport::amountCollected($billing);
        }

        return array_map(fn (float $sum) => round($sum / $weeks, 2), $sums);
    }

    // ─── Visits ─────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function visits(CarbonImmutable $now): array
    {
        $first = self::firstVisitAt();
        $weeks = self::fullWeeks($first, $now);
        $ready = $weeks >= self::WEEKS_NEEDED;
        $thisWeek = $now->startOfWeek(CarbonInterface::MONDAY);
        $nextWeek = $thisWeek->addWeek();
        $booked = self::visitsPerWeekday($nextWeek, $nextWeek->addWeek());
        $past = $ready ? self::visitsPerWeekday($thisWeek->subWeeks($weeks), $thisWeek) : null;
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $nextWeek->addDays($i);

            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D, M j'),
                'short' => $day->format('D'),
                'expected' => $past === null ? null : round($past[$i + 1] / $weeks, 1),
                'booked' => $booked[$i + 1],
            ];
        }

        return [
            'ready' => $ready,
            'weeksNeeded' => self::WEEKS_NEEDED,
            'weeksUsed' => $ready ? $weeks : 0,
            // First visit's week (partial) + the full weeks needed: ready the Monday after.
            'readyOn' => $first?->startOfWeek(CarbonInterface::MONDAY)->addWeeks(self::WEEKS_NEEDED + 1)->format('M j, Y'),
            'weekLabel' => SalesReport::rangeLabel($nextWeek, $nextWeek->addDays(6)),
            'days' => $days,
        ];
    }

    /**
     * Visits per weekday (1 = Monday … 7 = Sunday) from $from up to, not including, $to.
     *
     * @return array<int, int>
     */
    private static function visitsPerWeekday(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = array_fill(1, 7, 0);

        MedicalRecord::query()
            ->where('visit_date', '>=', self::clockTime($from))
            ->where('visit_date', '<', self::clockTime($to))
            ->get(['id', 'visit_date'])
            ->each(function (MedicalRecord $record) use (&$counts): void {
                $counts[$record->visit_date->dayOfWeekIso]++;
            });

        return $counts;
    }

    // ─── Supplies ───────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function supplies(CarbonImmutable $now): array
    {
        $first = self::firstVisitAt();
        $history = $first !== null && $first->lessThan($now)
            ? (int) $first->startOfDay()->diffInDays($now->startOfDay(), true)
            : 0;
        $days = min(self::SUPPLY_DAYS, $history);

        if ($days < self::SUPPLY_DAYS_NEEDED) {
            return [
                'ready' => false,
                'daysNeeded' => self::SUPPLY_DAYS_NEEDED,
                'readyOn' => $first?->startOfDay()->addDays(self::SUPPLY_DAYS_NEEDED)->format('M j, Y'),
                'items' => [],
            ];
        }

        // Stock is taken off when the vet saves the record, so use is counted by visit day.
        $used = DB::table('medical_record_supplies')
            ->join('medical_records', 'medical_records.id', '=', 'medical_record_supplies.medical_record_id')
            ->where('medical_records.visit_date', '>=', self::clockTime($now->startOfDay()->subDays($days)))
            ->where('medical_records.visit_date', '<=', self::clockTime($now))
            ->groupBy('medical_record_supplies.medical_supply_id')
            ->select(['medical_record_supplies.medical_supply_id', DB::raw('SUM(medical_record_supplies.quantity) AS used')])
            ->pluck('used', 'medical_supply_id');

        $items = MedicalSupply::query()
            ->withStock()
            ->whereIn('id', $used->keys())
            ->where('is_active', true)
            ->get()
            ->map(function (MedicalSupply $supply) use ($used, $days, $now) {
                $perDay = (int) $used[$supply->id] / $days;
                $daysLeft = (int) floor(max(0, $supply->stock_quantity) / $perDay);

                return [
                    'id' => $supply->id,
                    'name' => $supply->name,
                    'unit' => $supply->unit_of_measure,
                    'inStock' => (int) $supply->stock_quantity,
                    'perDay' => round($perDay, 1),
                    'daysLeft' => $daysLeft,
                    'runsOutOn' => $now->addDays($daysLeft)->format('M j, Y'),
                    'level' => match (true) {
                        $daysLeft <= self::REORDER_NOW_DAYS => 'now',
                        $daysLeft <= self::REORDER_SOON_DAYS => 'soon',
                        default => 'ok',
                    },
                ];
            })
            ->sortBy([['daysLeft', 'asc'], ['name', 'asc']])
            ->take(self::SUPPLIES_LISTED)
            ->values()
            ->all();

        return ['ready' => true, 'daysUsed' => $days, 'items' => $items];
    }

    // ─── Shared helpers ─────────────────────────────────────────────────────────

    /**
     * Full Monday–Sunday weeks between the week of $first (usually partial) and this
     * week (still running), at most WEEKS_USED.
     */
    private static function fullWeeks(?CarbonImmutable $first, CarbonImmutable $now): int
    {
        if ($first === null) {
            return 0;
        }

        $firstFull = $first->startOfWeek(CarbonInterface::MONDAY)->addWeek();
        $thisWeek = $now->startOfWeek(CarbonInterface::MONDAY);

        if ($firstFull->greaterThanOrEqualTo($thisWeek)) {
            return 0;
        }

        return min(self::WEEKS_USED, intdiv((int) round($firstFull->diffInDays($thisWeek, true)), 7));
    }

    /** @return Collection<int, Billing> paid from $from up to, not including, $to */
    private static function paidBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Billing::query()
            ->with('items')
            ->where('status', Billing::STATUS_PAID)
            // paid_at is a real moment saved in UTC: convert the clinic-time range first.
            ->where('paid_at', '>=', $from->utc())
            ->where('paid_at', '<', $to->utc())
            ->get();
    }

    /** @param  Collection<int, Billing>  $bills */
    private static function revenueOf(Collection $bills): float
    {
        return round((float) $bills->sum(fn (Billing $billing) => SalesReport::amountCollected($billing)), 2);
    }

    private static function clinicTime(Billing $billing): CarbonImmutable
    {
        return $billing->paid_at->toImmutable()->setTimezone(SalesReport::timezone());
    }

    /** A clinic-time moment as the clock time stored in visit_date (no conversion). */
    private static function clockTime(CarbonImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }

    private static function firstPaidAt(): ?CarbonImmutable
    {
        $first = Billing::query()->where('status', Billing::STATUS_PAID)->min('paid_at');

        return $first === null ? null : CarbonImmutable::parse($first, 'UTC')->setTimezone(SalesReport::timezone());
    }

    /** The earliest visit, read as clinic clock time (stored without a timezone shift). */
    private static function firstVisitAt(): ?CarbonImmutable
    {
        $first = MedicalRecord::query()->min('visit_date');

        return $first === null ? null : CarbonImmutable::parse($first, 'UTC')->utc()->shiftTimezone(SalesReport::timezone());
    }
}
