<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Support\SalesReport;
use App\Support\SalesReportPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sales Reports → Export to PDF: the period on screen, every bill paid in it, and the total. */
class SalesReportPdfTest extends TestCase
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

    /** A bill paid in full at $paidAt (UTC) for $amount, for $petName owned by $ownerName. */
    private function paidBill(float $amount, string $paidAt, string $petName = 'Milo', string $ownerName = 'Jamie Cruz', string $method = 'cash'): Billing
    {
        $owner = User::factory()->create(['role' => 'customer', 'status' => 'Active', 'name' => $ownerName]);
        $pet = Pet::create(['petName' => $petName, 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Cruz', 'pet_id' => $pet->petID,
            'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => '2026-11-20 10:00:00',
            'reference_number' => (string) $this->reference++, 'status' => Appointment::STATUS_CONFIRMED,
            'user_id' => $owner->id,
        ]);

        $billing = Billing::create([
            'medical_record_id' => MedicalRecord::forAcceptedAppointment($appointment, null)->id,
            'discount' => 0,
            'issued_at' => '2026-11-01 02:00:00',
            'status' => Billing::STATUS_PAID,
            'amount_paid' => $amount,
            'paid_at' => $paidAt,
            'payment_method' => $method,
        ]);
        $billing->items()->create(['description' => 'Consultation', 'quantity' => 1, 'unit_price' => $amount]);

        return $billing;
    }

    public function test_lists_every_bill_paid_in_the_period_in_order_with_the_total(): void
    {
        $this->paidBill(1500, '2026-11-20 02:00:00', 'Luna', 'Ana Reyes', 'online');
        $this->paidBill(1000, '2026-11-10 02:00:00', 'Milo', 'Jamie Cruz');
        // October in Manila (16:00 UTC Oct 31 is midnight Nov 1, so 15:00 UTC is still Oct 31).
        $this->paidBill(800, '2026-10-31 15:00:00', 'Old');

        $data = SalesReportPdf::data('month');

        $this->assertSame('This month', $data['periodLabel']);
        $this->assertSame('Nov 1 – 27, 2026', $data['rangeLabel']);
        $this->assertSame('up to 12:00 PM', $data['throughLabel']);
        $this->assertSame(['Milo', 'Luna'], array_column($data['records'], 'pet'));
        $this->assertSame(['Jamie Cruz', 'Ana Reyes'], array_column($data['records'], 'customer'));
        $this->assertSame(['Cash', 'Online'], array_column($data['records'], 'method'));
        $this->assertSame(2500.0, $data['totals']['revenue']);
        $this->assertSame(2, $data['totals']['bills']);
        // The PDF's total is the one on screen.
        $this->assertSame(SalesReport::build('month')['totals'], $data['totals']);
        $this->assertSame('sales-report-2026-11-01-to-2026-11-27.pdf', $data['fileName']);
    }

    public function test_custom_dates_are_used_and_bad_ones_fall_back_to_this_month(): void
    {
        $this->paidBill(1000, '2026-11-10 02:00:00');
        $this->paidBill(700, '2026-11-03 02:00:00');

        $custom = SalesReportPdf::data('custom', from: '2026-11-09', to: '2026-11-11');
        $this->assertSame('Custom dates', $custom['periodLabel']);
        $this->assertSame('Nov 9 – 11, 2026', $custom['rangeLabel']);
        $this->assertNull($custom['throughLabel']);
        $this->assertCount(1, $custom['records']);
        $this->assertSame(1000.0, $custom['totals']['revenue']);

        $fallback = SalesReportPdf::data('custom', from: '2026-11-30', to: '2026-11-01');
        $this->assertSame('This month', $fallback['periodLabel']);
        $this->assertSame(1700.0, $fallback['totals']['revenue']);
    }

    public function test_owner_downloads_the_pdf(): void
    {
        $this->paidBill(1000, '2026-11-10 02:00:00');

        $response = $this->actingAs($this->user('owner'))->get(route('owner.sales-report.pdf', ['period' => 'week']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'attachment; filename="sales-report-2026-11-23-to-2026-11-27.pdf"');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_only_the_clinic_owner_can_export(): void
    {
        foreach (['clerk', 'veterinarian', 'customer'] as $role) {
            $this->actingAs($this->user($role))->get(route('owner.sales-report.pdf'))->assertForbidden();
        }
    }
}
