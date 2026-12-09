<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Clerk-only emergency walk-ins: pet + visit created on the owner's behalf. */
class ClerkEmergencyWalkInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-24 06:30:00'); // 2:30 PM at the clinic (Manila)
    }

    private function clerk(): User
    {
        return User::factory()->create(['role' => 'clerk', 'status' => 'Active']);
    }

    private function customer(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'customer', 'status' => 'Active', ...$attributes]);
    }

    /** @return array<string, mixed> */
    private function petFields(array $overrides = []): array
    {
        return [
            'petName' => 'Bantay',
            'species' => 'Dog',
            'breed' => 'Aspin',
            'sex' => 'Male',
            'age' => 4,
            'weight' => '12.5',
            'notes' => 'Hit by a motorcycle, bleeding from the left hind leg.',
            ...$overrides,
        ];
    }

    public function test_clerk_creates_walk_in_for_owner_without_account(): void
    {
        $clerk = $this->clerk();

        $this->actingAs($clerk)
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in',
                'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Dela Cruz', 'walk_in_email' => 'maria@example.com',
                'walk_in_owner_phone' => '0917 123 4567',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            // Shown once to the clerk to pass on to the owner.
            ->assertSessionHas('newAccount', [
                'name' => 'Maria Dela Cruz',
                'username' => 'mariadelacruz',
                'email' => 'maria@example.com',
                'password' => 'Maria123',
            ]);

        // A pet owner account is created on the spot, on a default password to replace at first login.
        $owner = User::query()->where('email', 'maria@example.com')->sole();
        $this->assertSame('Maria Dela Cruz', $owner->name);
        $this->assertSame('mariadelacruz', $owner->username);
        $this->assertSame('0917 123 4567', $owner->phone);
        $this->assertSame('customer', $owner->role);
        $this->assertSame(User::STATUS_ACTIVE, $owner->status);
        $this->assertTrue($owner->must_change_password);
        $this->assertTrue(Hash::check('Maria123', $owner->password));
        $this->assertNull($owner->terms_accepted_at);

        $pet = Pet::sole();
        $this->assertSame($owner->id, $pet->petOwnerID);
        $this->assertNull($pet->walk_in_owner_name);
        $this->assertNull($pet->walk_in_owner_phone);
        $this->assertSame(4, $pet->age);

        $appointment = Appointment::sole();
        $this->assertSame($pet->petID, $appointment->pet_id);
        $this->assertSame($owner->id, $appointment->user_id);
        $this->assertTrue($appointment->is_emergency);
        $this->assertSame($clerk->id, $appointment->created_by);
        $this->assertSame($clerk->id, $appointment->reviewed_by);
        $this->assertSame(Appointment::STATUS_CONFIRMED, $appointment->status);
        $this->assertSame(Appointment::EMERGENCY_SERVICE, $appointment->service_type);
        $this->assertSame('Maria Dela', $appointment->ar_first_name);
        $this->assertSame('Cruz', $appointment->ar_last_name);
        $this->assertNull($appointment->proof_of_down_payment_path);
        $this->assertStringStartsWith('EMR-261124-', $appointment->reference_number);
        $this->assertTrue($appointment->app_date_time->equalTo('2026-11-24 14:30:00'));
    }

    public function test_clerk_attaches_walk_in_to_existing_owner_account(): void
    {
        $owner = $this->customer(['name' => 'Juan Santos', 'phone' => '09181112222']);

        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'existing',
                'owner_id' => $owner->id,
                'pet_type' => 'new',
            ]))
            ->assertSessionHasNoErrors();

        $pet = Pet::sole();
        $this->assertSame($owner->id, $pet->petOwnerID);
        $this->assertNull($pet->walk_in_owner_name);
        $this->assertSame($owner->id, Appointment::sole()->user_id);

        // It shows up in the owner's own account (pets + appointments).
        $this->actingAs($owner)
            ->get(route('dashboard.role', ['role' => 'customer']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pets.0.name', 'Bantay')
                ->where('customerAppointments.0.serviceType', 'Emergency')
                ->where('customerAppointments.0.status', 'Confirmed'));
    }

    public function test_walk_in_appears_in_veterinarian_queue_and_records_immediately(): void
    {
        $this->actingAs($this->clerk())->post(route('clerk.emergency.store'), $this->petFields([
            'owner_type' => 'walk_in',
            'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Dela Cruz', 'walk_in_email' => 'maria@example.com',
            'walk_in_owner_phone' => '09171234567',
        ]));
        $appointment = Appointment::sole();

        $this->actingAs(User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']))
            ->get(route('dashboard.role', ['role' => 'veterinarian']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('confirmedAppointments', 1)
                ->where('confirmedAppointments.0.id', $appointment->id)
                ->where('confirmedAppointments.0.pet', 'Bantay')
                ->where('confirmedAppointments.0.owner', 'Maria Dela Cruz')
                ->where('confirmedAppointments.0.phone', '09171234567')
                ->where('confirmedAppointments.0.type', 'Emergency')
                ->where('confirmedAppointments.0.isEmergency', true)
                // Linked to the account created for the owner, not an unlinked walk-in.
                ->where('confirmedAppointments.0.isWalkIn', false)
                ->has('patientRecords', 1)
                ->where('patientRecords.0.owner.name', 'Maria Dela Cruz')
                ->where('patientRecords.0.isWalkIn', false)
                ->where('patientRecords.0.visits.0.notes', 'Hit by a motorcycle, bleeding from the left hind leg.')
                ->where('patientRecords.0.visits.0.isEmergency', true));
    }

    public function test_clerk_dashboard_lists_walk_in_with_emergency_tag(): void
    {
        $clerk = $this->clerk();
        $this->actingAs($clerk)->post(route('clerk.emergency.store'), $this->petFields([
            'owner_type' => 'walk_in',
            'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Dela Cruz', 'walk_in_email' => 'maria@example.com',
            'walk_in_owner_phone' => '09171234567',
        ]));

        $this->actingAs($clerk)
            ->get(route('dashboard.role', ['role' => 'clerk']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('upcomingAppointments.0.owner', 'Maria Dela Cruz')
                ->where('upcomingAppointments.0.isEmergency', true)
                ->where('upcomingAppointments.0.createdBy', $clerk->name)
                ->where('upcomingAppointments.0.paymentAmount', 0)
                ->where('upcomingAppointments.0.proofUrl', null)
                ->where('clerkHome.downPaymentsReceived', 0)
                ->where('clerkHome.totalPatients', 1));
    }

    public function test_clerk_selects_an_existing_pet_without_changing_it(): void
    {
        $owner = $this->customer();
        $pet = Pet::create(['petName' => 'Mingming', 'species' => 'Cat', 'breed' => 'Puspin', 'petOwnerID' => $owner->id]);

        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'existing',
                'owner_id' => $owner->id,
                'pet_type' => 'existing',
                'pet_id' => $pet->petID,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Mingming', Pet::sole()->petName);
        $this->assertSame('Puspin', Pet::sole()->breed);
        $appointment = Appointment::sole();
        $this->assertSame($pet->petID, $appointment->pet_id);
        $this->assertSame($owner->id, $appointment->user_id);
        $this->assertSame($pet->petID, $appointment->medicalRecord->pet_id);
        $this->assertSame('Upcoming', $appointment->medicalRecord->status);

        // Same vet workflow as an accepted booking: select, then start.
        $this->actingAs(User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']));
        $this->post(route('medical-records.select', $appointment->medicalRecord))->assertSessionHasNoErrors();
        $this->post(route('medical-records.start', $appointment->medicalRecord))->assertSessionHasNoErrors();
        $this->assertSame('Ongoing', $appointment->medicalRecord->fresh()->status);
    }

    public function test_existing_account_requires_a_pet_of_the_selected_owner(): void
    {
        $owner = $this->customer();
        $other = Pet::create(['petName' => 'Other', 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $this->customer()->id]);
        $unlinked = Pet::create(['petName' => 'Stray', 'species' => 'Dog', 'breed' => 'Aspin']);
        $base = ['owner_type' => 'existing', 'owner_id' => $owner->id];
        $this->actingAs($this->clerk());

        $this->post(route('clerk.emergency.store'), $this->petFields($base))->assertSessionHasErrors('pet_type');
        foreach ([null, $other->petID, $unlinked->petID, 999999] as $petId) {
            $this->post(route('clerk.emergency.store'), $this->petFields([...$base, 'pet_type' => 'existing', 'pet_id' => $petId]))
                ->assertSessionHasErrors('pet_id');
        }

        // A new pet still needs its details.
        $this->post(route('clerk.emergency.store'), [...$base, 'pet_type' => 'new', 'notes' => 'Vomiting'])
            ->assertSessionHasErrors(['petName', 'species', 'breed']);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_walk_in_never_uses_a_registered_pet(): void
    {
        $registered = Pet::create(['petName' => 'Mingming', 'species' => 'Cat', 'breed' => 'Puspin', 'petOwnerID' => $this->customer()->id]);

        $this->actingAs($this->clerk())->post(route('clerk.emergency.store'), $this->petFields([
            'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz', 'walk_in_email' => 'maria@example.com', 'walk_in_owner_phone' => '09171234567',
            'pet_type' => 'existing', 'pet_id' => $registered->petID,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('pets', 2);
        $this->assertNotSame($registered->petID, Appointment::sole()->pet_id);
    }

    public function test_owner_pets_lists_only_that_active_owners_pets_for_clerks(): void
    {
        $owner = $this->customer();
        $inactive = $this->customer(['status' => 'Inactive']);
        foreach ([$owner, $owner, $this->customer()] as $i => $petOwner) {
            Pet::create(['petName' => "Pet {$i}", 'species' => 'Dog', 'breed' => 'Aspin', 'petOwnerID' => $petOwner->id]);
        }

        $this->actingAs($this->clerk())->getJson(route('clerk.emergency.owners.pets', $owner))
            ->assertOk()->assertJsonCount(2, 'pets')->assertJsonPath('pets.0.name', 'Pet 0');
        $this->getJson(route('clerk.emergency.owners.pets', $inactive))->assertNotFound();

        $this->actingAs($owner)->getJson(route('clerk.emergency.owners.pets', $owner))->assertForbidden();
    }

    public function test_emergencies_reach_the_vet_today_at_any_clinic_hour(): void
    {
        foreach (['2026-11-24 02:00:00', '2026-11-24 23:30:00'] as $i => $clinicTime) {
            $this->travelTo(Carbon::parse($clinicTime, 'Asia/Manila'));
            $this->actingAs($this->clerk())->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in', 'walk_in_first_name' => ['Maria', 'Ana'][$i], 'walk_in_last_name' => 'Cruz', 'walk_in_email' => "maria{$i}@example.com", 'walk_in_owner_phone' => "0917123456{$i}",
            ]))->assertSessionHasNoErrors();
            $appointment = Appointment::query()->latest('id')->firstOrFail();
            $this->assertSame($clinicTime, $appointment->app_date_time->format('Y-m-d H:i:s'));
            $this->assertStringStartsWith('EMR-261124-', $appointment->reference_number);

            $this->get(route('dashboard.role', ['role' => 'clerk']))->assertInertia(fn (Assert $page) => $page
                ->where('clerkHome.today', '2026-11-24')
                ->where('upcomingAppointments', fn ($rows) => collect($rows)->contains('id', $appointment->id)));

            // Sent without an offset, so the browser shows the clinic's time as saved.
            $this->actingAs(User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']))
                ->get(route('dashboard.role', ['role' => 'veterinarian']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('vetAppointments', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $appointment->id
                        && $row['startsAt'] === str_replace(' ', 'T', $clinicTime))));
        }
    }

    public function test_only_clerks_can_create_emergency_walk_ins(): void
    {
        $payload = $this->petFields(['owner_type' => 'walk_in', 'walk_in_first_name' => 'A', 'walk_in_last_name' => 'B', 'walk_in_email' => 'ab@example.com', 'walk_in_owner_phone' => '09171234567']);

        foreach (['customer', 'veterinarian', 'admin', 'owner'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'status' => 'Active']))
                ->post(route('clerk.emergency.store'), $payload)
                ->assertForbidden();

            $this->get(route('clerk.emergency.owners', ['search' => 'an']))->assertForbidden();
        }

        $this->assertDatabaseCount('pets', 0);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->post(route('clerk.emergency.store'), [])->assertRedirect(route('login'));
    }

    public function test_validation_requires_pet_details_and_symptoms(): void
    {
        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), [
                'owner_type' => 'walk_in',
                'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz', 'walk_in_email' => 'maria@example.com',
                'walk_in_owner_phone' => '09171234567',
                'petName' => '  ',
                'species' => 'Dragon',
                'notes' => '',
            ])
            ->assertSessionHasErrors(['petName', 'species', 'breed', 'notes']);

        $this->assertDatabaseCount('pets', 0);
    }

    public function test_walk_in_owner_requires_name_email_and_valid_contact_number(): void
    {
        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields(['owner_type' => 'walk_in', 'walk_in_email' => 'not-an-email', 'walk_in_owner_phone' => 'call me']))
            ->assertSessionHasErrors(['walk_in_first_name', 'walk_in_last_name', 'walk_in_email', 'walk_in_owner_phone']);

        $this->assertDatabaseCount('pets', 0);
        $this->assertDatabaseMissing('users', ['email' => 'not-an-email']);
    }

    public function test_walk_in_email_already_on_an_account_is_refused(): void
    {
        $this->customer(['email' => 'maria@example.com']);

        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz',
                'walk_in_email' => ' MARIA@Example.com ', 'walk_in_owner_phone' => '09171234567',
            ]))
            ->assertSessionHasErrors(['walk_in_email' => 'An account already uses this email. Go back and choose "Already has an account".']);

        $this->assertDatabaseCount('pets', 0);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_walk_in_phone_already_on_an_account_is_refused_in_any_format(): void
    {
        $this->customer(['email' => 'lean@example.com', 'phone' => '09299668523']);
        $this->customer(['email' => 'ana@example.com', 'phone' => '+639171234567']);

        foreach (['0929 966 8523', '+63 929-966-8523', '0917-123-4567', '639171234567'] as $i => $phone) {
            $this->actingAs($this->clerk())
                ->post(route('clerk.emergency.store'), $this->petFields([
                    'owner_type' => 'walk_in', 'walk_in_first_name' => 'Lean', 'walk_in_last_name' => 'Trias',
                    'walk_in_email' => "new{$i}@example.com", 'walk_in_owner_phone' => $phone,
                ]))
                ->assertSessionHasErrors(['walk_in_owner_phone' => 'An account already uses this contact number. Go back and choose "Already has an account".']);
        }

        $this->assertDatabaseCount('users', 6); // the 2 owners + 4 clerks, no new account
        $this->assertDatabaseCount('pets', 0);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_walk_in_name_already_on_an_owner_account_is_refused(): void
    {
        $this->customer(['name' => 'Lean Abache Trias', 'phone' => '09299778523']);
        $this->customer(['name' => 'Angelus Trias', 'phone' => '09299668523']);

        foreach ([['Lean', 'Trias'], [' LEAN ', 'trias'], ['lean angelus', 'Trias']] as $i => [$first, $last]) {
            $this->actingAs($this->clerk())
                ->post(route('clerk.emergency.store'), $this->petFields([
                    'owner_type' => 'walk_in', 'walk_in_first_name' => $first, 'walk_in_last_name' => $last,
                    'walk_in_email' => "lean{$i}@example.com", 'walk_in_owner_phone' => "0929966852{$i}",
                ]))
                ->assertSessionHasErrors(['walk_in_last_name' => 'A pet owner account already exists under this name (Lean Abache Trias). Go back and choose "Already has an account".']);
        }
        $this->assertDatabaseCount('pets', 0);

        // Same last name, different first name: a different person.
        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Trias',
                'walk_in_email' => 'maria.trias@example.com', 'walk_in_owner_phone' => '09170000001',
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_walk_in_accounts_get_unique_usernames_and_clean_default_passwords(): void
    {
        $this->customer(['username' => 'josecarlosdelacruz']);

        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in', 'walk_in_first_name' => '  josé  carlos ', 'walk_in_last_name' => 'Dela Cruz',
                'walk_in_email' => 'jose@example.com', 'walk_in_owner_phone' => '09171234567',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('newAccount.username', 'josecarlosdelacruz2')
            ->assertSessionHas('newAccount.password', 'Jose123');

        $this->assertTrue(Hash::check('Jose123', User::query()->where('email', 'jose@example.com')->value('password')));
    }

    public function test_a_failed_save_creates_no_account(): void
    {
        // The pet is invalid: the account must not be left behind on its own.
        $this->actingAs($this->clerk())
            ->post(route('clerk.emergency.store'), $this->petFields([
                'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz',
                'walk_in_email' => 'maria@example.com', 'walk_in_owner_phone' => '09171234567', 'species' => 'Dragon',
            ]))
            ->assertSessionHasErrors('species');

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_existing_owner_must_be_an_active_pet_owner(): void
    {
        $clerk = $this->clerk();

        $this->actingAs($clerk)
            ->post(route('clerk.emergency.store'), $this->petFields(['owner_type' => 'existing']))
            ->assertSessionHasErrors('owner_id');

        foreach ([$this->customer(['status' => 'Inactive']), User::factory()->create(['role' => 'veterinarian', 'status' => 'Active'])] as $notAllowed) {
            $this->actingAs($clerk)
                ->post(route('clerk.emergency.store'), $this->petFields(['owner_type' => 'existing', 'owner_id' => $notAllowed->id]))
                ->assertSessionHasErrors('owner_id');
        }

        $this->assertDatabaseCount('pets', 0);
    }

    public function test_owner_search_returns_only_active_pet_owners(): void
    {
        $match = $this->customer(['name' => 'Juana Reyes', 'email' => 'juana@example.com', 'phone' => '09170000001']);
        Pet::create(['petName' => 'Mingming', 'species' => 'Cat', 'breed' => 'Puspin', 'petOwnerID' => $match->id]);
        $this->customer(['name' => 'Juan Inactive', 'status' => 'Inactive']);
        User::factory()->create(['name' => 'Juan Vet', 'role' => 'veterinarian', 'status' => 'Active']);
        $this->customer(['name' => 'Pedro Cruz']);

        $this->actingAs($this->clerk())
            ->getJson(route('clerk.emergency.owners', ['search' => 'JUAN']))
            ->assertOk()
            ->assertJsonCount(1, 'owners')
            ->assertJsonPath('owners.0.id', $match->id)
            ->assertJsonPath('owners.0.petCount', 1);

        $this->getJson(route('clerk.emergency.owners', ['search' => '0917000']))
            ->assertJsonPath('owners.0.id', $match->id);

        // Too short to search.
        $this->getJson(route('clerk.emergency.owners', ['search' => 'j']))
            ->assertExactJson(['owners' => []]);
    }

    public function test_emergency_walk_in_does_not_block_an_online_booking_slot(): void
    {
        $this->travelTo('2026-11-24 10:00:00');
        $this->actingAs($this->clerk())->post(route('clerk.emergency.store'), $this->petFields([
            'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz', 'walk_in_email' => 'maria@example.com', 'walk_in_owner_phone' => '09171234567',
        ]));

        $this->actingAs($this->customer())
            ->getJson(route('appointments.availability', ['month' => '2026-11']))
            ->assertExactJson(['confirmedSlots' => []]);
    }
}
