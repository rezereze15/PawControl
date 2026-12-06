<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The clinic owner's Sales Reports: numbers from the real bills, in clinic time. */
class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    private int $reference = 9000;

    protected function setUp(): void
    {
        parent::setUp();
        // Friday, Nov 27, 2026 at noon in Manila (04:00 UTC).
        $this->travelTo('2026-11-27 04:00:00');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active']);
    }

    private function record(string $petName = 'Milo', string $serviceType = 'Consultation'): MedicalRecord
    {
        $owner = $this->user('customer');
        $pet = Pet::create(['petName' => $petName, 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => $serviceType, 'notes' => 'Check-up', 'app_date_time' => '2026-11-20 10:00:00',
            'reference_number' => (string) $this->reference++, 'status' => Appointment::STATUS_CONFIRMED,
            'user_id' => $owner->id,
        ]);

        return MedicalRecord::forAcceptedAppointment($appointment, null);
    }

    /**
     * A bill with the given lines [description, qty, unit price]. With $paidAt (UTC) it
     * is paid for its total, like the clerk's "Mark as Paid".
     *
     * @param  list<array{0: string, 1: int, 2: float|int}>  $lines
     */
    private function bill(array $lines, ?string $paidAt = null, float $discount = 0, string $issuedAt = '2026-11-01 02:00:00', string $petName = 'Milo'): Billing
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
            ]),
        ]);

        foreach ($lines as [$description, $quantity, $price]) {
            $billing->items()->create(['description' => $description, 'quantity' => $quantity, 'unit_price' => $price]);
        }

        return $billing;
    }

    /**
     * A record the vet completed at $completedAt (UTC), with the services ticked and the
     * supplies used [supply, qty, unit price].
     *
     * @param  list<Service>  $services
     * @param  list<array{0: MedicalSupply, 1: int, 2: float|int}>  $supplies
     */
    private function completed(string $completedAt, array $services = [], array $supplies = [], string $serviceType = 'Consultation'): MedicalRecord
    {
        $record = $this->record(serviceType: $serviceType);

        foreach ($services as $service) {
            $record->services()->attach($service->id, ['price' => $service->price]);
        }
        foreach ($supplies as [$supply, $quantity, $price]) {
            $record->supplies()->attach($supply->id, ['quantity' => $quantity, 'unit_price' => $price]);
        }

        $record->forceFill(['status' => MedicalRecord::STATUS_COMPLETED, 'completed_at' => $completedAt])->save();

        return $record;
    }

    private function ownerDashboard(string $query = '')
    {
        // The sales report is deferred: load it the way the page does after the first paint.
        return $this->actingAs($this->user('owner'))->getInertiaProps(route('dashboard.role', 'owner').$query, ['petRecords', 'recordAmendments', 'salesReport', 'staffActivity']);
    }

    public function test_month_totals_average_bill_and_change_use_paid_bills_in_clinic_time(): void
    {
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-11-10 02:00:00');
        // 17:00 UTC on Oct 31 is 1 AM on Nov 1 in Manila: November.
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-10-31 17:00:00');
        // 11 PM on Oct 31 in Manila: October, but after Oct 27, so outside the comparison too.
        $this->bill([['Consultation', 1, 9999]], paidAt: '2026-10-31 15:00:00');
        // Oct 5: the comparison period (Oct 1 – 27).
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-10-05 03:00:00');

        $this->ownerDashboard()
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('salesReport.period', 'month')
                ->where('salesReport.today', '2026-11-27')
                ->where('salesReport.rangeLabel', 'Nov 1 – 27, 2026')
                ->where('salesReport.compareLabel', 'Oct 1 – 27, 2026')
                ->where('salesReport.totals.revenue', 1500)
                ->where('salesReport.totals.bills', 2)
                ->where('salesReport.totals.averageBill', 750)
                ->where('salesReport.change.revenue', 50)
                ->where('salesReport.change.bills', 100)
                ->where('salesReport.change.averageBill', -25)
                ->has('salesReport.series', 30)
                ->where('salesReport.series.0.short', 'Nov 1')
                ->where('salesReport.series.0.paid', 500)
                ->where('salesReport.series.9.paid', 1000)
                ->where('salesReport.series.26.paid', 0)   // today, nothing paid yet
                ->where('salesReport.series.27.paid', null)  // tomorrow: no value yet
            );
    }

    public function test_unpaid_balance_counts_every_unpaid_bill_and_flags_old_ones(): void
    {
        // 2 × 300 minus a 100 discount = 500, issued 12 days ago.
        $this->bill([['Consultation', 2, 300]], discount: 100, issuedAt: '2026-11-15 02:00:00');
        $this->bill([['Consultation', 1, 250]], issuedAt: '2026-11-25 02:00:00');
        $this->bill([['Consultation', 1, 999]], paidAt: '2026-11-20 02:00:00');

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.unpaid.amount', 750)
            ->where('salesReport.unpaid.bills', 2)
            ->where('salesReport.unpaid.olderThanWeek', 1)
        );
    }

    public function test_paid_lines_are_split_into_services_supplies_and_others(): void
    {
        Service::create(['name' => 'Consultation', 'price' => 1000, 'is_active' => true]);
        // Gauze Pads is one of the supplies the migrations add.
        MedicalSupply::firstOrCreate(['name' => 'Gauze Pads'], [
            'category' => 'Consumable', 'unit_of_measure' => 'pack',
            'stock_quantity' => 40, 'reorder_level' => 15, 'unit_price' => 50, 'is_active' => true,
        ]);

        $this->bill([
            ['consultation', 1, 1000],   // matched by name, whatever the case
            ['Gauze Pads', 4, 50],
            ['Nail trim', 1, 150],       // a line the clerk added: Others
        ], paidAt: '2026-11-20 02:00:00', discount: 100);

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.mix.services', 1000)
            ->where('salesReport.mix.supplies', 200)
            ->where('salesReport.mix.others', 150)
            ->where('salesReport.mix.billed', 1350)
            ->where('salesReport.mix.discounts', 100)
            ->where('salesReport.totals.revenue', 1250)
        );
    }

    public function test_week_and_year_periods(): void
    {
        $this->bill([['Consultation', 1, 800]], paidAt: '2026-11-23 02:00:00');  // Monday this week
        $this->bill([['Consultation', 1, 400]], paidAt: '2026-11-16 02:00:00');  // Monday last week
        $this->bill([['Consultation', 1, 600]], paidAt: '2026-03-10 02:00:00');

        $this->ownerDashboard('?period=week')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'week')
            ->where('salesReport.rangeLabel', 'Nov 23 – 27, 2026')
            ->where('salesReport.compareLabel', 'Nov 16 – 20, 2026')
            ->where('salesReport.totals.revenue', 800)
            ->where('salesReport.change.revenue', 100)
            ->has('salesReport.series', 7)
            ->where('salesReport.series.0.short', 'Mon')
            ->where('salesReport.series.0.paid', 800)
            ->where('salesReport.series.4.paid', 0)
            ->where('salesReport.series.5.paid', null)
        );

        $this->ownerDashboard('?period=year')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'year')
            ->where('salesReport.rangeLabel', 'Jan 1 – Nov 27, 2026')
            ->where('salesReport.totals.revenue', 1800)
            ->where('salesReport.change.revenue', null)   // no 2025 bills to compare with
            ->has('salesReport.series', 12)
            ->where('salesReport.series.2.label', 'March 2026')
            ->where('salesReport.series.2.paid', 600)
            ->where('salesReport.series.10.paid', 1200)
            ->where('salesReport.series.11.paid', null)
        );

        $this->ownerDashboard('?period=decade')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'month')
        );
    }

    public function test_today_is_charted_per_hour_and_compared_with_the_same_weekday_last_week(): void
    {
        // Today, Friday Nov 27, until noon. 23:40 UTC on Nov 26 is 7:40 AM today in Manila:
        // earlier than 9 AM, so the chart starts at 7 AM.
        $this->bill([['Consultation', 1, 300]], paidAt: '2026-11-26 23:40:00');
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-11-27 01:30:00');  // 9:30 AM
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-11-27 03:15:00'); // 11:15 AM
        // Last Friday: 10 AM counts; 2 PM is after the time it is now, so it doesn't.
        $this->bill([['Consultation', 1, 1200]], paidAt: '2026-11-20 02:00:00');
        $this->bill([['Consultation', 1, 5000]], paidAt: '2026-11-20 06:00:00');
        // Yesterday is in neither.
        $this->bill([['Consultation', 1, 9999]], paidAt: '2026-11-26 02:00:00');

        $this->ownerDashboard('?period=today')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'today')
            ->where('salesReport.unit', 'hour')
            ->where('salesReport.ongoing', true)
            ->where('salesReport.from', '2026-11-27')
            ->where('salesReport.to', '2026-11-27')
            ->where('salesReport.rangeLabel', 'Nov 27, 2026')
            ->where('salesReport.compareLabel', 'last Friday')
            ->where('salesReport.compareNote', 'Today is compared with the same weekday last week: Friday, Nov 20, up to 12:00 PM.')
            ->where('salesReport.totals.revenue', 1800)
            ->where('salesReport.change.revenue', 50)
            // 7 AM to 5 PM.
            ->has('salesReport.series', 11)
            ->where('salesReport.series.0.short', '7 AM')
            ->where('salesReport.series.0.label', '7 AM – 8 AM')
            ->where('salesReport.series.0.paid', 300)
            ->where('salesReport.series.0.expected', null)
            ->where('salesReport.series.2.paid', 500)
            ->where('salesReport.series.4.paid', 1000)
            ->where('salesReport.series.5.paid', 0)        // 12 PM, still going
            ->where('salesReport.series.6.paid', null)     // 1 PM, still ahead
            ->where('salesReport.readings.revenue', ['The best hour was 11 AM – 12 PM, with ₱1,000.'])
        );
    }

    public function test_a_custom_range_is_charted_per_day_and_compared_with_the_days_just_before(): void
    {
        $this->bill([['Consultation', 1, 1000]], paidAt: '2026-11-03 02:00:00');
        // 11:30 PM on Nov 8 in Manila is still in the range; 12:30 AM on Nov 9 is not.
        $this->bill([['Consultation', 1, 500]], paidAt: '2026-11-08 15:30:00');
        $this->bill([['Consultation', 1, 9999]], paidAt: '2026-11-08 16:30:00');
        // The 7 days just before: Oct 26 – Nov 1.
        $this->bill([['Consultation', 1, 750]], paidAt: '2026-10-30 02:00:00');

        $this->ownerDashboard('?period=custom&from=2026-11-02&to=2026-11-08')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'custom')
            ->where('salesReport.unit', 'day')
            ->where('salesReport.ongoing', false)
            ->where('salesReport.from', '2026-11-02')
            ->where('salesReport.to', '2026-11-08')
            ->where('salesReport.rangeLabel', 'Nov 2 – 8, 2026')
            ->where('salesReport.compareLabel', 'Oct 26 – Nov 1, 2026')
            ->where('salesReport.compareNote', null)
            ->where('salesReport.totals.revenue', 1500)
            ->where('salesReport.change.revenue', 100)
            ->has('salesReport.series', 7)
            ->where('salesReport.series.0.label', 'Mon, Nov 2')
            ->where('salesReport.series.0.short', 'Nov 2')
            ->where('salesReport.series.1.paid', 1000)
            ->where('salesReport.series.6.paid', 500)
            ->where('salesReport.series.6.expected', null)
            // The range is over, so its last day counts and nothing is "so far".
            ->where('salesReport.readings.revenue.0', 'Money came in on 2 of the 7 days, about ₱750 on each of those days. '
                .'The other 5 days had no payments: the clinic was closed, or bills are not marked as paid yet.')
        );

        // One day, compared with the day before.
        $this->ownerDashboard('?period=custom&from=2026-11-03&to=2026-11-03')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.rangeLabel', 'Nov 3, 2026')
            ->where('salesReport.compareLabel', 'Nov 2, 2026')
            ->has('salesReport.series', 1)
            ->where('salesReport.totals.revenue', 1000)
        );
    }

    public function test_a_long_custom_range_is_charted_per_month_and_can_end_today(): void
    {
        $this->bill([['Consultation', 1, 999]], paidAt: '2026-06-10 02:00:00');  // before the range
        $this->bill([['Consultation', 1, 600]], paidAt: '2026-06-20 02:00:00');
        $this->bill([['Consultation', 1, 400]], paidAt: '2026-11-27 01:00:00');  // today, 9 AM

        // Jun 15 – Nov 27 is 166 days: more than DAYS_BY_DAY, so one point per month.
        $this->ownerDashboard('?period=custom&from=2026-06-15&to=2026-11-27')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'custom')
            ->where('salesReport.unit', 'month')
            ->where('salesReport.ongoing', true)
            ->where('salesReport.rangeLabel', 'Jun 15 – Nov 27, 2026')
            // The 166 days just before, up to the same time of day.
            ->where('salesReport.compareLabel', 'Dec 31, 2025 – Jun 14, 2026')
            ->where('salesReport.totals.revenue', 1000)
            ->has('salesReport.series', 6)
            ->where('salesReport.series.0.label', 'Jun 15 – 30, 2026')
            ->where('salesReport.series.0.short', 'Jun')
            ->where('salesReport.series.0.paid', 600)
            ->where('salesReport.series.1.label', 'July 2026')
            ->where('salesReport.series.5.label', 'Nov 1 – 27, 2026')
            ->where('salesReport.series.5.paid', 400)
        );

        // Exactly 2 years (731 days) is the longest range; over two years the axis shows the year.
        $this->ownerDashboard('?period=custom&from=2024-11-27&to=2026-11-27')->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.period', 'custom')
            ->has('salesReport.series', 25)
            ->where('salesReport.series.0.short', 'Nov ’24')
        );
    }

    public function test_custom_dates_that_cannot_be_used_fall_back_to_this_month(): void
    {
        foreach ([
            '?period=custom',                                    // no dates
            '?period=custom&from=2026-11-10&to=2026-11-05',      // the start after the end
            '?period=custom&from=2026-11-10&to=2026-11-28',      // tomorrow
            '?period=custom&from=2026-02-30&to=2026-03-01',      // not a real date
            '?period=custom&from=11/01/2026&to=2026-11-05',      // not Y-m-d
            '?period=custom&from=2024-11-26&to=2026-11-27',      // 732 days: over 2 years
            '?period=custom&from[]=2026-11-01&to=2026-11-05',    // not text
        ] as $query) {
            $this->ownerDashboard($query)->assertInertia(fn (Assert $page) => $page
                ->where('salesReport.period', 'month')
                ->where('salesReport.rangeLabel', 'Nov 1 – 27, 2026')
            );
        }
    }

    public function test_latest_payments_are_the_five_newest_in_clinic_dates(): void
    {
        foreach (range(1, 5) as $day) {
            $this->bill([['Consultation', 1, 100 * $day]], paidAt: "2026-11-0{$day} 02:00:00", petName: "Pet {$day}");
        }
        // 17:00 UTC on Nov 26 is Nov 27 in Manila.
        $newest = $this->bill([['Surgery', 1, 15000]], paidAt: '2026-11-26 17:00:00', petName: 'Bantay');

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->has('salesReport.latestPayments', 5)
            ->where('salesReport.latestPayments.0.receiptNo', $newest->receiptNumber())
            ->where('salesReport.latestPayments.0.pet', 'Bantay')
            ->where('salesReport.latestPayments.0.breed', 'Aspin')
            ->where('salesReport.latestPayments.0.service', 'Consultation')
            ->where('salesReport.latestPayments.0.amount', 15000)
            ->where('salesReport.latestPayments.0.paidOn', 'Nov 27, 2026')
            ->where('salesReport.latestPayments.4.pet', 'Pet 2')   // Pet 1 is the sixth newest
        );
    }

    public function test_an_empty_clinic_gets_zeros_and_nothing_to_compare(): void
    {
        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->where('salesReport.totals.revenue', 0)
            ->where('salesReport.totals.bills', 0)
            ->where('salesReport.totals.averageBill', 0)
            ->where('salesReport.change.revenue', null)
            ->where('salesReport.unpaid.amount', 0)
            ->where('salesReport.mix.billed', 0)
            ->has('salesReport.latestPayments', 0)
            ->has('salesReport.series', 30)
            ->has('salesReport.services.mostUsed', 0)
            ->has('salesReport.services.revenue', 0)
            ->has('salesReport.supplies', 0)
        );
    }

    public function test_most_used_services_count_each_completed_visit(): void
    {
        $vaccination = Service::create(['name' => 'Vaccination', 'price' => 500, 'is_active' => true]);
        $deworming = Service::create(['name' => 'Deworming', 'price' => 300, 'is_active' => true]);
        Service::create(['name' => 'Consultation', 'price' => 400, 'is_active' => true]);

        $this->completed('2026-11-10 02:00:00', services: [$vaccination, $deworming]);
        $this->completed('2026-11-12 02:00:00', services: [$vaccination]);
        // No service ticked: the booked Consultation counts, as on the bill.
        $this->completed('2026-11-15 02:00:00');
        // Completed in October, or not completed yet: not counted.
        $this->completed('2026-10-20 02:00:00', services: [$vaccination]);
        $ongoing = $this->record();
        $ongoing->services()->attach($deworming->id, ['price' => 300]);
        $ongoing->forceFill(['status' => MedicalRecord::STATUS_ONGOING])->save();

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->has('salesReport.services.mostUsed', 3)
            ->where('salesReport.services.mostUsed.0', ['name' => 'Vaccination', 'visits' => 2])
            // Equal counts in name order.
            ->where('salesReport.services.mostUsed.1', ['name' => 'Consultation', 'visits' => 1])
            ->where('salesReport.services.mostUsed.2', ['name' => 'Deworming', 'visits' => 1])
        );
    }

    public function test_revenue_by_service_comes_from_service_lines_on_paid_bills(): void
    {
        Service::create(['name' => 'Vaccination', 'price' => 500, 'is_active' => true]);
        Service::create(['name' => 'Deworming', 'price' => 300, 'is_active' => true]);

        // Gauze Pads (a supply) and Nail trim (Others) are not services.
        $this->bill([['Vaccination', 1, 500], ['Gauze Pads', 2, 50], ['Nail trim', 1, 150]], paidAt: '2026-11-20 02:00:00');
        $this->bill([['vaccination', 2, 500], ['Deworming', 1, 300]], paidAt: '2026-11-21 02:00:00');
        $this->bill([['Deworming', 1, 300]]);                                    // not paid yet
        $this->bill([['Deworming', 1, 300]], paidAt: '2026-10-10 02:00:00');     // paid in October

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->has('salesReport.services.revenue', 2)
            ->where('salesReport.services.revenue.0', ['name' => 'Vaccination', 'amount' => 1500])
            ->where('salesReport.services.revenue.1', ['name' => 'Deworming', 'amount' => 300])
        );
    }

    public function test_supplies_used_in_the_period_with_the_stock_left(): void
    {
        $syringe = MedicalSupply::create([
            'name' => 'Test Syringe', 'category' => 'Consumable', 'unit_of_measure' => 'pcs',
            'stock_quantity' => 3, 'reorder_level' => 10, 'unit_price' => 20, 'is_active' => true,
        ]);
        $vaccine = MedicalSupply::create([
            'name' => 'Test Vaccine', 'category' => 'Vaccine', 'unit_of_measure' => 'vial',
            'stock_quantity' => 25, 'reorder_level' => 10, 'unit_price' => 450, 'is_active' => true,
        ]);

        $this->completed('2026-11-10 02:00:00', supplies: [[$syringe, 4, 20], [$vaccine, 1, 450]]);
        // The syringe price went up between the visits: each visit keeps its own price.
        $this->completed('2026-11-12 02:00:00', supplies: [[$syringe, 2, 25]]);
        $this->completed('2026-10-01 02:00:00', supplies: [[$vaccine, 5, 450]]);   // October

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page
            ->has('salesReport.supplies', 2)
            ->where('salesReport.supplies.0', [
                'id' => $vaccine->id, 'name' => 'Test Vaccine', 'unit' => 'vial',
                'used' => 1, 'value' => 450, 'inStock' => 25, 'low' => false,
            ])
            ->where('salesReport.supplies.1', [
                'id' => $syringe->id, 'name' => 'Test Syringe', 'unit' => 'pcs',
                'used' => 6, 'value' => 130, 'inStock' => 3, 'low' => true,   // 4 × 20 + 2 × 25
            ])
        );
    }

    public function test_switching_the_period_reloads_only_the_sales_report(): void
    {
        $this->bill([['Consultation', 1, 800]], paidAt: '2026-11-23 02:00:00');

        $this->ownerDashboard('?period=week')->assertInertia(fn (Assert $page) => $page
            ->has('petRecords')
            ->reloadOnly('salesReport', fn (Assert $reload) => $reload
                ->where('salesReport.period', 'week')
                ->where('salesReport.totals.revenue', 800)
                ->missing('petRecords')
            )
        );
    }

    public function test_the_heavy_owner_props_load_after_the_first_paint(): void
    {
        $this->bill([['Consultation', 1, 800]], paidAt: '2026-11-23 02:00:00');

        $this->actingAs($this->user('owner'))
            ->get(route('dashboard.role', 'owner'))
            ->assertInertia(fn (Assert $page) => $page
                // The page itself comes back without them...
                ->has('petRecords')
                ->has('recordAmendments')
                ->missing('salesReport')
                ->missing('staffActivity')
                // ...and each loads in its own follow-up request.
                ->loadDeferredProps('sales', fn (Assert $reload) => $reload->where('salesReport.totals.revenue', 800)->missing('staffActivity'))
                ->loadDeferredProps('activity', fn (Assert $reload) => $reload->has('staffActivity')->missing('salesReport'))
            );
    }

    public function test_only_the_clinic_owner_gets_the_sales_report(): void
    {
        foreach (['clerk', 'veterinarian', 'admin', 'customer'] as $role) {
            $this->actingAs($this->user($role))
                ->get(route('dashboard.role', $role))
                ->assertInertia(fn (Assert $page) => $page->missing('salesReport'));
        }

        $this->ownerDashboard()->assertInertia(fn (Assert $page) => $page->has('salesReport'));
    }
}
