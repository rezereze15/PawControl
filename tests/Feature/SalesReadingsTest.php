<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Support\SalesReadings;
use App\Support\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * "What this tells you" under the Revenue over time and Where the money came from charts
 * on the Overview of the clinic owner's Sales Reports.
 *
 * Like SalesSuggestionsTest, each test starts from a real report of an empty clinic (the
 * real shape, and nothing to say), swaps in only the numbers it is about, and checks the
 * sentences. The last test goes through the real page with real bills.
 */
class SalesReadingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Friday, Nov 27, 2026 at noon in Manila (04:00 UTC). Nov 1, 2026 is a Sunday.
        $this->travelTo('2026-11-27 04:00:00');
    }

    /**
     * @param  array<string, mixed>  $parts  whole parts of the report to swap in (series, mix)
     * @return array{revenue: list<string>, mix: list<string>}
     */
    private function readings(array $parts = [], string $period = 'month'): array
    {
        return SalesReadings::build(array_replace(SalesReport::build($period), $parts));
    }

    /**
     * A chart like SalesReport::series(): $paid for Nov 1, 2, … up to today (the last one),
     * then $expected for the days after it, the dashed line. By month: Jan, Feb, … 2026.
     *
     * @param  list<float|int>  $paid
     * @param  list<float|int>  $expected
     * @return list<array<string, mixed>>
     */
    private function chart(array $paid, array $expected = [], bool $byMonth = false): array
    {
        $today = count($paid) - 1;
        $points = [];

        foreach ([...$paid, ...$expected] as $i => $amount) {
            $date = $byMonth ? CarbonImmutable::parse('2026-01-01')->addMonths($i) : CarbonImmutable::parse('2026-11-01')->addDays($i);
            $points[] = [
                'key' => $date->format($byMonth ? 'Y-m' : 'Y-m-d'),
                'label' => $date->format($byMonth ? 'F Y' : 'D, M j'),
                'short' => $date->format($byMonth ? 'M' : 'M j'),
                'paid' => $i <= $today ? (float) $amount : null,
                // Like the real chart, the dashed line starts at today's point.
                'expected' => $expected === [] || $i < $today ? null : (float) $amount,
            ];
        }

        return $points;
    }

    /** @return array<string, float> the money mix: each kind of line, what was billed, discounts */
    private function mix(float $services, float $supplies = 0, float $others = 0, float $discounts = 0): array
    {
        return [
            'services' => $services,
            'supplies' => $supplies,
            'others' => $others,
            'billed' => $services + $supplies + $others,
            'discounts' => $discounts,
        ];
    }

    /** @return list<string> */
    private function revenue(array $paid, array $expected = [], string $period = 'month'): array
    {
        return $this->readings(['series' => $this->chart($paid, $expected, $period === 'year')], $period)['revenue'];
    }

    public function test_an_empty_clinic_has_nothing_to_say(): void
    {
        $this->assertSame(['revenue' => [], 'mix' => []], $this->readings());
        $this->assertSame(['revenue' => [], 'mix' => []], $this->readings(period: 'year'));
    }

    public function test_money_every_day_so_far_and_the_best_day(): void
    {
        $this->assertSame([
            'Money came in on all 6 days so far, about ₱7,033 a day.',
            'The best day was Thu, Nov 5, with ₱10,400.',
        ], $this->revenue([7100, 5800, 6900, 8800, 10400, 3200]));

        $this->assertSame([
            'Money came in on both days so far, about ₱400 a day.',
            'The best day was Sun, Nov 1, with ₱500.',
        ], $this->revenue([500, 300]));

        // A tie goes to the earlier day.
        $this->assertSame('The best day was Sun, Nov 1, with ₱500.', $this->revenue([500, 500])[1]);

        // The first day of the period: nothing to compare yet.
        $this->assertSame([], $this->revenue([1200]));
    }

    public function test_days_without_payments_but_today_only_counts_once_it_has_one(): void
    {
        // Nov 6 is today and has nothing yet: it is not counted as a day without payments.
        $this->assertSame(
            'Money came in on 3 of the 5 days so far, about ₱4,000 on each of those days. '
                .'The other 2 days had no payments: the clinic was closed, or bills are not marked as paid yet.',
            $this->revenue([5000, 0, 3000, 0, 4000, 0])[0],
        );

        // Only today has money: there is no best day to point out.
        $this->assertSame([
            'Money came in on only 1 of the 2 days so far. The other day had no payments: the clinic was closed, or bills are not marked as paid yet.',
        ], $this->revenue([0, 900]));
    }

    public function test_a_range_that_is_over_counts_its_last_day_and_drops_so_far(): void
    {
        // While it runs, the last day (today) with nothing yet isn't counted…
        $this->assertSame(
            'Money came in on both days so far, about ₱400 a day.',
            $this->readings(['series' => $this->chart([500, 300, 0])])['revenue'][0],
        );

        // …but once the range is over (custom dates in the past), it is.
        $this->assertSame(
            'Money came in on 2 of the 3 days, about ₱400 on each of those days. '
                .'The other day had no payments: the clinic was closed, or bills are not marked as paid yet.',
            $this->readings(['series' => $this->chart([500, 300, 0]), 'ongoing' => false])['revenue'][0],
        );
    }

    public function test_today_names_its_best_hour_only(): void
    {
        $hour = fn (string $label, ?float $paid) => ['key' => $label, 'label' => $label, 'short' => $label, 'paid' => $paid, 'expected' => null];
        $hours = [
            $hour('9 AM – 10 AM', 0.0),
            $hour('10 AM – 11 AM', 2400.0),
            $hour('11 AM – 12 PM', 900.0),
            $hour('12 PM – 1 PM', 0.0),
            $hour('1 PM – 2 PM', null),
        ];

        // No "money came in during 2 of the 4 hours": quiet hours are normal.
        $this->assertSame(['The best hour was 10 AM – 11 AM, with ₱2,400.'], $this->readings(['series' => $hours], 'today')['revenue']);
    }

    public function test_one_day_that_brings_in_a_big_share(): void
    {
        $this->assertSame(
            'The best day was Thu, Nov 5, with ₱6,000. That one day brought in 60% of the money.',
            $this->revenue([1000, 1000, 1000, 1000, 6000])[1],
        );

        // With fewer than 5 days of payments, one big day is normal.
        $this->assertSame('The best day was Wed, Nov 4, with ₱6,000.', $this->revenue([1000, 1000, 1000, 6000])[1]);

        // Five days, but none stands out.
        $this->assertSame('The best day was Thu, Nov 5, with ₱2,500.', $this->revenue([2000, 2000, 2000, 2000, 2500])[1]);
    }

    public function test_the_period_end_follows_the_dashed_line(): void
    {
        // ₱42,200 so far, then 24 days of about ₱5,049: ₱163,376, said as about ₱163,400.
        $this->assertSame(
            'If the rest of November goes like past weeks, the month should end at about ₱163,400.',
            $this->revenue([7100, 5800, 6900, 8800, 10400, 3200], array_fill(0, 24, 5049))[2],
        );

        $this->assertSame(
            'If the rest of the week goes like past weeks, the week should end at about ₱17,500.',
            $this->revenue([2000, 3000], [2500, 2500, 2500, 2500, 2500], 'week')[2],
        );
    }

    public function test_this_year_talks_about_months(): void
    {
        // Nothing until October; November is still going; December is expected.
        $this->assertSame([
            'Money came in during 2 of the 11 months so far, about ₱46,000 in each of those months. '
                .'The other 9 months had no payments: the clinic was not billing in PawControl yet, or bills are not marked as paid yet.',
            'The best month was November 2026, with ₱52,000.',
            'If the rest of the year follows the trend of recent months, the year should end at about ₱153,000.',
        ], $this->revenue([0, 0, 0, 0, 0, 0, 0, 0, 0, 40000, 52000], [61000], 'year'));

        $this->assertSame(
            'Money came in during all 3 months so far, about ₱30,000 a month.',
            $this->revenue([20000, 30000, 40000], period: 'year')[0],
        );
    }

    public function test_what_most_of_the_money_came_from(): void
    {
        $this->assertSame([
            "Services brought in 72% of what was billed, so most of the money comes from the vets' work: how many visits they can take matters most.",
            '₱4,700 (11%) is on lines the clerk added by hand. If some of them are regular charges, adding them to the Services or Medical Supplies list puts them in the right group.',
            'Discounts took ₱1,500 off the bills, 3% of what was billed.',
        ], $this->readings(['mix' => $this->mix(31600, 7400, 4700, discounts: 1500)])['mix']);

        $this->assertSame(
            ['Supplies brought in 70% of what was billed, so most of the money comes from selling supplies: keeping the ones that sell in stock matters most.'],
            $this->readings(['mix' => $this->mix(3000, 7000)])['mix'],
        );

        $this->assertSame(
            ["Everything billed was for services, so the money comes from the vets' work: how many visits they can take matters most."],
            $this->readings(['mix' => $this->mix(5000)])['mix'],
        );
    }

    public function test_no_main_source_and_lines_added_by_hand(): void
    {
        // Under half: only the biggest part is named. Others at 25% is worth a mention.
        $this->assertSame([
            'Services brought in the biggest part, 40% of what was billed.',
            '₱2,500 (25%) is on lines the clerk added by hand. If some of them are regular charges, adding them to the Services or Medical Supplies list puts them in the right group.',
        ], $this->readings(['mix' => $this->mix(4000, 3500, 2500)])['mix']);

        // Others is the biggest part: the sentence about them says it all.
        $this->assertSame(
            ['₱3,000 (60%) is on lines the clerk added by hand. If some of them are regular charges, adding them to the Services or Medical Supplies list puts them in the right group.'],
            $this->readings(['mix' => $this->mix(1000, 1000, 3000)])['mix'],
        );

        // Others under 10% is left out; a tiny discount still shows.
        $this->assertSame([
            "Services brought in 91% of what was billed, so most of the money comes from the vets' work: how many visits they can take matters most.",
            'Discounts took ₱100 off the bills, less than 1% of what was billed.',
        ], $this->readings(['mix' => $this->mix(50000, 0, 5000, discounts: 100)])['mix']);
    }

    public function test_the_readings_reach_the_overview_from_real_bills(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'Active']);
        $reference = 9000;
        $bill = function (string $line, float $price, string $paidAt) use ($customer, &$reference): void {
            $pet = Pet::create(['petName' => 'Milo', 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $customer->id]);
            $appointment = Appointment::create([
                'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
                'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => '2026-11-20 10:00:00',
                'reference_number' => (string) $reference++, 'status' => Appointment::STATUS_CONFIRMED,
                'user_id' => $customer->id,
            ]);
            $billing = Billing::create([
                'medical_record_id' => MedicalRecord::forAcceptedAppointment($appointment, null)->id,
                'issued_at' => $paidAt, 'status' => Billing::STATUS_PAID, 'amount_paid' => $price, 'paid_at' => $paidAt,
            ]);
            $billing->items()->create(['description' => $line, 'quantity' => 1, 'unit_price' => $price]);
        };

        // ICU is on the Services list; "Nail trim" is not (Others). 10 AM in Manila.
        $bill('ICU', 6000, '2026-11-20 02:00:00');
        $bill('Nail trim', 500, '2026-11-26 02:00:00');

        $owner = User::factory()->create(['role' => 'owner', 'status' => 'Active']);

        $this->actingAs($owner)
            ->getInertiaProps(route('dashboard.role', 'owner'), ['salesReport'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Today (Nov 27) has nothing yet, so 26 days count; the forecast isn't ready.
                ->where('salesReport.readings.revenue', [
                    'Money came in on 2 of the 26 days so far, about ₱3,250 on each of those days. '
                        .'The other 24 days had no payments: the clinic was closed, or bills are not marked as paid yet.',
                    'The best day was Fri, Nov 20, with ₱6,000.',
                ])
                ->where('salesReport.readings.mix', [
                    "Services brought in 92% of what was billed, so most of the money comes from the vets' work: how many visits they can take matters most.",
                ]));
    }
}
