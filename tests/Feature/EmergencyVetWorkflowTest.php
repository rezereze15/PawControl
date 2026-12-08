<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Emergencies go through exactly the same veterinarian workflow as an accepted booking.
 * Every test runs for the accepted booking too, so the two can't drift apart.
 */
class EmergencyVetWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $vet;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-11-24 18:00:00'); // 2:00 AM on the 25th at the clinic (Manila)
        $this->clerk = $this->user('clerk');
        $this->vet = $this->user('veterinarian');
    }

    /** @return array<string, array{string}> */
    public static function entries(): array
    {
        return [
            'accepted booking' => ['booking'],
            'emergency: account, existing pet' => ['existing'],
            'emergency: account, new pet' => ['new'],
            'emergency: walk-in without account' => ['walk_in'],
        ];
    }

    #[DataProvider('entries')]
    public function test_it_gets_an_upcoming_record_and_shows_in_both_vet_modules(string $entry): void
    {
        $record = $this->enter($entry);
        $appointment = $record->appointment;

        $this->assertSame(MedicalRecord::STATUS_UPCOMING, $record->status);
        $this->assertNull($record->veterinarian_id);
        $this->assertSame($appointment->pet_id, $record->pet_id);
        $this->assertSame($this->clerk->id, $record->created_by);
        $this->assertTrue($record->visit_date->equalTo($appointment->app_date_time));

        $this->assertDashboard('Upcoming', null, fn (Assert $page) => $page
            ->has('vetAppointments', 1)
            ->where('vetAppointments.0.id', $appointment->id)
            ->where('vetAppointments.0.status', 'Confirmed')
            ->where('vetAppointments.0.medicalRecordId', $record->id)
            // What the Appointments module's View button looks the record up by.
            ->where('vetAppointments.0.petId', $record->pet_id)
            ->where('patientRecords.0.id', $record->pet_id)
            ->where('patientRecords.0.visits.0.appointmentId', $appointment->id)
            ->where('patientRecords.0.owner.name', $entry === 'walk_in' ? 'Maria Cruz' : 'Juana Reyes')
            // A walk-in owner now gets an account, so the pet is linked to it.
            ->where('patientRecords.0.isWalkIn', false));

        if ($entry === 'walk_in') {
            $account = User::query()->where('email', 'maria@example.com')->sole();
            $this->assertSame($account->id, $appointment->user_id);
            $this->assertSame($account->id, $record->pet->petOwnerID);
        }
    }

    #[DataProvider('entries')]
    public function test_it_goes_through_select_start_encode_complete_and_billing(string $entry): void
    {
        $record = $this->enter($entry);
        Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $service = Service::create(['name' => 'Wound Care', 'price' => 800, 'is_active' => true]);
        $this->actingAs($this->vet);

        // Can't be started before it is selected.
        $this->post(route('medical-records.start', $record));
        $this->assertSame(MedicalRecord::STATUS_UPCOMING, $record->fresh()->status);

        $this->post(route('medical-records.select', $record))->assertSessionHas('success');
        $this->assertDashboard('Selected', $this->vet->id);

        // It is this vet's now.
        $other = $this->user('veterinarian');
        $this->actingAs($other)->post(route('medical-records.select', $record))->assertForbidden();
        $this->actingAs($other)->post(route('medical-records.start', $record))->assertForbidden();

        $this->actingAs($this->vet)->post(route('medical-records.start', $record))->assertSessionHasNoErrors();
        $this->assertDashboard('Ongoing', $this->vet->id);
        $this->assertNotNull($record->fresh()->started_at);

        $this->put(route('medical-records.update', $record), ['status' => 'Ongoing', 'treatment' => 'IV fluids'])
            ->assertSessionHasNoErrors();
        $this->put(route('medical-records.update', $record), ['status' => 'Completed'])
            ->assertSessionHasErrors('diagnosis');
        $this->put(route('medical-records.update', $record), [
            'status' => 'Completed', 'diagnosis' => 'Laceration', 'services' => [$service->id],
        ])->assertSessionHasNoErrors();
        $this->assertDashboard('Completed', $this->vet->id);

        // Completed is locked.
        $this->put(route('medical-records.update', $record), ['status' => 'Ongoing', 'diagnosis' => 'Changed'])->assertForbidden();
        $this->assertSame('Laceration', $record->fresh()->diagnosis);

        $billing = Billing::query()->sole();
        $this->assertSame($record->id, $billing->medical_record_id);
        // The emergency fee is added on top of what the vet recorded.
        $this->assertSame(
            $entry === 'booking' ? ['Wound Care'] : ['Emergency Response', 'Wound Care'],
            $billing->items()->orderBy('id')->pluck('description')->all(),
        );

        $this->actingAs($this->clerk)->get(route('dashboard.role', ['role' => 'clerk']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('billings.0.owner', $entry === 'walk_in' ? 'Maria Cruz' : 'Juana Reyes')
                ->where('upcomingAppointments.0.visitStatus', 'Completed'));
        // The screens that also list records still work when the owner has no account.
        foreach (['owner', 'admin'] as $role) {
            $this->actingAs($this->user($role))->get(route('dashboard.role', ['role' => $role]))->assertOk();
        }
    }

    #[DataProvider('entries')]
    public function test_without_services_it_bills_the_booked_or_emergency_service(string $entry): void
    {
        // Priced from the Services module, whatever the admin set there.
        Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1650, 'is_active' => true]);
        Service::query()->updateOrCreate(['name' => 'Vaccination'], ['price' => 750, 'is_active' => true]);
        $record = $this->enter($entry);

        $this->actingAs($this->vet)->post(route('medical-records.select', $record));
        $this->post(route('medical-records.start', $record));
        $this->put(route('medical-records.update', $record), ['status' => 'Completed', 'diagnosis' => 'Laceration'])
            ->assertSessionHasNoErrors();

        $item = Billing::query()->sole()->items()->sole();
        $this->assertSame(
            $entry === 'booking' ? ['Vaccination', 1, '750.00'] : ['Emergency Response', 1, '1650.00'],
            [$item->description, $item->quantity, $item->unit_price],
        );
    }

    public function test_the_fee_is_not_in_the_services_to_tick_but_is_sent_as_automatic(): void
    {
        $fee = Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $this->enter('walk_in');

        $this->assertDashboard('Upcoming', null, fn (Assert $page) => $page
            ->where('recordOptions.services', fn ($services) => collect($services)->isNotEmpty()
                && ! collect($services)->contains('id', $fee->id))
            ->where('recordOptions.emergencyFee.id', $fee->id)
            ->where('patientRecords.0.visits.0.chargesEmergencyFee', true));
    }

    public function test_the_fee_cannot_be_ticked_on_a_regular_record(): void
    {
        $fee = Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $record = $this->enter('booking');
        $this->actingAs($this->vet)->post(route('medical-records.select', $record));
        $this->post(route('medical-records.start', $record));

        $this->put(route('medical-records.update', $record), ['status' => 'Ongoing', 'services' => [$fee->id]])
            ->assertSessionHasErrors('services.0');
        $this->assertSame(0, $record->services()->count());
    }

    #[DataProvider('drafts')]
    public function test_a_draft_with_the_fee_already_ticked_is_still_charged_once(string $serviceType): void
    {
        $fee = Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $other = Service::create(['name' => 'Wound Care', 'price' => 800, 'is_active' => true]);
        $record = $this->enter('booking');
        $record->update(['service_type' => $serviceType]);
        $record->services()->attach($fee->id, ['price' => 1500]);
        $this->actingAs($this->vet)->post(route('medical-records.select', $record));
        $this->post(route('medical-records.start', $record));

        $this->put(route('medical-records.update', $record), [
            'status' => 'Completed', 'diagnosis' => 'Laceration', 'services' => [$fee->id, $other->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Emergency Response', 'Wound Care'], Billing::query()->sole()->items()->pluck('description')->all());
    }

    /** @return array<string, array{string}> */
    public static function drafts(): array
    {
        return [
            'emergency walk-in' => ['Emergency'],
            'online booking of the emergency service' => ['Emergency Response'],
            // Ticked before the fee became automatic: what the vet saved is still charged.
            'other booking' => ['Vaccination'],
        ];
    }

    public function test_the_clerk_cannot_charge_the_fee_twice(): void
    {
        Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $record = $this->enter('walk_in');
        $this->actingAs($this->vet)->post(route('medical-records.select', $record));
        $this->post(route('medical-records.start', $record));
        $this->put(route('medical-records.update', $record), ['status' => 'Completed', 'diagnosis' => 'Laceration']);
        $billing = Billing::query()->sole();
        $line = ['id' => $billing->items()->sole()->id, 'description' => 'Emergency Response', 'qty' => 1, 'unitPrice' => 1500];
        $this->actingAs($this->clerk);

        $this->post(route('billings.pay', $billing), [
            'items' => [$line], 'others' => [['description' => ' emergency response ', 'qty' => 1, 'unitPrice' => 1500]], 'paymentMethod' => 'cash',
        ])->assertSessionHasErrors('billing');
        $this->post(route('billings.pay', $billing), ['items' => [[...$line, 'qty' => 2]], 'paymentMethod' => 'cash'])->assertSessionHasErrors('billing');

        // Refused as a whole: nothing was saved.
        $this->assertFalse($billing->fresh()->isPaid());
        $this->assertSame(1, $billing->items()->sole()->quantity);

        $this->post(route('billings.pay', $billing), ['items' => [$line], 'paymentMethod' => 'cash'])->assertSessionHasNoErrors();
        // A walk-in paid no online down payment, so nothing is credited.
        $this->assertSame('0.00', $billing->fresh()->down_payment);
        $this->assertSame('1500.00', $billing->fresh()->amount_paid);
    }

    public function test_the_emergency_fee_is_charged_once_when_the_vet_also_ticks_it(): void
    {
        $fee = Service::query()->updateOrCreate(['name' => 'Emergency Response'], ['price' => 1500, 'is_active' => true]);
        $record = $this->enter('walk_in');

        $this->actingAs($this->vet)->post(route('medical-records.select', $record));
        $this->post(route('medical-records.start', $record));
        $this->put(route('medical-records.update', $record), [
            'status' => 'Completed', 'diagnosis' => 'Laceration', 'services' => [$fee->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame('1500.00', Billing::query()->sole()->items()->sole()->unit_price);
    }

    public function test_a_returning_pets_emergency_is_selectable_while_another_vet_has_its_other_record(): void
    {
        $booked = $this->enter('booking');
        $this->actingAs($this->user('veterinarian'))->post(route('medical-records.select', $booked));

        $this->actingAs($this->clerk)->post(route('clerk.emergency.store'), [
            'owner_type' => 'existing', 'owner_id' => $booked->pet->petOwnerID,
            'pet_type' => 'existing', 'pet_id' => $booked->pet_id, 'notes' => 'Seizure',
        ])->assertSessionHasNoErrors();
        $emergency = MedicalRecord::query()->latest('id')->firstOrFail();

        $this->assertNotSame($booked->id, $emergency->id);
        $this->actingAs($this->vet)->post(route('medical-records.select', $emergency))->assertSessionHas('success');
        $this->assertSame($this->vet->id, $emergency->fresh()->veterinarian_id);
        $this->assertNotSame($this->vet->id, $booked->fresh()->veterinarian_id);
    }

    /** Creates the visit through the clerk's real endpoints and returns its medical record. */
    private function enter(string $entry): MedicalRecord
    {
        $owner = $this->user('customer', ['name' => 'Juana Reyes']);
        $this->actingAs($this->clerk);
        $pet = in_array($entry, ['booking', 'existing'], true)
            ? Pet::create(['petName' => 'Milo', 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $owner->id])
            : null;

        if ($entry === 'booking') {
            $appointment = Appointment::create([
                'ar_first_name' => 'Juana', 'ar_last_name' => 'Reyes', 'pet_id' => $pet->petID, 'user_id' => $owner->id,
                'service_type' => 'Vaccination', 'notes' => 'Limping', 'app_date_time' => '2026-11-25 10:00:00',
                'reference_number' => '123456', 'status' => Appointment::STATUS_PENDING,
            ]);
            $this->post(route('appointments.accept', $appointment))->assertSessionHasNoErrors();

            return MedicalRecord::query()->sole();
        }

        $newPet = ['petName' => 'Milo', 'species' => 'Dog', 'breed' => 'Aspin'];
        $this->post(route('clerk.emergency.store'), ['notes' => 'Limping', ...match ($entry) {
            'existing' => ['owner_type' => 'existing', 'owner_id' => $owner->id, 'pet_type' => 'existing', 'pet_id' => $pet->petID],
            'new' => ['owner_type' => 'existing', 'owner_id' => $owner->id, 'pet_type' => 'new', ...$newPet],
            'walk_in' => ['owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz', 'walk_in_email' => 'maria@example.com', 'walk_in_owner_phone' => '09171234567', ...$newPet],
        }])->assertSessionHasNoErrors();

        return MedicalRecord::query()->sole();
    }

    private function assertDashboard(string $status, ?int $vetId, ?callable $extra = null): void
    {
        $this->actingAs($this->vet)
            ->get(route('dashboard.role', ['role' => 'veterinarian']))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($status, $vetId, $extra): void {
                $page->where('vetAppointments.0.visitStatus', $status)
                    ->where('patientRecords.0.status', $status)
                    ->where('patientRecords.0.visits.0.recordStatus', $status)
                    ->where('patientRecords.0.visits.0.veterinarianId', $vetId);

                if ($extra) {
                    $extra($page);
                }
            });
    }

    /** @param array<string, mixed> $attributes */
    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active', ...$attributes]);
    }
}
