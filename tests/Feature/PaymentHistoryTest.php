<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The pet owner's Payment History tab: their own down payments and clinic bills only. */
class PaymentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private int $reference = 8000;

    protected function setUp(): void
    {
        parent::setUp();
        // Dec 8, 2026 at 10:00 AM in Manila (02:00 UTC).
        $this->travelTo('2026-12-08 02:00:00');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'status' => 'Active']);
    }

    private function pet(User $owner, string $name = 'Rasti'): Pet
    {
        return Pet::create(['petName' => $name, 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id]);
    }

    private function booking(Pet $pet, string $status = Appointment::STATUS_CONFIRMED, bool $emergency = false): Appointment
    {
        return Appointment::create([
            'ar_first_name' => 'Jamie', 'ar_last_name' => 'Owner', 'pet_id' => $pet->petID,
            'service_type' => 'Consultation', 'notes' => 'Check-up', 'app_date_time' => '2026-12-01 10:00:00',
            'reference_number' => (string) $this->reference++, 'status' => $status,
            'payment_method' => 'ewallet', 'user_id' => $pet->petOwnerID, 'is_emergency' => $emergency,
        ]);
    }

    /** A bill for $appointment's visit: Consultation ₱500 + Vitamins 2 × ₱150, ₱200 down payment. */
    private function bill(Appointment $appointment, bool $paid = false): Billing
    {
        $billing = Billing::create([
            'medical_record_id' => MedicalRecord::forAcceptedAppointment($appointment, null)->id,
            'issued_at' => '2026-12-01 03:00:00',
            'down_payment' => $appointment->is_emergency ? 0 : Appointment::DOWN_PAYMENT,
            ...($paid ? [
                'status' => Billing::STATUS_PAID,
                'amount_paid' => 600,
                'reference_number' => 'GC-12345',
                'paid_at' => '2026-12-02 04:30:00',
            ] : []),
        ]);
        $billing->items()->createMany([
            ['description' => 'Consultation', 'quantity' => 1, 'unit_price' => 500],
            ['description' => 'Vitamins', 'quantity' => 2, 'unit_price' => 150],
        ]);

        return $billing;
    }

    private function history(User $user): array
    {
        $rows = null;
        $this->actingAs($user)
            ->get(route('dashboard.role', ['role' => 'customer']))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$rows) {
                $page->has('paymentHistory');
                $rows = $page->toArray()['props']['paymentHistory'];
            });

        return $rows;
    }

    public function test_owner_sees_down_payments_and_bills_with_receipt_details(): void
    {
        $owner = $this->customer();
        $appointment = $this->booking($this->pet($owner));
        $billing = $this->bill($appointment, paid: true);

        $rows = collect($this->history($owner))->keyBy('kind');

        $down = $rows['downPayment'];
        $this->assertSame('Rasti', $down['pet']);
        $this->assertEquals(200, $down['amount']);
        $this->assertSame('Paid', $down['status']);
        $this->assertSame('E-wallet', $down['method']);

        $bill = $rows['bill'];
        $this->assertSame('Paid', $bill['status']);
        $this->assertEquals(600, $bill['amount']);
        $this->assertSame('GC-12345', $bill['reference']);
        // Paid at 04:30 UTC = 12:30 PM in Manila.
        $this->assertSame('Dec 2, 2026, 12:30 PM', $bill['when']);
        // Same shape as the clerk's receipt popup (shown read-only to the owner).
        $receipt = $bill['receipt'];
        $this->assertSame($billing->receiptNumber(), $receipt['receiptNo']);
        $this->assertSame('2026-12-01', $receipt['dateIssued']);
        $this->assertSame('Paid', $receipt['status']);
        $this->assertSame($owner->name, $receipt['owner']);
        $this->assertEquals(200, $receipt['downPayment']);
        $this->assertEquals([['Consultation', 1, 500], ['Vitamins', 2, 150]], array_map(
            fn (array $item) => [$item['description'], $item['qty'], $item['unitPrice']],
            $receipt['items'],
        ));
        $this->assertSame('2026-12-02', $receipt['paidAt']);
        $this->assertSame('GC-12345', $receipt['referenceNumber']);
    }

    public function test_unpaid_bill_shows_amount_due_and_pending_booking_is_awaiting_verification(): void
    {
        $owner = $this->customer();
        $pet = $this->pet($owner);
        $this->bill($this->booking($pet));
        $this->booking($pet, Appointment::STATUS_PENDING);

        $rows = collect($this->history($owner));

        $bill = $rows->firstWhere('kind', 'bill');
        $this->assertSame('Unpaid', $bill['status']);
        $this->assertEquals(600, $bill['amount']); // 800 − 200 down payment

        $this->assertContains('Pending verification', $rows->where('kind', 'downPayment')->pluck('status')->all());
    }

    public function test_emergency_walk_ins_have_no_down_payment_row(): void
    {
        $owner = $this->customer();
        $this->bill($this->booking($this->pet($owner), emergency: true));

        $rows = collect($this->history($owner));

        $this->assertSame(['bill'], $rows->pluck('kind')->all());
    }

    public function test_owner_never_sees_other_owners_payments(): void
    {
        $me = $this->customer();
        $someoneElse = $this->customer();
        $this->bill($this->booking($this->pet($someoneElse, 'Lotput')), paid: true);

        $this->assertSame([], $this->history($me));
    }

    public function test_newest_payment_is_listed_first(): void
    {
        $owner = $this->customer();
        $pet = $this->pet($owner);
        $this->booking($pet); // booked now (Dec 8)
        $this->bill($this->booking($pet), paid: true); // paid Dec 2, also booked Dec 8

        $days = collect($this->history($owner))->pluck('day')->all();

        $this->assertSame($days, collect($days)->sortDesc()->values()->all());
    }
}
