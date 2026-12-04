<?php

namespace App\Support;

use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Clinic insights tab of the clinic owner's Sales Reports, for one period: when the
 * clinic is busiest, how each vet did, which animals come in, and how many pets came back.
 *
 * A visit is a record the vets completed in the period: the same visits the Services tab
 * counts, so the totals match across tabs.
 *
 * Times: completed_at is a real moment (UTC), so the clinic-time range is converted before
 * the query. visit_date is the clinic's clock time as booked, read as it is.
 */
final class SalesInsights
{
    /** Booking hours (StoreAppointmentRequest): the heatmap always shows 9 AM – 5 PM. */
    public const FIRST_HOUR = 9;

    public const LAST_HOUR = 17;

    /** Species listed by name; with more, the rest are added up as "Other animals". */
    public const SPECIES_LISTED = 4;

    public const OTHER_SPECIES = 'Other animals';

    private const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /**
     * @param  Collection<int, Billing>  $paid  the bills paid in the period
     * @return array<string, mixed>
     */
    public static function build(CarbonImmutable $from, CarbonImmutable $to, Collection $paid): array
    {
        $records = MedicalRecord::query()
            ->with('pet:petID,species')
            ->where('status', MedicalRecord::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$from->utc(), $to->utc()])
            ->get(['id', 'pet_id', 'veterinarian_id', 'visit_date']);

        return [
            'visits' => $records->count(),
            'busyHours' => self::busyHours($records),
            'vets' => self::vets($records, $paid),
            'species' => self::species($records),
            'patients' => self::patients($records, $from),
        ];
    }

    /**
     * Visits per weekday and hour (a heatmap). Columns run from 9 AM to 5 PM, wider only
     * when an emergency walk-in came outside those hours.
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @return array{hours: list<string>, days: list<array{label: string, short: string, counts: list<int>}>, busiest: array{label: string, visits: int}|null}
     */
    private static function busyHours(Collection $records): array
    {
        $seen = $records->map(fn (MedicalRecord $record) => $record->visit_date->hour);
        $first = min(self::FIRST_HOUR, $seen->min() ?? self::FIRST_HOUR);
        $last = max(self::LAST_HOUR, $seen->max() ?? self::LAST_HOUR);
        $counts = array_fill(1, 7, array_fill($first, $last - $first + 1, 0));

        foreach ($records as $record) {
            $counts[$record->visit_date->dayOfWeekIso][$record->visit_date->hour]++;
        }

        // The highest count; on a tie, the earliest day of the week, then the earliest hour.
        $busiest = null;
        foreach ($counts as $day => $hours) {
            foreach ($hours as $hour => $visits) {
                if ($visits > ($busiest['visits'] ?? 0)) {
                    $busiest = ['label' => self::DAYS[$day].', '.self::hourLabel($hour), 'visits' => $visits];
                }
            }
        }

        return [
            'hours' => array_map(self::hourLabel(...), range($first, $last)),
            'days' => array_map(fn (int $day) => [
                'label' => self::DAYS[$day],
                'short' => substr(self::DAYS[$day], 0, 3),
                'counts' => array_values($counts[$day]),
            ], array_keys(self::DAYS)),
            'busiest' => $busiest,
        ];
    }

    /** 9 → "9 AM", 12 → "12 PM", 20 → "8 PM". */
    private static function hourLabel(int $hour): string
    {
        return CarbonImmutable::createFromTime($hour)->format('g A');
    }

    /**
     * Each vet's completed visits, and the money collected on the bills they attended
     * (counted the same way as Revenue). Every active vet is listed, even with no visits;
     * an inactive vet only when they had visits or bills in the period.
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @param  Collection<int, Billing>  $paid
     * @return list<array{id: int, name: string, visits: int, revenue: float, averageBill: float}>
     */
    private static function vets(Collection $records, Collection $paid): array
    {
        $visits = $records->whereNotNull('veterinarian_id')->countBy('veterinarian_id');
        $bills = $paid->whereNotNull('veterinarian_id')->groupBy('veterinarian_id');

        $ids = User::query()
            ->where('roleID', Role::idFor(Role::VETERINARIAN))
            ->where('status', User::STATUS_ACTIVE)
            ->pluck('id')
            ->merge($visits->keys())
            ->merge($bills->keys())
            ->unique();

        return User::query()
            ->whereIn('id', $ids)
            ->get(['id', 'name'])
            ->map(function (User $vet) use ($visits, $bills) {
                $own = $bills->get($vet->id, collect());
                $revenue = round((float) $own->sum(fn (Billing $billing) => SalesReport::amountCollected($billing)), 2);

                return [
                    'id' => $vet->id,
                    'name' => $vet->name,
                    'visits' => (int) $visits->get($vet->id, 0),
                    'revenue' => $revenue,
                    'averageBill' => $own->isEmpty() ? 0.0 : round($revenue / $own->count(), 2),
                ];
            })
            ->sortBy([['revenue', 'desc'], ['visits', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Visits per species ("dog" and "Dog" are one, see Pet::species), most first. With
     * more than SPECIES_LISTED + 1 species, the rest are added up as "Other animals".
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @return list<array{name: string, visits: int}>
     */
    private static function species(Collection $records): array
    {
        $ranked = $records
            ->countBy(fn (MedicalRecord $record) => $record->pet?->species ?: 'Not recorded')
            ->map(fn (int $visits, int|string $name) => ['name' => (string) $name, 'visits' => $visits])
            ->sortBy([['visits', 'desc'], ['name', 'asc']])
            ->values();

        if ($ranked->count() <= self::SPECIES_LISTED + 1) {
            return $ranked->all();
        }

        return [
            ...$ranked->take(self::SPECIES_LISTED)->all(),
            ['name' => self::OTHER_SPECIES, 'visits' => $ranked->skip(self::SPECIES_LISTED)->sum('visits')],
        ];
    }

    /**
     * The pets seen in the period, split into new (first completed visit) and returning
     * (a completed visit before the period started). A pet seen twice counts once.
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @return array{pets: int, new: int, returning: int}
     */
    private static function patients(Collection $records, CarbonImmutable $from): array
    {
        $pets = $records->pluck('pet_id')->unique()->values();

        $returning = $pets->isEmpty() ? 0 : MedicalRecord::query()
            ->where('status', MedicalRecord::STATUS_COMPLETED)
            ->whereIn('pet_id', $pets)
            ->where('completed_at', '<', $from->utc())
            ->distinct()
            ->count('pet_id');

        return ['pets' => $pets->count(), 'new' => $pets->count() - $returning, 'returning' => $returning];
    }
}
