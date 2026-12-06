<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Support\SalesReport;
use App\Support\SalesSuggestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Smart suggestions on the Overview of the clinic owner's Sales Reports.
 *
 * Each test starts from a real report of an empty clinic (the real shape, and no rule
 * fires), changes only the numbers it is about, and checks what the rules say.
 */
class SalesSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Friday, Nov 27, 2026 at noon in Manila (04:00 UTC): this month is compared
        // with Oct 1 – 27, 2026.
        $this->travelTo('2026-11-27 04:00:00');
    }

    /**
     * @param  array<string, mixed>  $changes  numbers to put into the empty clinic's report
     * @return list<array<string, string>>
     */
    private function suggestions(array $changes = [], string $period = 'month'): array
    {
        return SalesSuggestions::build(array_replace_recursive(SalesReport::build($period), $changes));
    }

    /** @return array<string, string>|null the suggestion with this id, if the rule fired */
    private function find(array $changes, string $id, string $period = 'month'): ?array
    {
        return collect($this->suggestions($changes, $period))->firstWhere('id', $id);
    }

    /** @return array<string, mixed> one supply in the supply forecast */
    private function runningOut(string $name, int $daysLeft, string $level): array
    {
        return ['id' => crc32($name), 'name' => $name, 'unit' => 'pcs', 'inStock' => 5, 'perDay' => 1.0, 'daysLeft' => $daysLeft, 'runsOutOn' => 'Dec 1, 2026', 'level' => $level];
    }

    /** @return array<string, mixed> */
    private function supplyForecast(array ...$items): array
    {
        return ['forecast' => ['supplies' => ['ready' => true, 'daysUsed' => 28, 'items' => $items]]];
    }

    public function test_a_calm_report_has_no_suggestions(): void
    {
        $this->assertSame([], $this->suggestions());

        // Ordinary numbers stay quiet too: small changes, nothing overdue, low discounts.
        $this->assertSame([], $this->suggestions([
            'change' => ['revenue' => 5.0, 'bills' => 4.0, 'averageBill' => 1.0],
            'unpaid' => ['amount' => 1500.0, 'bills' => 2, 'olderThanWeek' => 0],
            'mix' => ['billed' => 20000.0, 'discounts' => 500.0],
            'insights' => ['busyHours' => ['busiest' => ['label' => 'Monday, 10 AM', 'visits' => 2]]],
        ]));
    }

    public function test_a_supply_at_reorder_now_is_named_with_the_next_one(): void
    {
        $this->assertSame([
            'id' => 'supplies',
            'kind' => 'stock',
            'title' => 'Gauze Pads runs out in about 3 days.',
            'detail' => 'Reorder it now. Gloves follows in about 6 days.',
            'basis' => 'stock left vs daily use in the last 28 days',
        ], $this->find($this->supplyForecast($this->runningOut('Gauze Pads', 3, 'now'), $this->runningOut('Gloves', 6, 'now')), 'supplies'));

        $outOfStock = $this->find($this->supplyForecast($this->runningOut('Gauze Pads', 0, 'now'), $this->runningOut('Gloves', 15, 'soon')), 'supplies');
        $this->assertSame('Gauze Pads is out of stock.', $outOfStock['title']);
        $this->assertSame('Reorder it now. Gloves follows in about 15 days.', $outOfStock['detail']);

        // A next supply with enough stock isn't mentioned.
        $this->assertSame('Reorder it now.', $this->find($this->supplyForecast($this->runningOut('Fluids', 1, 'now'), $this->runningOut('Gloves', 40, 'ok')), 'supplies')['detail']);

        // Nothing at "Reorder now": no suggestion.
        $this->assertNull($this->find($this->supplyForecast($this->runningOut('Gauze Pads', 10, 'soon')), 'supplies'));
    }

    public function test_low_stock_is_used_until_the_supply_forecast_is_ready(): void
    {
        $supply = fn (string $name, int $inStock, bool $low) => ['id' => crc32($name), 'name' => $name, 'unit' => 'pcs', 'used' => 2, 'value' => 20.0, 'inStock' => $inStock, 'low' => $low];

        $suggestion = $this->find(['supplies' => [$supply('Gloves', 4, true), $supply('Gauze Pads', 2, true), $supply('Syringe', 50, false)]], 'supplies');

        $this->assertSame('Gauze Pads is low on stock (2 left).', $suggestion['title']);
        $this->assertSame('It is at or below its reorder level, so reorder it soon. 1 other supply used this month is low too.', $suggestion['detail']);
        $this->assertSame('reorder levels in Medical Supplies', $suggestion['basis']);
    }

    public function test_unpaid_bills_need_a_follow_up_once_older_than_a_week(): void
    {
        $this->assertNull($this->find(['unpaid' => ['amount' => 23800.0, 'bills' => 6, 'olderThanWeek' => 0]], 'unpaid'));

        $this->assertSame([
            'id' => 'unpaid',
            'kind' => 'money',
            'title' => '₱23,800 is still unpaid across 6 bills.',
            'detail' => '2 of them are older than 7 days. Ask the clerk to follow up on those first.',
            'basis' => 'unpaid bills right now, older than 7 days',
        ], $this->find(['unpaid' => ['amount' => 23800.0, 'bills' => 6, 'olderThanWeek' => 2]], 'unpaid'));

        $one = $this->find(['unpaid' => ['amount' => 1500.0, 'bills' => 1, 'olderThanWeek' => 1]], 'unpaid');
        $this->assertSame('₱1,500 is still unpaid across 1 bill.', $one['title']);
        $this->assertSame('It is older than 7 days. Ask the clerk to follow up on it.', $one['detail']);
    }

    public function test_a_big_revenue_change_names_the_main_reason(): void
    {
        // Fewer bills moved more than the average bill.
        $this->assertSame([
            'id' => 'revenue-down',
            'kind' => 'down',
            'title' => 'Revenue is down 18.5% compared with Oct 1 – 27, 2026.',
            'detail' => 'Paid bills are down 25%, so the number of visits made the biggest difference. Check whether bookings dropped or bills are still unpaid.',
            'basis' => 'paid revenue vs the same days of the period before',
        ], $this->find(['change' => ['revenue' => -18.5, 'bills' => -25.0, 'averageBill' => 8.7]], 'revenue-down'));

        // Smaller bills moved more.
        $this->assertSame(
            'The average bill is down 12%, so each visit brought in less. Check the discounts and which services were given.',
            $this->find(['change' => ['revenue' => -12.0, 'bills' => 0.0, 'averageBill' => -12.0]], 'revenue-down')['detail'],
        );

        // Up: same reasons, no warning.
        $up = $this->find(['change' => ['revenue' => 14.4, 'bills' => 20.0, 'averageBill' => -4.7]], 'revenue-up');
        $this->assertSame('up', $up['kind']);
        $this->assertSame('Revenue is up 14.4% compared with Oct 1 – 27, 2026.', $up['title']);
        $this->assertSame('Paid bills are up 20%, so the number of visits made the biggest difference.', $up['detail']);

        // Under 10% either way: not worth a suggestion.
        $this->assertSame([], $this->suggestions(['change' => ['revenue' => -9.9, 'bills' => -9.9, 'averageBill' => 0.0]]));
        $this->assertSame([], $this->suggestions(['change' => ['revenue' => 9.9, 'bills' => 9.9, 'averageBill' => 0.0]]));
    }

    public function test_discounts_of_a_tenth_or_more_of_the_billed_amount(): void
    {
        $this->assertSame(
            'Discounts took 10% of what was billed this month (₱3,100).',
            $this->find(['mix' => ['billed' => 31000.0, 'discounts' => 3100.0]], 'discounts')['title'],
        );
        $this->assertNull($this->find(['mix' => ['billed' => 31000.0, 'discounts' => 3000.0]], 'discounts'));
    }

    public function test_the_suggestions_name_today_and_custom_dates(): void
    {
        $title = fn (array $dates, string $period = 'custom') => $this->find(
            ['period' => $period, ...$dates, 'mix' => ['billed' => 31000.0, 'discounts' => 3100.0]],
            'discounts',
        )['title'];

        $this->assertSame('Discounts took 10% of what was billed today (₱3,100).', $title([], 'today'));
        $this->assertSame('Discounts took 10% of what was billed from Nov 2 to Nov 8 (₱3,100).', $title(['from' => '2026-11-02', 'to' => '2026-11-08']));
        $this->assertSame('Discounts took 10% of what was billed on Nov 3 (₱3,100).', $title(['from' => '2026-11-03', 'to' => '2026-11-03']));
        // Not this year: with the years.
        $this->assertSame(
            'Discounts took 10% of what was billed from Dec 28, 2025 to Jan 3, 2026 (₱3,100).',
            $title(['from' => '2025-12-28', 'to' => '2026-01-03']),
        );
    }

    public function test_one_vet_doing_most_of_the_visits(): void
    {
        $vet = fn (int $id, string $name, int $visits) => ['id' => $id, 'name' => $name, 'visits' => $visits, 'revenue' => 0.0, 'averageBill' => 0.0];

        $suggestion = $this->find(['insights' => ['vets' => [$vet(1, 'Ana Santos', 7), $vet(2, 'Ben Reyes', 3)]]], 'busy-vet');
        $this->assertSame('Dr. Ana Santos handled 70% of the visits this month.', $suggestion['title']);
        $this->assertSame('Sharing bookings between the 2 vets can cut waiting time.', $suggestion['detail']);

        // A name already titled "Dr." keeps its title.
        $this->assertSame('Dr. Ana handled 70% of the visits this month.', $this->find(['insights' => ['vets' => [$vet(1, 'Dr. Ana', 7), $vet(2, 'Ben', 3)]]], 'busy-vet')['title']);

        // Not with 1 vet, under 10 visits, or under 60%.
        $this->assertNull($this->find(['insights' => ['vets' => [$vet(1, 'Ana', 12)]]], 'busy-vet'));
        $this->assertNull($this->find(['insights' => ['vets' => [$vet(1, 'Ana', 7), $vet(2, 'Ben', 2)]]], 'busy-vet'));
        $this->assertNull($this->find(['insights' => ['vets' => [$vet(1, 'Ana', 5), $vet(2, 'Ben', 5)]]], 'busy-vet'));
    }

    public function test_returning_pets_once_there_is_enough_history(): void
    {
        $few = ['insights' => ['patients' => ['pets' => 12, 'new' => 10, 'returning' => 2]]];

        // Under 3 full months of history nearly every pet looks new, so the rule waits.
        $this->assertNull($this->find($few, 'few-returning'));

        $this->assertSame(
            'Only 2 of 12 pets seen this month had visited before.',
            $this->find(['forecast' => ['revenue' => ['ready' => true]], ...$few], 'few-returning')['title'],
        );

        $this->assertSame(
            '8 of 12 pets seen this month had visited before.',
            $this->find(['insights' => ['patients' => ['pets' => 12, 'new' => 4, 'returning' => 8]]], 'many-returning')['title'],
        );

        // Too few pets to say anything.
        $this->assertSame([], $this->suggestions(['forecast' => ['revenue' => ['ready' => true]], 'insights' => ['patients' => ['pets' => 4, 'new' => 4, 'returning' => 0]]]));
    }

    public function test_the_quietest_weekday_and_the_busiest_time(): void
    {
        // Next week's days (Mon Nov 30 – Sun Dec 6) come from the real report; only the
        // averages change. Sunday has no visits (likely closed), so it is left out.
        $days = array_map(fn (float $expected) => ['expected' => $expected], [4.0, 3.0, 3.5, 1.5, 5.0, 6.0, 0.0]);

        $this->assertSame([
            'id' => 'quiet-day',
            'kind' => 'calendar',
            'title' => 'Thursday is your quietest day (about 1.5 visits).',
            'detail' => 'Saturday gets about 6. Consider a Thursday offer, like a vaccination day.',
            'basis' => 'average visits per weekday over the last 8 weeks',
        ], $this->find(['forecast' => ['visits' => ['ready' => true, 'weeksUsed' => 8, 'days' => $days]]], 'quiet-day'));

        // The quietest day gets more than half of the busiest: nothing to say.
        $even = array_map(fn (float $expected) => ['expected' => $expected], [4.0, 3.5, 3.5, 3.2, 5.0, 6.0, 0.0]);
        $this->assertNull($this->find(['forecast' => ['visits' => ['ready' => true, 'weeksUsed' => 8, 'days' => $even]]], 'quiet-day'));

        $this->assertSame(
            'Saturday, 11 AM is your busiest time this week (9 visits).',
            $this->find(['insights' => ['busyHours' => ['busiest' => ['label' => 'Saturday, 11 AM', 'visits' => 9]]]], 'busy-slot', 'week')['title'],
        );
        $this->assertNull($this->find(['insights' => ['busyHours' => ['busiest' => ['label' => 'Saturday, 11 AM', 'visits' => 2]]]], 'busy-slot'));
    }

    public function test_the_top_earning_service(): void
    {
        $services = ['services' => [
            'mostUsed' => [['name' => 'Consultation', 'visits' => 20], ['name' => 'Surgery', 'visits' => 3]],
            'revenue' => [['name' => 'Surgery', 'amount' => 45000.0], ['name' => 'Consultation', 'amount' => 9000.0]],
        ]];

        $this->assertSame('Surgery earned the most this year: ₱45,000 from 3 visits.', $this->find($services, 'top-service', 'year')['title']);

        // With only one service there is nothing to compare.
        $this->assertNull($this->find(['services' => ['revenue' => [['name' => 'Surgery', 'amount' => 45000.0]]]], 'top-service'));
    }

    public function test_the_most_urgent_suggestions_come_first(): void
    {
        $suggestions = $this->suggestions([
            'services' => ['revenue' => [['name' => 'Surgery', 'amount' => 45000.0], ['name' => 'Consultation', 'amount' => 9000.0]]],
            'change' => ['revenue' => 14.4, 'bills' => 20.0, 'averageBill' => -4.7],
            'unpaid' => ['amount' => 1500.0, 'bills' => 1, 'olderThanWeek' => 1],
            ...$this->supplyForecast($this->runningOut('Gauze Pads', 3, 'now')),
        ]);

        $this->assertSame(['supplies', 'unpaid', 'revenue-up', 'top-service'], array_column($suggestions, 'id'));
    }

    public function test_a_real_overdue_bill_reaches_the_overview(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'status' => 'Active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'Active']);
        $pet = Pet::create(['petName' => 'Milo', 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $customer->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => '2026-11-15 10:00:00',
            'reference_number' => '8001', 'status' => Appointment::STATUS_CONFIRMED, 'user_id' => $customer->id,
        ]);
        // Billed 10 days ago and still unpaid.
        $billing = Billing::create(['medical_record_id' => MedicalRecord::forAcceptedAppointment($appointment, null)->id, 'issued_at' => '2026-11-17 02:00:00']);
        $billing->items()->create(['description' => 'Consultation', 'quantity' => 1, 'unit_price' => 800]);

        $this->actingAs($owner)
            ->getInertiaProps(route('dashboard.role', 'owner'), ['salesReport'])
            ->assertInertia(fn (Assert $page) => $page
                ->has('salesReport.suggestions', 1)
                ->where('salesReport.suggestions.0.id', 'unpaid')
                ->where('salesReport.suggestions.0.title', '₱800 is still unpaid across 1 bill.')
            );
    }
}
