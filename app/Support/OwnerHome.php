<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAmendment;
use App\Models\MedicalSupply;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The clinic owner's Home page: how the clinic is doing today, in one prop.
 *
 * Money uses the Sales Reports rules (it calls SalesReport), so Home and Sales Reports
 * always show the same numbers: a bill counts on the day the clerk marked it Paid,
 * in clinic time. Visits use the medical record statuses (Upcoming, Selected,
 * Ongoing, Completed), the same words as every other screen.
 *
 * Two kinds of time, as in SalesReport:
 *  - paid_at and reviewed_at are real moments saved in UTC,
 *  - visit_date is the clinic's clock time, saved without a zone.
 */
final class OwnerHome
{
    /** Days in the "Money collected" chart, today included. */
    public const CHART_DAYS = 14;

    /** Visits listed under "Today at the clinic" (the tiles count all of today). */
    public const TODAY_LIST = 5;

    /** Services in "Top services this month". */
    public const TOP_SERVICES = 5;

    /** Names given as examples in a "Needs your attention" line. */
    public const EXAMPLES = 3;

    /** The visit list shows visits still in progress first, finished ones last. */
    private const LIST_ORDER = [
        MedicalRecord::STATUS_ONGOING,
        MedicalRecord::STATUS_SELECTED,
        MedicalRecord::STATUS_UPCOMING,
        MedicalRecord::STATUS_COMPLETED,
    ];

    /** A vet's own records are never Upcoming: selecting one makes it Selected. */
    private const VET_STATUSES = [
        MedicalRecord::STATUS_SELECTED,
        MedicalRecord::STATUS_ONGOING,
        MedicalRecord::STATUS_COMPLETED,
    ];

    /** @return array<string, mixed> */
    public static function build(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now())->setTimezone(SalesReport::timezone());
        $today = $now->startOfDay();
        $chartStart = $today->subDays(self::CHART_DAYS - 1);
        [$monthStart, $earlierStart, $earlierEnd] = SalesReport::range('month', $now);

        // One query for the bills paid this month and on the chart's days (from the earlier of the two).
        $paid = SalesReport::paidBills($monthStart->min($chartStart), $now);
        $paidToday = self::paidSince($paid, $today);
        $paidThisMonth = self::paidSince($paid, $monthStart);
        $month = SalesReport::totals($paidThisMonth);
        $earlier = SalesReport::totals(SalesReport::paidBills($earlierStart, $earlierEnd));

        $visits = self::todaysRecords($today);

