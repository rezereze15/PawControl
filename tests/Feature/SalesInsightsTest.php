<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The Clinic insights tab of the clinic owner's Sales Reports. */
class SalesInsightsTest extends TestCase
{
    use RefreshDatabase;

    private int $reference = 7000;

    protected function setUp(): void
    {
        parent::setUp();
        // Friday, Nov 27, 2026 at noon in Manila (04:00 UTC). "This month" starts
        // Nov 1 at midnight in Manila, which is Oct 31, 16:00 UTC.
        $this->travelTo('2026-11-27 04:00:00');
    }

    private function user(string $role, string $name = 'Jamie', string $status = 'Active'): User
    {
        return User::factory()->create(['role' => $role, 'name' => $name, 'status' => $status]);
    }

    private function pet(string $name = 'Milo', string $species = 'Dog'): Pet
    {
        return Pet::create(['petName' => $name, 'species' => $species, 'breed' => 'Mixed', 'petOwnerID' => $this->user('customer')->id]);
    }

    /**
     * A visit booked at the clinic's clock time $visitAt (stored as it is). With
     * $completedAt (UTC) the vet completed it then; without, it is still Upcoming.
     */
    private function visit(Pet $pet, string $visitAt, ?string $completedAt = null, ?User $vet = null): MedicalRecord
    {
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => $visitAt,
            'reference_number' => (string) $this->reference++, 'status' => Appointment::STATUS_CONFIRMED,
            'user_id' => $pet->petOwnerID,
        ]);
        $record = MedicalRecord::forAcceptedAppointment($appointment, null);

        if ($completedAt !== null) {
            $record->forceFill([
                'status' => MedicalRecord::STATUS_COMPLETED,
                'completed_at' => $completedAt,
                'veterinarian_id' => $vet?->id,
            ])->save();
        }

        return $record;
    }

    /** The record's bill, paid at $paidAt (UTC): $desk at the clinic plus the online down payment. */
    private function paidBill(MedicalRecord $record, float $desk, string $paidAt, float $downPayment = 0): Billing
    {
        return Billing::create([
            'medical_record_id' => $record->id,
            'veterinarian_id' => $record->veterinarian_id,
            'issued_at' => $paidAt,
            'down_payment' => $downPayment,
            'status' => Billing::STATUS_PAID,
            'amount_paid' => $desk,
            'paid_at' => $paidAt,
        ]);
    }

    /** @return array<string, mixed> */
    private function insights(string $period = 'month'): array
    {
        return SalesReport::build($period)['insights'];
    }

    public function test_busy_hours_place_completed_visits_by_weekday_and_clock_time(): void
    {
        $pet = $this->pet();
        $this->visit($pet, '2026-11-23 10:00:00', '2026-11-23 03:00:00');   // Monday 10 AM
        $this->visit($pet, '2026-11-23 10:30:00', '2026-11-23 03:30:00');   // Monday 10 AM again
        $this->visit($pet, '2026-11-21 20:00:00', '2026-11-21 12:30:00');   // Saturday 8 PM walk-in
        // Sunday Nov 1 at 8 AM, completed 00:30 Manila time: inside the month.
        $this->visit($pet, '2026-11-01 08:00:00', '2026-10-31 16:30:00');
        // Not counted: not completed yet, and completed Oct 31 at 11 PM Manila time.
        $this->visit($pet, '2026-11-24 09:00:00');
        $this->visit($pet, '2026-10-31 09:00:00', '2026-10-31 15:00:00');

        $insights = $this->insights();

        $this->assertSame(4, $insights['visits']);
        // 9 AM – 5 PM, widened to the 8 AM and 8 PM visits.
        $this->assertSame(['8 AM', '9 AM', '10 AM', '11 AM', '12 PM', '1 PM', '2 PM', '3 PM', '4 PM', '5 PM', '6 PM', '7 PM', '8 PM'], $insights['busyHours']['hours']);

        $days = $insights['busyHours']['days'];
        $this->assertCount(7, $days);
        $this->assertSame(['label' => 'Monday', 'short' => 'Mon', 'counts' => [0, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]], $days[0]);
        $this->assertSame(array_fill(0, 13, 0), $days[1]['counts']);
        $this->assertSame(1, $days[5]['counts'][12]);   // Saturday, 8 PM
        $this->assertSame(1, $days[6]['counts'][0]);    // Sunday, 8 AM
        $this->assertSame(['label' => 'Monday, 10 AM', 'visits' => 2], $insights['busyHours']['busiest']);
    }

    public function test_vet_performance_counts_visits_and_the_money_collected_per_vet(): void
    {
        $ana = $this->user('veterinarian', 'Ana Santos');
        $ben = $this->user('veterinarian', 'Ben Reyes');
        $cy = $this->user('veterinarian', 'Cy Cruz', 'Inactive');
        $this->user('veterinarian', 'Dee Lim');                  // active, no visits: still listed
        $this->user('veterinarian', 'Eli Tan', 'Inactive');      // inactive, no visits: left out
        $this->user('clerk', 'Fay Go');                          // not a vet
        $pet = $this->pet();

        // Ana: 2 visits, ₱1,500 + ₱200 down payment and ₱1,000.
        $this->paidBill($this->visit($pet, '2026-11-10 10:00:00', '2026-11-10 03:00:00', $ana), 1500, '2026-11-10 04:00:00', 200);
        $this->paidBill($this->visit($pet, '2026-11-11 10:00:00', '2026-11-11 03:00:00', $ana), 1000, '2026-11-11 04:00:00');
        // Ben: 1 visit paid ₱3,000; his October bill belongs to last month.
        $this->paidBill($this->visit($pet, '2026-11-12 10:00:00', '2026-11-12 03:00:00', $ben), 3000, '2026-11-12 04:00:00');
        $this->paidBill($this->visit($pet, '2026-10-12 10:00:00', '2026-10-12 03:00:00', $ben), 9000, '2026-10-12 04:00:00');
        // Cy: 1 visit, bill not paid yet.
        Billing::create(['medical_record_id' => $this->visit($pet, '2026-11-13 10:00:00', '2026-11-13 03:00:00', $cy)->id, 'veterinarian_id' => $cy->id, 'issued_at' => '2026-11-13 04:00:00']);

        $vets = collect($this->insights()['vets'])->map(fn (array $vet) => [$vet['name'], $vet['visits'], $vet['revenue'], $vet['averageBill']])->all();

        $this->assertSame([
            ['Ben Reyes', 1, 3000.0, 3000.0],
            ['Ana Santos', 2, 2700.0, 1350.0],
            ['Cy Cruz', 1, 0.0, 0.0],
            ['Dee Lim', 0, 0.0, 0.0],
        ], $vets);
    }

    public function test_species_are_counted_per_visit_in_one_spelling_with_the_rest_as_other_animals(): void
    {
        // An older row saved in capitals: still counted as "Dog".
        $oldDog = Pet::find(DB::table('pets')->insertGetId([
            'petName' => 'Rex', 'species' => 'DOG', 'breed' => 'Aspin', 'petOwnerID' => $this->user('customer')->id,
        ], 'petID'));
        $dog = $this->pet('Milo', 'Dog');

        $visits = [$oldDog, $dog, $dog, $this->pet('Luna', 'Cat'), $this->pet('Mimi', 'Cat'),
            $this->pet('Kiwi', 'Bird'), $this->pet('Hammy', 'Hamster'), $this->pet('Bun', 'Rabbit'), $this->pet('Shelly', 'Turtle')];
        foreach ($visits as $i => $pet) {
            $this->visit($pet, '2026-11-'.(10 + $i).' 10:00:00', '2026-11-'.(10 + $i).' 03:00:00');
        }

        // 6 species: the top 4 by name on a tie, then Rabbit + Turtle as "Other animals".
        $this->assertSame([
            ['name' => 'Dog', 'visits' => 3],
            ['name' => 'Cat', 'visits' => 2],
            ['name' => 'Bird', 'visits' => 1],
            ['name' => 'Hamster', 'visits' => 1],
            ['name' => 'Other animals', 'visits' => 2],
        ], $this->insights()['species']);
    }

    public function test_new_and_returning_patients_are_counted_per_pet(): void
    {
        $milo = $this->pet('Milo');
        $this->visit($milo, '2026-10-10 10:00:00', '2026-10-10 03:00:00');   // seen in October
        $this->visit($milo, '2026-11-20 10:00:00', '2026-11-20 03:00:00');   // returning

        $luna = $this->pet('Luna');                                           // twice this month: new, counted once
        $this->visit($luna, '2026-11-05 10:00:00', '2026-11-05 03:00:00');
        $this->visit($luna, '2026-11-20 11:00:00', '2026-11-20 04:00:00');

        $coco = $this->pet('Coco');                                           // October visit never completed: new
        $this->visit($coco, '2026-10-15 10:00:00');
        $this->visit($coco, '2026-11-21 10:00:00', '2026-11-21 03:00:00');

        $this->visit($this->pet('Max'), '2026-11-22 10:00:00', '2026-11-22 03:00:00');   // new

        $this->assertSame(['pets' => 4, 'new' => 3, 'returning' => 1], $this->insights()['patients']);
    }

    public function test_an_empty_clinic_has_no_insights_yet(): void
    {
        $insights = $this->insights();

        $this->assertSame(0, $insights['visits']);
        $this->assertSame(['9 AM', '10 AM', '11 AM', '12 PM', '1 PM', '2 PM', '3 PM', '4 PM', '5 PM'], $insights['busyHours']['hours']);
        $this->assertSame(array_fill(0, 9, 0), $insights['busyHours']['days'][0]['counts']);
        $this->assertNull($insights['busyHours']['busiest']);
        $this->assertSame([], $insights['vets']);
        $this->assertSame([], $insights['species']);
        $this->assertSame(['pets' => 0, 'new' => 0, 'returning' => 0], $insights['patients']);
    }

    public function test_insights_follow_the_period_buttons(): void
    {
        // Monday Nov 2: inside this month, before this week (which starts Monday Nov 23).
        $this->visit($this->pet(), '2026-11-02 10:00:00', '2026-11-02 03:00:00');
        $owner = $this->user('owner');

        $this->actingAs($owner)->getInertiaProps(route('dashboard.role', 'owner').'?period=month', ['salesReport'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('salesReport.insights.visits', 1)
                ->where('salesReport.insights.species.0.name', 'Dog')
            );

        $this->actingAs($owner)->getInertiaProps(route('dashboard.role', 'owner').'?period=week', ['salesReport'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('salesReport.insights.visits', 0)
                ->where('salesReport.insights.species', [])
            );
    }
}
