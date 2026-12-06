<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAmendment;
use App\Models\MedicalSupply;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The clinic owner's Home: today's picture of the clinic, from the real data, in clinic time. */
class OwnerHomeTest extends TestCase
{
    use RefreshDatabase;

    private int $reference = 7000;

    protected function setUp(): void
    {
        parent::setUp();
        // Sunday, Dec 6, 2026 at 9:41 AM in Manila (01:41 UTC).
        $this->travelTo('2026-12-06 01:41:00');
    }

    private function user(string $role, ?string $name = null, string $status = 'Active'): User
    {
        return User::factory()->create(['role' => $role, 'status' => $status, ...($name === null ? [] : ['name' => $name])]);
    }

    /** A pet's medical record for a visit booked at $visitAt (clinic clock time). */
    private function record(string $petName = 'Milo', string $visitAt = '2026-12-01 10:00:00', string $serviceType = 'Consultation'): MedicalRecord
    {
        $owner = $this->user('customer');
        $pet = Pet::create(['petName' => $petName, 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => $serviceType, 'notes' => 'Check-up', 'app_date_time' => $visitAt,
            'reference_number' => (string) $this->reference++, 'status' => Appointment::STATUS_CONFIRMED,
            'user_id' => $owner->id,
        ]);

        return MedicalRecord::forAcceptedAppointment($appointment, null);
    }

    /** A visit at $visitAt (clinic clock time), moved to $status by $vet. */
    private function visit(string $petName, string $visitAt, string $status, ?User $vet = null, string $serviceType = 'Consultation'): MedicalRecord
    {
        $record = $this->record($petName, $visitAt, $serviceType);

        if ($status !== MedicalRecord::STATUS_UPCOMING) {
            $record->forceFill(['status' => $status, 'veterinarian_id' => $vet?->id])->save();
        }

        return $record;
    }

    /**
     * A bill with the given lines [description, qty, unit price]. With $paidAt (UTC) it
     * is paid for its total by $paidBy, like the clerk's "Mark as Paid".
     *
     * @param  list<array{0: string, 1: int, 2: float|int}>  $lines
     */
    private function bill(array $lines, ?string $paidAt = null, float $discount = 0, string $issuedAt = '2026-12-01 02:00:00', ?User $paidBy = null, string $petName = 'Milo'): Billing
    {
        $subtotal = array_sum(array_map(fn (array $line) => $line[1] * $line[2], $lines));

        $billing = Billing::create([
            'medical_record_id' => $this->record($petName)->id,
            'discount' => $discount,
            'issued_at' => $issuedAt,
            ...($paidAt === null ? [] : [
                'status' => Billing::STATUS_PAID,
                'amount_paid' => $subtotal - $discount,
                'paid_at' => $paidAt,
                'paid_by' => $paidBy?->id,
            ]),
        ]);

        foreach ($lines as [$description, $quantity, $price]) {
            $billing->items()->create(['description' => $description, 'quantity' => $quantity, 'unit_price' => $price]);
        }

        return $billing;
    }

    /** A correction $vet asked for on $record. */
    private function correction(MedicalRecord $record, User $vet, string $status = MedicalRecordAmendment::STATUS_PENDING): MedicalRecordAmendment
    {
        return $record->amendments()->create([
            'field' => 'diagnosis', 'old_value' => 'Old text', 'new_value' => 'Corrected text',
            'reason' => 'Typo in the diagnosis.', 'requested_by' => $vet->id, 'status' => $status,
        ]);
    }

    /** A booking $clerk accepted at $reviewedAt (UTC). */
    private function reviewed(User $clerk, string $reviewedAt): void
    {
        $this->record()->appointment->forceFill(['reviewed_by' => $clerk->id, 'reviewed_at' => $reviewedAt])->save();
    }

    /** Only the Home prop: the same request as Home's 30-second refresh. */
    private function ownerHome(): TestResponse
    {
        return $this->actingAs($this->user('owner'))->getInertiaProps(route('dashboard.role', 'owner'), ['ownerHome']);
    }

