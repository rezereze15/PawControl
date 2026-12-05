<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The Forecasts tab of the clinic owner's Sales Reports, and the Overview's dashed line. */
class SalesForecastTest extends TestCase
{
    use RefreshDatabase;

    private int $reference = 5000;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday, Apr 14, 2027 at noon in Manila (04:00 UTC).
        $this->travelTo('2027-04-14 04:00:00');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active']);
    }

    /** A visit at the clinic's clock time $visitAt (stored as it is, like real bookings). */
    private function visit(string $visitAt): MedicalRecord
    {
        $owner = $this->user('customer');
        $pet = Pet::create(['petName' => 'Milo', 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => $visitAt,
            'reference_number' => (string) $this->reference++, 'status' => Appointment::STATUS_CONFIRMED,
            'user_id' => $owner->id,
        ]);

        return MedicalRecord::forAcceptedAppointment($appointment, null);
    }

    /** A bill paid at $paidAt (UTC) for $amount. */
    private function paid(float $amount, string $paidAt): Billing
    {
        $billing = Billing::create([
            'medical_record_id' => $this->visit('2026-11-02 10:00:00')->id,
            'issued_at' => $paidAt,
            'status' => Billing::STATUS_PAID,
            'amount_paid' => $amount,
            'paid_at' => $paidAt,
        ]);
        $billing->items()->create(['description' => 'Consultation', 'quantity' => 1, 'unit_price' => $amount]);

        return $billing;
    }

    private function supply(string $name, int $stock, string $unit = 'pcs'): MedicalSupply
    {
        return MedicalSupply::create([
            'name' => $name, 'category' => 'Consumable', 'unit_of_measure' => $unit,
            'stock_quantity' => $stock, 'reorder_level' => 5, 'unit_price' => 10, 'is_active' => true,
        ]);
    }

    private function ownerDashboard(string $query = '')
    {
        // The sales report is deferred: load it the way the page does after the first paint.
        return $this->actingAs($this->user('owner'))->getInertiaProps(route('dashboard.role', 'owner').$query, ['petRecords', 'recordAmendments', 'salesReport', 'staffActivity']);
    }

    public function test_the_revenue_forecast_waits_for_three_full_months(): void
    {
        $this->travelTo('2027-02-10 04:00:00');
        // November is the first (partial) month; December and January are full: 2 of 3.
        $this->paid(5000, '2026-11-20 02:00:00');
        $this->paid(100000, '2026-12-10 02:00:00');
        $this->paid(110000, '2027-01-10 02:00:00');

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.revenue.ready', false)
            ->where('salesReport.forecast.revenue.monthsSoFar', 2)
            ->where('salesReport.forecast.revenue.readyOn', 'March 2027')
        );
    }

    public function test_the_revenue_forecast_follows_the_trend_line(): void
    {
        $this->paid(5000, '2026-11-20 02:00:00');     // first month, partial: left out
        $this->paid(100000, '2026-12-10 02:00:00');
        $this->paid(110000, '2027-01-10 02:00:00');
        $this->paid(120000, '2027-02-10 02:00:00');
        $this->paid(130000, '2027-03-10 02:00:00');
        $this->paid(40000, '2027-04-05 02:00:00');    // April so far

        // A perfect straight line (+10,000 a month): April 140,000, May 150,000, and the
        // range falls back to the ±10% minimum.
        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.revenue.ready', true)
            ->where('salesReport.forecast.revenue.monthsUsed', 4)
            ->has('salesReport.forecast.revenue.points', 6)
            ->where('salesReport.forecast.revenue.points.0.short', 'Dec')
            ->where('salesReport.forecast.revenue.points.3.actual', 130000)
            ->where('salesReport.forecast.revenue.points.3.forecast', 130000)   // the dashed line starts here
            ->where('salesReport.forecast.revenue.points.4.actual', null)
            ->where('salesReport.forecast.revenue.points.4.forecast', 140000)
            ->where('salesReport.forecast.revenue.points.4.soFar', 40000)
            ->where('salesReport.forecast.revenue.points.4.range', [126000, 154000])
            ->where('salesReport.forecast.revenue.nextMonth', [
                'label' => 'May 2027', 'forecast' => 150000, 'low' => 135000, 'high' => 165000,
            ])
        );
    }

    public function test_expected_visits_average_each_weekday_in_clinic_clock_time(): void
    {
        // First visit Mar 1 (its week is partial); full weeks Mar 8 – Apr 5: 5 weeks used.
        $this->visit('2027-03-01 10:00:00');
        foreach (['03-08', '03-15', '03-22', '03-29', '04-05'] as $monday) {
            $this->visit("2027-{$monday} 10:00:00");
            $this->visit("2027-{$monday} 15:00:00");
        }
        // 11:30 PM on Monday Apr 5 stays a Monday visit: clock times are not shifted.
        // (Monday: 10 + 1 = 11 visits over 5 weeks.)
        $this->visit('2027-04-05 23:30:00');
        $this->visit('2027-03-09 10:00:00');          // one Tuesday
        // Already booked for next week (Apr 19 – 25).
        $this->visit('2027-04-19 09:00:00');
        $this->visit('2027-04-19 10:00:00');
        $this->visit('2027-04-24 14:00:00');

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.visits.ready', true)
            ->where('salesReport.forecast.visits.weeksUsed', 5)
            ->where('salesReport.forecast.visits.weekLabel', 'Apr 19 – 25, 2027')
            ->has('salesReport.forecast.visits.days', 7)
            ->where('salesReport.forecast.visits.days.0.short', 'Mon')
            ->where('salesReport.forecast.visits.days.0.expected', 2.2)
            ->where('salesReport.forecast.visits.days.0.booked', 2)
            ->where('salesReport.forecast.visits.days.1.expected', 0.2)
            ->where('salesReport.forecast.visits.days.2.expected', 0)
            ->where('salesReport.forecast.visits.days.5.booked', 1)
        );
    }

    public function test_expected_visits_wait_for_four_full_weeks(): void
    {
        // First visit on Wednesday Apr 7: no full week yet. Ready 5 Mondays after its week.
        $this->visit('2027-04-07 10:00:00');
        $this->visit('2027-04-19 09:00:00');

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.visits.ready', false)
            ->where('salesReport.forecast.visits.readyOn', 'May 10, 2027')
            ->where('salesReport.forecast.visits.days.0.expected', null)
            ->where('salesReport.forecast.visits.days.0.booked', 1)
        );
    }

    public function test_supplies_running_out_at_the_last_four_weeks_rate(): void
    {
        $this->visit('2027-03-01 10:00:00');          // more than 4 weeks of history
        $fluids = $this->supply('Test Fluids', 4, 'bag');
        $vaccine = $this->supply('Test Vaccine', 15, 'vial');
        $gloves = $this->supply('Test Gloves', 0, 'box');
        $this->supply('Test Unused', 5);

        // Within the last 28 days (from Mar 17).
        $this->visit('2027-03-20 10:00:00')->supplies()->attach([
            $fluids->id => ['quantity' => 28, 'unit_price' => 10],    // 1 a day → 4 days left
            $vaccine->id => ['quantity' => 28, 'unit_price' => 10],   // 1 a day → 15 days left
        ]);
        $this->visit('2027-04-10 10:00:00')->supplies()->attach([
            $gloves->id => ['quantity' => 14, 'unit_price' => 10],    // none left
        ]);
        // Before the 28 days: not counted.
        $this->visit('2027-03-02 10:00:00')->supplies()->attach([
            $vaccine->id => ['quantity' => 100, 'unit_price' => 10],
        ]);

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.supplies.ready', true)
            ->where('salesReport.forecast.supplies.daysUsed', 28)
            ->has('salesReport.forecast.supplies.items', 3)
            ->where('salesReport.forecast.supplies.items.0.name', 'Test Gloves')
            ->where('salesReport.forecast.supplies.items.0.daysLeft', 0)
            ->where('salesReport.forecast.supplies.items.0.level', 'now')
            ->where('salesReport.forecast.supplies.items.1', [
                'id' => $fluids->id, 'name' => 'Test Fluids', 'unit' => 'bag', 'inStock' => 4,
                'perDay' => 1, 'daysLeft' => 4, 'runsOutOn' => 'Apr 18, 2027', 'level' => 'now',
            ])
            ->where('salesReport.forecast.supplies.items.2.name', 'Test Vaccine')
            ->where('salesReport.forecast.supplies.items.2.daysLeft', 15)
            ->where('salesReport.forecast.supplies.items.2.runsOutOn', 'Apr 29, 2027')
            ->where('salesReport.forecast.supplies.items.2.level', 'soon')
        );
    }

    public function test_an_empty_clinic_has_no_forecasts_yet(): void
    {
        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.forecast.revenue.ready', false)
            ->where('salesReport.forecast.revenue.readyOn', null)
            ->where('salesReport.forecast.visits.ready', false)
            ->where('salesReport.forecast.visits.readyOn', null)
            ->where('salesReport.forecast.supplies.ready', false)
            ->where('salesReport.forecast.supplies.readyOn', null)
            ->where('salesReport.series.20.expected', null)
        );
    }

    public function test_the_overview_dashed_line_uses_weekday_averages(): void
    {
        // First paid bill Monday Mar 1; full weeks Mar 8 – Apr 5: 5 weeks.
        $this->paid(999, '2027-03-01 02:00:00');
        foreach (['03-08', '03-15', '03-22', '03-29', '04-05'] as $monday) {
            $this->paid(1000, "2027-{$monday} 02:00:00");               // Mondays: 1,000 on average
        }
        $this->paid(500, '2027-03-09 02:00:00');                         // Tuesdays: 1,000 / 5 = 200
        $this->paid(500, '2027-03-16 02:00:00');
        $this->paid(300, '2027-04-14 02:00:00');                         // today

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.series.12.expected', null)                // Apr 13: the past
            ->where('salesReport.series.13.expected', 300)                 // today: joins the solid line
            ->where('salesReport.series.18.expected', 1000)                // Monday Apr 19
            ->where('salesReport.series.19.expected', 200)                 // Tuesday Apr 20
            ->where('salesReport.series.20.expected', 0)                   // Wednesday: no history
        );

        // Year view: no full month yet (March is the first, partial month): no dashed line.
        $this->ownerDashboard('?period=year')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.series.3.expected', null)
            ->where('salesReport.series.4.expected', null)
        );
    }
}
