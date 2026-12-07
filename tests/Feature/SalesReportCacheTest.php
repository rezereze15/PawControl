<?php

namespace Tests\Feature;

use App\Models\MedicalSupply;
use App\Models\Service;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sales Reports are cached briefly (a report for 60 seconds, the forecasts for 10 minutes)
 * and go stale as soon as the data they read changes.
 */
class SalesReportCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-27 04:00:00');
    }

    /** How many queries $build runs. */
    private function queries(callable $build): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $build();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_same_report_is_reused_without_queries(): void
    {
        $this->assertGreaterThan(0, $this->queries(fn () => SalesReport::build('month')));
        $this->assertSame(0, $this->queries(fn () => SalesReport::build('month')));
    }

    public function test_another_period_reuses_the_forecasts(): void
    {
        SalesReport::build('month');
        // This month's forecasts are reused: only the week's own numbers are queried.
        $forecastsReused = $this->queries(fn () => SalesReport::build('week'));

        SalesReport::forgetCache();
        // Nothing cached any more: the week's numbers and the forecasts.
        $everything = $this->queries(fn () => SalesReport::build('week'));

        $this->assertGreaterThan($forecastsReused, $everything);
    }

    public function test_a_report_is_rebuilt_after_a_minute(): void
    {
        SalesReport::build('month');
        $this->travel(61)->seconds();

        $this->assertGreaterThan(0, $this->queries(fn () => SalesReport::build('month')));
    }

    public function test_a_change_to_the_data_shows_at_once(): void
    {
        SalesReport::build('month');

        MedicalSupply::create(['name' => 'Gauze', 'category' => 'Medication', 'unit_of_measure' => 'pcs', 'stock_quantity' => 5, 'reorder_level' => 2, 'unit_price' => 10]);

        $this->assertGreaterThan(0, $this->queries(fn () => SalesReport::build('month')));
    }

    public function test_deleting_a_model_also_clears_the_cache(): void
    {
        $service = Service::create(['name' => 'Grooming', 'price' => 500]);
        SalesReport::build('month');

        $service->delete();

        $this->assertGreaterThan(0, $this->queries(fn () => SalesReport::build('month')));
    }
}