    public function test_money_today_and_this_month_use_paid_bills_in_clinic_time(): void
    {
        // Today in Manila: 9:00 AM, and 12:30 AM (16:30 UTC the day before).
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-12-06 01:00:00');
        $this->bill([['Consultation', 1, 200]], paidAt: '2026-12-05 16:30:00');
        // 11:30 PM yesterday in Manila: this month, but not today.
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-12-05 15:30:00');
        // Nov 3: inside the same days of last month (Nov 1 – 6), to compare with.
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-11-03 02:00:00');
        // Nov 20: last month but after Nov 6, and before the chart's 14 days: counted nowhere.
        $this->bill([['Consultation', 1, 9999]], paidAt: '2026-11-20 02:00:00');
        // Not paid yet: not money collected.
        $this->bill([['Consultation', 1, 777]]);

        $this->ownerHome()
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ownerHome.today', '2026-12-06')
                ->where('ownerHome.updatedAt', '9:41 AM')
                ->where('ownerHome.collectedToday.revenue', 1200)
                ->where('ownerHome.collectedToday.bills', 2)
                ->where('ownerHome.month.revenue', 1700)
                ->where('ownerHome.month.bills', 3)
                ->where('ownerHome.month.change', 70)   // 1,700 vs 1,000
                ->where('ownerHome.month.rangeLabel', 'Dec 1 – 6, 2026')
                ->where('ownerHome.month.compareLabel', 'Nov 1 – 6, 2026')
            );
    }

    public function test_home_and_sales_reports_show_the_same_month(): void
    {
        $this->bill([['Consultation', 2, 300]], paidAt: '2026-12-02 02:00:00', discount: 50);
        $this->bill([['Consultation', 1, 450]], paidAt: '2026-12-05 16:30:00');
        $this->bill([['Consultation', 1, 900]], paidAt: '2026-11-04 02:00:00');
        $this->bill([['Consultation', 1, 250]], issuedAt: '2026-11-20 02:00:00');

        $this->actingAs($this->user('owner'))
            ->getInertiaProps(route('dashboard.role', 'owner'), ['ownerHome', 'salesReport'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('ownerHome.month.revenue', 1000)   // 600 − 50 + 450
                ->where('salesReport.totals.revenue', 1000)
                ->where('ownerHome.month.change', 11.1)    // 1,000 vs 900
                ->where('salesReport.change.revenue', 11.1)
                ->where('ownerHome.unpaid.amount', 250)
                ->where('salesReport.unpaid.amount', 250)
            );
    }

    public function test_the_chart_shows_the_last_14_clinic_days_ending_today(): void
    {
        // 1 AM on Nov 23 in Manila: the chart's first day.
        $this->bill([['Consultation', 1, 300]], paidAt: '2026-11-22 17:00:00');
        // 11 PM on Nov 22 in Manila: one day too early.
        $this->bill([['Consultation', 1, 9999]], paidAt: '2026-11-22 15:00:00');
        // Two bills today are added up.
        $this->bill([['Consultation', 1, 400]], paidAt: '2026-12-06 00:30:00');
        $this->bill([['Consultation', 1, 250]], paidAt: '2026-12-06 01:30:00');

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->has('ownerHome.chart', 14)
            ->where('ownerHome.chart.0', ['date' => '2026-11-23', 'label' => 'Mon, Nov 23', 'amount' => 300])
            ->where('ownerHome.chart.1.amount', 0)   // a day with no payment
            ->where('ownerHome.chart.13', ['date' => '2026-12-06', 'label' => 'Sun, Dec 6', 'amount' => 650])
        );
    }

    public function test_late_in_the_month_this_month_still_counts_the_days_before_the_chart(): void
    {
        // Sunday, Dec 20 at noon in Manila: the chart starts on Dec 7.
        $this->travelTo('2026-12-20 04:00:00');
        $this->bill([['Consultation', 1, 600]], paidAt: '2026-12-02 02:00:00');
        $this->bill([['Consultation', 1, 400]], paidAt: '2026-12-15 02:00:00');

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.month.revenue', 1000)
            ->where('ownerHome.chart.0.date', '2026-12-07')
            ->where('ownerHome.chart.8.amount', 400)   // Dec 15
        );
    }

    public function test_unpaid_bills_flag_the_ones_older_than_a_week_with_what_they_owe(): void
    {
        // 2 × 300 minus a 100 discount = 500, issued 16 days ago.
        $this->bill([['Consultation', 2, 300]], discount: 100, issuedAt: '2026-11-20 02:00:00');
        $this->bill([['Consultation', 1, 250]], issuedAt: '2026-12-04 02:00:00');
        $this->bill([['Consultation', 1, 999]], paidAt: '2026-12-05 02:00:00', issuedAt: '2026-11-01 02:00:00');

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.unpaid', ['amount' => 750, 'bills' => 2, 'olderThanWeek' => 1, 'olderThanWeekAmount' => 500])
        );
    }

    public function test_corrections_waiting_for_the_owner_are_counted_with_pet_and_vet_names(): void
    {
        $haerin = $this->user('veterinarian', 'Dr. Haerin');
        $reyes = $this->user('veterinarian', 'Dr. Reyes');
        $coco = $this->record('Coco');

        $this->correction($coco, $haerin);
        $this->correction($this->record('Max'), $haerin);
        // A second one on Coco: each name is listed once.
        $this->correction($coco, $reyes);
        // Already decided: not waiting any more.
        $this->correction($this->record('Bella'), $haerin, MedicalRecordAmendment::STATUS_APPROVED);
        $this->correction($this->record('Rocky'), $reyes, MedicalRecordAmendment::STATUS_REJECTED);

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.corrections', ['count' => 3, 'pets' => ['Coco', 'Max'], 'requestedBy' => ['Dr. Haerin', 'Dr. Reyes']])
        );
    }

    public function test_low_supplies_are_listed_lowest_stock_first(): void
    {
        // The migrations already add three low ones: Absorbable Suture 3-0 (3 pcs), Lactated
        // Ringer's (4 bags) and Rabies Vaccine (10 vials: AT its reorder level counts as low).
        MedicalSupply::create([
            'name' => 'Test Bandage', 'category' => 'Consumable', 'unit_of_measure' => 'roll',
            'stock_quantity' => 1, 'reorder_level' => 5, 'unit_price' => 30, 'is_active' => true,
        ]);
        // No longer used: never counted, even with no stock.
        MedicalSupply::create([
            'name' => 'Old Bandage', 'category' => 'Consumable', 'unit_of_measure' => 'roll',
            'stock_quantity' => 0, 'reorder_level' => 5, 'unit_price' => 30, 'is_active' => false,
        ]);

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.lowSupplies.count', 4)
            // Only the first few, as examples for the attention line.
            ->has('ownerHome.lowSupplies.items', 3)
            ->where('ownerHome.lowSupplies.items.0', ['name' => 'Test Bandage', 'inStock' => 1, 'unit' => 'roll'])
            ->where('ownerHome.lowSupplies.items.1.name', 'Absorbable Suture 3-0')
            ->where('ownerHome.lowSupplies.items.2.name', "Lactated Ringer's Solution 1L")
        );
    }

    public function test_today_at_the_clinic_counts_todays_records_by_status(): void
    {
        $haerin = $this->user('veterinarian', 'Dr. Haerin');
        $reyes = $this->user('veterinarian', 'Dr. Reyes');

        $this->visit('Choco', '2026-12-06 14:00:00', MedicalRecord::STATUS_UPCOMING);
        $this->visit('Luna', '2026-12-06 11:00:00', MedicalRecord::STATUS_SELECTED, $reyes);
        $milo = $this->visit('Milo', '2026-12-06 10:30:00', MedicalRecord::STATUS_ONGOING, $haerin, 'Check-up');
        $this->visit('Bella', '2026-12-06 09:00:00', MedicalRecord::STATUS_COMPLETED, $haerin);
        $this->visit('Rocky', '2026-12-06 08:00:00', MedicalRecord::STATUS_COMPLETED, $haerin);
        $this->visit('Kiko', '2026-12-06 07:00:00', MedicalRecord::STATUS_COMPLETED, $reyes);
        // 11 PM yesterday and 12:30 AM tomorrow (clinic clock): not today.
        $this->visit('Max', '2026-12-05 23:00:00', MedicalRecord::STATUS_COMPLETED, $haerin);
        $this->visit('Coco', '2026-12-07 00:30:00', MedicalRecord::STATUS_UPCOMING);

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.visits.total', 6)
            ->where('ownerHome.visits.byStatus', ['Upcoming' => 1, 'Selected' => 1, 'Ongoing' => 1, 'Completed' => 3])
            // Ongoing, Selected, Upcoming, then Completed; booked time inside each. Only the first 5.
            ->has('ownerHome.visits.list', 5)
            ->where('ownerHome.visits.list.0', [
                'id' => $milo->id, 'pet' => 'Milo', 'breed' => 'Aspin', 'service' => 'Check-up',
                'time' => '10:30 AM', 'status' => 'Ongoing', 'veterinarian' => 'Dr. Haerin',
            ])
            ->where('ownerHome.visits.list.1.pet', 'Luna')
            ->where('ownerHome.visits.list.2.pet', 'Choco')
            ->where('ownerHome.visits.list.2.veterinarian', null)   // no vet has picked it yet
            ->where('ownerHome.visits.list.3.pet', 'Kiko')
            ->where('ownerHome.visits.list.4.pet', 'Rocky')
        );
    }

    public function test_team_today_shows_what_each_vet_and_clerk_did_today(): void
    {
        $reyes = $this->user('veterinarian', 'Dr. Reyes');
        $haerin = $this->user('veterinarian', 'Dr. Haerin');
        $this->user('veterinarian', 'Dr. Gone', 'Inactive');   // inactive: not listed
        $maloi = $this->user('clerk', 'Maloi');
        $this->user('clerk', 'Ann');                            // nothing yet today: zeros

        $this->visit('Milo', '2026-12-06 10:30:00', MedicalRecord::STATUS_ONGOING, $haerin);
        $this->visit('Bella', '2026-12-06 09:00:00', MedicalRecord::STATUS_COMPLETED, $haerin);
        $this->visit('Rocky', '2026-12-06 08:00:00', MedicalRecord::STATUS_COMPLETED, $haerin);
        $this->visit('Luna', '2026-12-06 11:00:00', MedicalRecord::STATUS_SELECTED, $reyes);
        $this->visit('Max', '2026-12-05 15:00:00', MedicalRecord::STATUS_COMPLETED, $reyes);   // yesterday

        // Payments Maloi took: 9 AM and 12:30 AM today count; 11 PM yesterday does not.
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-12-06 01:00:00', paidBy: $maloi);
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-12-05 16:30:00', paidBy: $maloi);
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-12-05 15:00:00', paidBy: $maloi);
        // Bookings Maloi reviewed: three today, one yesterday at 11 PM.
        $this->reviewed($maloi, '2026-12-05 16:10:00');
        $this->reviewed($maloi, '2026-12-06 00:30:00');
        $this->reviewed($maloi, '2026-12-06 01:40:00');
        $this->reviewed($maloi, '2026-12-05 15:00:00');

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->has('ownerHome.team', 4)
            // Vets first, then clerks; A-Z inside each.
            ->where('ownerHome.team.0.name', 'Dr. Haerin')
            ->where('ownerHome.team.0.role', 'veterinarian')
            ->where('ownerHome.team.0.visits', ['Selected' => 0, 'Ongoing' => 1, 'Completed' => 2])
            ->where('ownerHome.team.0.payments', null)
            ->where('ownerHome.team.1.name', 'Dr. Reyes')
            ->where('ownerHome.team.1.visits', ['Selected' => 1, 'Ongoing' => 0, 'Completed' => 0])
            ->where('ownerHome.team.2.name', 'Ann')
            ->where('ownerHome.team.2.role', 'clerk')
            ->where('ownerHome.team.2.payments', 0)
            ->where('ownerHome.team.2.reviews', 0)
            ->where('ownerHome.team.3.name', 'Maloi')
            ->where('ownerHome.team.3.visits', null)
            ->where('ownerHome.team.3.payments', 2)
            ->where('ownerHome.team.3.reviews', 3)
        );
    }

    public function test_top_services_this_month_and_the_latest_payments(): void
    {
        foreach (range(1, 6) as $i) {
            Service::create(['name' => "Service {$i}", 'price' => 100 * $i, 'is_active' => true]);
        }
        // Today at 9:00 AM in Manila: one line of each service.
        $this->bill(array_map(fn (int $i) => ["Service {$i}", 1, 100 * $i], range(1, 6)), paidAt: '2026-12-06 01:00:00', petName: 'Bantay');
        // Paid last month: not part of this month's top services.
        $this->bill([['Service 1', 1, 9999]], paidAt: '2026-11-20 02:00:00');

        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            // The top 5 only: Service 1 (the smallest this month) is left out.
            ->has('ownerHome.topServices', 5)
            ->where('ownerHome.topServices.0', ['name' => 'Service 6', 'amount' => 600])
            ->where('ownerHome.topServices.4', ['name' => 'Service 2', 'amount' => 200])
            // Latest payments, whatever the month, newest first.
            ->has('ownerHome.latestPayments', 2)
            ->where('ownerHome.latestPayments.0.pet', 'Bantay')
            ->where('ownerHome.latestPayments.0.amount', 2100)
            ->where('ownerHome.latestPayments.0.paidAt', '2026-12-06T09:00:00')
        );
    }

    public function test_an_empty_clinic_gets_zeros(): void
    {
        $this->ownerHome()->assertInertia(fn (Assert $page) => $page
            ->where('ownerHome.collectedToday', ['revenue' => 0, 'bills' => 0, 'averageBill' => 0])
            ->where('ownerHome.month.revenue', 0)
            ->where('ownerHome.month.change', null)   // nothing to compare with
            ->where('ownerHome.unpaid.amount', 0)
            ->where('ownerHome.corrections', ['count' => 0, 'pets' => [], 'requestedBy' => []])
            ->has('ownerHome.chart', 14)
            ->where('ownerHome.chart.13.amount', 0)
            ->where('ownerHome.visits', [
                'total' => 0,
                'byStatus' => ['Upcoming' => 0, 'Selected' => 0, 'Ongoing' => 0, 'Completed' => 0],
                'list' => [],
            ])
            ->where('ownerHome.topServices', [])
            ->where('ownerHome.team', [])
            ->where('ownerHome.latestPayments', [])
        );
    }

    public function test_home_comes_with_the_page_and_its_refresh_reloads_only_home(): void
    {
        $this->bill([['Consultation', 1, 800]], paidAt: '2026-12-06 01:00:00');

        $this->actingAs($this->user('owner'))
            ->get(route('dashboard.role', 'owner'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Not deferred: Home is the first thing the owner sees.
                ->where('ownerHome.collectedToday.revenue', 800)
                ->reloadOnly('ownerHome', fn (Assert $reload) => $reload
                    ->where('ownerHome.collectedToday.revenue', 800)
                    ->missing('petRecords')
                    ->missing('recordAmendments')
                )
            );
    }

    public function test_only_the_clinic_owner_gets_home_numbers(): void
    {
        foreach (['clerk', 'veterinarian', 'admin', 'customer'] as $role) {
            $this->actingAs($this->user($role))
                ->get(route('dashboard.role', $role))
                ->assertInertia(fn (Assert $page) => $page->missing('ownerHome'));
        }
    }
}