        return [
            'today' => $now->toDateString(),
            'updatedAt' => $now->format('g:i A'),

            // "Needs your attention"
            'corrections' => self::pendingCorrections(),
            'lowSupplies' => self::lowSupplies(),
            'unpaid' => SalesReport::unpaid($now),

            // The money figures
            'collectedToday' => SalesReport::totals($paidToday),
            'month' => [
                ...$month,
                // Percent change vs the same days of last month (Dec 1 – 6 vs Nov 1 – 6); null = nothing to compare.
                'change' => SalesReport::percentChange($month['revenue'], $earlier['revenue']),
                'rangeLabel' => SalesReport::rangeLabel($monthStart, $now),
                'compareLabel' => SalesReport::rangeLabel($earlierStart, $earlierEnd),
            ],
            'chart' => self::chart($paid, $chartStart),

            // "Today at the clinic"
            'visits' => [
                'total' => $visits->count(),
                'byStatus' => self::countByStatus($visits, MedicalRecord::STATUSES),
                'list' => self::visitList($visits),
            ],

            'topServices' => array_slice(SalesReport::serviceRevenue($paidThisMonth), 0, self::TOP_SERVICES),
            'team' => self::team($visits, $paidToday, $today, $now),
            'latestPayments' => SalesReport::latestPayments(),
        ];
    }

    /**
     * The bills paid from $from on. They are already loaded, so this needs no query.
     *
     * @param  Collection<int, Billing>  $paid
     * @return Collection<int, Billing>
     */
    private static function paidSince(Collection $paid, CarbonImmutable $from): Collection
    {
        // Carbon compares real moments, so a UTC paid_at and a clinic-time $from compare correctly.
        return $paid->filter(fn (Billing $billing) => $billing->paid_at->gte($from))->values();
    }

    /**
     * Money collected per clinic day, oldest first and today last. A day with no payment is 0.
     *
     * @param  Collection<int, Billing>  $paid
     * @return list<array{date: string, label: string, amount: float}>
     */
    private static function chart(Collection $paid, CarbonImmutable $start): array
    {
        $byDay = $paid
            ->groupBy(fn (Billing $billing) => $billing->paid_at->toImmutable()->setTimezone(SalesReport::timezone())->toDateString())
            ->map(fn (Collection $bills) => SalesReport::totals($bills)['revenue']);

        $days = [];
        for ($i = 0; $i < self::CHART_DAYS; $i++) {
            $day = $start->addDays($i);
            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D, M j'),
                'amount' => $byDay[$day->toDateString()] ?? 0.0,
            ];
        }

        return $days;
    }

    /**
     * Today's medical records (one per accepted visit), by booked time. visit_date is clinic
     * clock time, so it is compared with the clinic's date as text, as on the vet's Home.
     *
     * @return Collection<int, MedicalRecord>
     */
    private static function todaysRecords(CarbonImmutable $today): Collection
    {
        return MedicalRecord::query()
            ->with(['pet', 'veterinarian:id,name'])
            ->where('visit_date', '>=', $today->toDateString().' 00:00:00')
            ->where('visit_date', '<', $today->addDay()->toDateString().' 00:00:00')
            ->orderBy('visit_date')
            ->orderBy('id')
            ->get(['id', 'pet_id', 'visit_date', 'service_type', 'status', 'veterinarian_id']);
    }

    /**
     * How many records are in each status: every status given is listed (0 when none), in that order.
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @param  list<string>  $statuses
     * @return array<string, int>
     */
    private static function countByStatus(Collection $records, array $statuses): array
    {
        $counts = $records->countBy(fn (MedicalRecord $record) => $record->status);

        return array_combine($statuses, array_map(fn (string $status) => $counts[$status] ?? 0, $statuses));
    }

    /**
     * The first few of today's visits for the list: Ongoing, then Selected, then Upcoming,
     * then Completed.
     *
     * @param  Collection<int, MedicalRecord>  $records
     * @return list<array<string, mixed>>
     */
    private static function visitList(Collection $records): array
    {
        $rank = array_flip(self::LIST_ORDER);

        return $records
            // PHP's sort is stable, so each status keeps the booked-time order from the query.
            ->sortBy(fn (MedicalRecord $record) => $rank[$record->status] ?? count($rank))
            ->take(self::TODAY_LIST)
            ->map(fn (MedicalRecord $record) => [
                'id' => $record->id,
                'pet' => $record->pet?->petName ?? 'Unknown pet',
                'breed' => $record->pet?->breed ?: $record->pet?->species,
                'service' => $record->service_type ?: 'Appointment',
                'time' => $record->visit_date->format('g:i A'),
                'status' => $record->status,
                'veterinarian' => $record->veterinarian?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Corrections vets asked for on Completed records, still waiting for the owner's decision.
     *
     * @return array{count: int, pets: list<string>, requestedBy: list<string>}
     */
    private static function pendingCorrections(): array
    {
        $pending = MedicalRecordAmendment::query()
            ->with(['requester:id,name', 'medicalRecord:id,pet_id', 'medicalRecord.pet'])
            ->where('status', MedicalRecordAmendment::STATUS_PENDING)
            // Waiting longest first.
            ->oldest()
            ->oldest('id')
            ->get(['id', 'medical_record_id', 'requested_by', 'created_at']);

        return [
            'count' => $pending->count(),
            'pets' => self::examples($pending->map(fn (MedicalRecordAmendment $amendment) => $amendment->medicalRecord?->pet?->petName)),
            'requestedBy' => self::examples($pending->map(fn (MedicalRecordAmendment $amendment) => $amendment->requester?->name)),
        ];
    }

    /**
     * Supplies at or below their reorder level (same rule as the Medical Supplies module),
     * lowest stock first.
     *
     * @return array{count: int, items: list<array{name: string, inStock: int, unit: string}>}
     */
    private static function lowSupplies(): array
    {
        $low = MedicalSupply::query()
            ->select(['id', 'name', 'unit_of_measure'])
            ->withStock()
            ->lowStock()
            ->orderBy('stock_quantity')
            ->orderBy('name')
            ->get();

        return [
            'count' => $low->count(),
            'items' => $low->take(self::EXAMPLES)
                ->map(fn (MedicalSupply $supply) => [
                    'name' => $supply->name,
                    'inStock' => (int) $supply->stock_quantity,
                    'unit' => $supply->unit_of_measure,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Active vets (first) and clerks, with what each did today. Same sources as Staff Activity:
     *  - a vet: today's visits they selected, by record status,
     *  - a clerk: bills they marked Paid today, and bookings they accepted or rejected today.
     *
     * @param  Collection<int, MedicalRecord>  $visits  today's records
     * @param  Collection<int, Billing>  $paidToday
     * @return list<array<string, mixed>>
     */
    private static function team(Collection $visits, Collection $paidToday, CarbonImmutable $today, CarbonImmutable $now): array
    {
        $vetRecords = $visits->whereNotNull('veterinarian_id')->groupBy('veterinarian_id');
        $payments = $paidToday->countBy(fn (Billing $billing) => $billing->paid_by);
        $reviews = Appointment::query()
            ->whereNotNull('reviewed_by')
            ->whereBetween('reviewed_at', [$today->utc(), $now->utc()])
            ->selectRaw('reviewed_by, COUNT(*) AS total')
            ->groupBy('reviewed_by')
            ->pluck('total', 'reviewed_by');

        return User::query()
            ->whereIn('roleID', [Role::idFor(Role::VETERINARIAN), Role::idFor(Role::CLERK)])
            ->where('status', User::STATUS_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name', 'roleID', 'profile_photo_path', 'avatar'])
            // Vets first, then clerks. The sort is stable, so each group stays A-Z.
            ->sortBy(fn (User $user) => $user->role === Role::VETERINARIAN ? 0 : 1)
            ->map(function (User $user) use ($vetRecords, $payments, $reviews) {
                $isVet = $user->role === Role::VETERINARIAN;

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role,
                    'photoUrl' => $user->profilePhotoUrl(),
                    // Vets only (null for clerks).
                    'visits' => $isVet ? self::countByStatus($vetRecords->get($user->id, collect()), self::VET_STATUSES) : null,
                    // Clerks only (null for vets).
                    'payments' => $isVet ? null : (int) ($payments[$user->id] ?? 0),
                    'reviews' => $isVet ? null : (int) ($reviews[$user->id] ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The first few different names, skipping missing ones.
     *
     * @param  Collection<int, string|null>  $names
     * @return list<string>
     */
    private static function examples(Collection $names): array
    {
        return $names->filter()->unique()->take(self::EXAMPLES)->values()->all();
    }
}
