<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Single Breed / Mixed Breed in the pet owner's Add Pet form and the clerk's emergency walk-in form. */
class PetBreedTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active']);
    }

    /** @return array<string, mixed> */
    private function newPet(array $breed): array
    {
        return [
            'petName' => 'Milo',
            'species' => 'Dog',
            'sex' => 'Male',
            'dateOfBirth' => '2024-01-15',
            'weight' => 8.5,
            ...$breed,
        ];
    }

    public function test_single_breed_is_saved_as_typed_with_or_without_a_mode(): void
    {
        $customer = $this->user('customer');

        $this->actingAs($customer)->post(route('pets.store'), $this->newPet(['breed' => 'Aspin']))->assertSessionHasNoErrors();
        // The unused mixed-breed inputs are ignored in Single Breed mode.
        $this->actingAs($customer)->post(route('pets.store'), $this->newPet([
            'breed_mode' => 'single', 'breed' => 'Poodle', 'primary_breed' => 'Pug', 'secondary_breed' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['Aspin', 'Poodle'], Pet::orderBy('petID')->pluck('breed')->all());
    }

    public function test_pet_owner_adds_a_mixed_breed_pet(): void
    {
        $customer = $this->user('customer');

        $this->actingAs($customer)
            ->post(route('pets.store'), $this->newPet([
                'breed_mode' => 'mixed', 'breed' => 'ignored', 'primary_breed' => ' Poodle ', 'secondary_breed' => 'Shih Tzu',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Poodle / Shih Tzu Mix', Pet::sole()->breed);

        $this->actingAs($customer)
            ->get(route('dashboard.role', ['role' => 'customer']))
            ->assertInertia(fn (Assert $page) => $page->where('pets.0.breed', 'Poodle / Shih Tzu Mix'));
    }

    public function test_mixed_breed_needs_both_breeds(): void
    {
        $this->actingAs($this->user('customer'))
            ->post(route('pets.store'), $this->newPet(['breed_mode' => 'mixed', 'breed' => 'Aspin', 'primary_breed' => 'Poodle', 'secondary_breed' => ' ']))
            ->assertSessionHasErrors(['secondary_breed' => 'The secondary breed field is required.'])
            ->assertSessionDoesntHaveErrors(['breed', 'primary_breed']);

        $this->assertSame(0, Pet::count());
    }

    public function test_mixed_breed_cannot_repeat_the_same_breed(): void
    {
        $this->actingAs($this->user('customer'))
            ->post(route('pets.store'), $this->newPet(['breed_mode' => 'mixed', 'primary_breed' => 'Poodle', 'secondary_breed' => 'poodle']))
            ->assertSessionHasErrors(['secondary_breed' => 'Choose a secondary breed different from the primary breed.']);

        $this->assertSame(0, Pet::count());
    }

    public function test_mixed_breed_must_fit_the_breed_column(): void
    {
        $this->actingAs($this->user('customer'))
            ->post(route('pets.store'), $this->newPet(['breed_mode' => 'mixed', 'primary_breed' => str_repeat('a', 25), 'secondary_breed' => str_repeat('b', 25)]))
            ->assertSessionHasErrors('breed');

        $this->assertSame(0, Pet::count());
    }

    public function test_unknown_breed_mode_is_rejected(): void
    {
        $this->actingAs($this->user('customer'))
            ->post(route('pets.store'), $this->newPet(['breed_mode' => 'hybrid', 'breed' => 'Aspin']))
            ->assertSessionHasErrors('breed_mode');
    }

    public function test_clerk_mixed_breed_walk_in_shows_on_the_vet_appointments_and_medical_records(): void
    {
        $this->actingAs($this->user('clerk'))
            ->post(route('clerk.emergency.store'), [
                'owner_type' => 'walk_in',
                'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Dela Cruz', 'walk_in_email' => 'maria@example.com',
                'walk_in_owner_phone' => '0917 123 4567',
                'petName' => 'Bantay',
                'species' => 'Dog',
                'breed_mode' => 'mixed',
                'primary_breed' => 'Aspin',
                'secondary_breed' => 'Labrador Retriever',
                'notes' => 'Limping after a fall.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Aspin / Labrador Retriever Mix', Pet::sole()->breed);

        $this->actingAs($this->user('veterinarian'))
            ->get(route('dashboard.role', ['role' => 'veterinarian']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('confirmedAppointments.0.breed', 'Aspin / Labrador Retriever Mix')
                ->where('patientRecords.0.breed', 'Aspin / Labrador Retriever Mix'));
    }

    public function test_clerk_mixed_breed_errors_and_existing_pets_skip_breed_checks(): void
    {
        $clerk = $this->user('clerk');
        $owner = $this->user('customer');
        $pet = Pet::create(['petName' => 'Mingming', 'species' => 'Cat', 'breed' => 'Puspin', 'petOwnerID' => $owner->id]);

        $this->actingAs($clerk)
            ->post(route('clerk.emergency.store'), [
                'owner_type' => 'walk_in', 'walk_in_first_name' => 'Maria', 'walk_in_last_name' => 'Cruz', 'walk_in_email' => 'maria@example.com', 'walk_in_owner_phone' => '0917 123 4567',
                'petName' => 'Bantay', 'species' => 'Dog', 'breed_mode' => 'mixed', 'primary_breed' => '', 'secondary_breed' => '',
                'notes' => 'Vomiting.',
            ])
            ->assertSessionHasErrors(['primary_breed', 'secondary_breed']);

        // A registered pet keeps its breed, whatever breed inputs are sent.
        $this->actingAs($clerk)
            ->post(route('clerk.emergency.store'), [
                'owner_type' => 'existing', 'owner_id' => $owner->id, 'pet_type' => 'existing', 'pet_id' => $pet->petID,
                'breed_mode' => 'mixed', 'notes' => 'Not eating.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Puspin', $pet->fresh()->breed);
    }
}
