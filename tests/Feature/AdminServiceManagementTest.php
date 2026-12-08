<?php

namespace Tests\Feature;

use App\Models\MedicalSupply;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\BasicServicesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Manage Services (admin). Runs on a throwaway SQLite database; the services
 * migration already adds six active services, e.g. "ICU" and "Critical Care".
 */
class AdminServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_services_active_first_then_a_to_z(): void
    {
        $admin = $this->makeUser('admin');
        $this->service('ICU')->update(['is_active' => false]);

        $this->actingAs($admin)
            ->get(route('dashboard.role', ['role' => 'admin']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('services', 6)
                ->where('services.0.name', 'Advanced Diagnosis')
                ->where('services.0.isActive', true)
                ->where('services.5.name', 'ICU')
                ->where('services.5.isActive', false)
                ->where('services.5.price', '6000.00'));
    }

    public function test_admin_can_add_a_service(): void
    {
        $admin = $this->makeUser('admin');
        $page = route('dashboard.role', ['role' => 'admin']);

        $this->actingAs($admin)
            ->from($page)
            ->post(route('admin.services.store'), $this->serviceData([
                'name' => '  Dental Cleaning  ',
                'description' => '   ',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Dental Cleaning was added.')
            ->assertRedirect($page);

        $service = $this->service('Dental Cleaning');
        $this->assertNull($service->description, 'A blank description is saved as null.');
        $this->assertSame('1200.50', $service->price);
        $this->assertTrue($service->is_active);
        $this->assertSame(7, Service::query()->count());
    }

    public function test_a_free_service_is_allowed(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->post(route('admin.services.store'), $this->serviceData(['name' => 'Free Checkup', 'price' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertSame('0.00', $this->service('Free Checkup')->price);
    }

    public function test_admin_can_edit_a_service(): void
    {
        $admin = $this->makeUser('admin');
        $icu = $this->service('ICU');

        // Saving a service with its own name is not a duplicate.
        $this->actingAs($admin)
            ->put(route('admin.services.update', $icu), $this->serviceData(['name' => 'ICU', 'price' => '6500']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'ICU was updated.');
        $this->assertSame('6500.00', $icu->fresh()->price);

        // Renaming works too.
        $this->actingAs($admin)
            ->put(route('admin.services.update', $icu), $this->serviceData(['name' => 'Intensive Care Unit', 'price' => '6500']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Intensive Care Unit', $icu->fresh()->name);
        $this->assertSame(6, Service::query()->count());
    }

    public function test_duplicate_names_are_rejected_ignoring_case(): void
    {
        $admin = $this->makeUser('admin');
        $duplicate = ['name' => 'A service with this name already exists.'];

        // "icu" is the same service as "ICU".
        $this->actingAs($admin)
            ->post(route('admin.services.store'), $this->serviceData(['name' => 'icu']))
            ->assertSessionHasErrors($duplicate);

        // Extra spaces are trimmed first, so this is still "Critical Care".
        $this->actingAs($admin)
            ->post(route('admin.services.store'), $this->serviceData(['name' => '  Critical Care ']))
            ->assertSessionHasErrors($duplicate);

        // Renaming one service to another's name is blocked as well.
        $critical = $this->service('Critical Care');
        $this->actingAs($admin)
            ->put(route('admin.services.update', $critical), $this->serviceData(['name' => 'ICU']))
            ->assertSessionHasErrors($duplicate);

        $this->assertSame('Critical Care', $critical->fresh()->name);
        $this->assertSame(6, Service::query()->count());
    }

    public function test_name_and_price_are_validated(): void
    {
        $admin = $this->makeUser('admin');

        foreach (['', str_repeat('A', 51)] as $badName) {
            $this->actingAs($admin)
                ->post(route('admin.services.store'), $this->serviceData(['name' => $badName]))
                ->assertSessionHasErrors('name');
        }

        // Blank, negative, 3 decimals, not a number, too high.
        foreach (['', '-1', '12.345', 'abc', '100000000'] as $badPrice) {
            $this->actingAs($admin)
                ->post(route('admin.services.store'), $this->serviceData(['price' => $badPrice]))
                ->assertSessionHasErrors('price');
        }

        $this->assertSame(6, Service::query()->count());
    }

    public function test_admin_can_deactivate_and_reactivate_a_service(): void
    {
        $admin = $this->makeUser('admin');
        $icu = $this->service('ICU');

        $this->actingAs($admin)
            ->patch(route('admin.services.status', $icu), ['is_active' => false])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'ICU was deactivated.');
        $this->assertFalse($icu->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('admin.services.status', $icu), ['is_active' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'ICU is active again.');
        $this->assertTrue($icu->fresh()->is_active);

        // Anything that isn't true/false is rejected.
        $this->actingAs($admin)
            ->patch(route('admin.services.status', $icu), ['is_active' => 'maybe'])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($icu->fresh()->is_active);
    }

    public function test_admin_can_show_or_hide_a_service_in_booking(): void
    {
        $icu = $this->service('ICU');
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->patch(route('admin.services.booking', $icu), ['show_in_booking' => true])
            ->assertSessionHas('success', 'ICU now shows in booking.');
        $this->assertTrue($icu->fresh()->show_in_booking);

        $this->actingAs($admin)
            ->patch(route('admin.services.booking', $icu), ['show_in_booking' => false])
            ->assertSessionHas('success', 'ICU is hidden from booking.');
        $this->assertFalse($icu->fresh()->show_in_booking);

        $this->actingAs($admin)
            ->patch(route('admin.services.booking', $icu), ['show_in_booking' => 'maybe'])
            ->assertSessionHasErrors('show_in_booking');
    }

    public function test_basic_services_seeder_adds_missing_services_once(): void
    {
        Service::create(['name' => 'deworming', 'price' => 300, 'is_active' => true]);

        $this->seed(BasicServicesSeeder::class);
        $this->seed(BasicServicesSeeder::class);

        // 6 from the migration + 1 existing deworming + 6 new; nothing added twice.
        $this->assertSame(13, Service::query()->count());
        $this->assertSame(1, Service::query()->whereRaw('LOWER(name) = ?', ['deworming'])->count());
        // The existing one keeps its own price, but now shows in booking.
        $deworming = Service::query()->where('name', 'deworming')->first();
        $this->assertSame('300.00', $deworming->price);
        $this->assertTrue($deworming->show_in_booking);
        $this->assertTrue(Service::query()->where('name', 'Heartworm Prevention')->value('show_in_booking'));
        $this->assertFalse($this->service('ICU')->show_in_booking);
    }

    public function test_only_admins_can_manage_services(): void
    {
        $icu = $this->service('ICU');

        foreach (['customer', 'clerk', 'veterinarian', 'owner'] as $role) {
            $user = $this->makeUser($role);

            $this->actingAs($user)->post(route('admin.services.store'), $this->serviceData())->assertForbidden();
            $this->actingAs($user)->put(route('admin.services.update', $icu), $this->serviceData())->assertForbidden();
            $this->actingAs($user)->patch(route('admin.services.status', $icu), ['is_active' => false])->assertForbidden();
            $this->actingAs($user)->patch(route('admin.services.booking', $icu), ['show_in_booking' => true])->assertForbidden();
        }

        // Nothing changed.
        $icu->refresh();
        $this->assertSame('ICU', $icu->name);
        $this->assertSame('6000.00', $icu->price);
        $this->assertTrue($icu->is_active);
        $this->assertFalse($icu->show_in_booking);
        $this->assertSame(6, Service::query()->count());
    }

    public function test_admin_can_set_the_supplies_a_service_uses(): void
    {
        $admin = $this->makeUser('admin');
        $suture = $this->supply('Absorbable Suture 3-0');
        $gloves = $this->supply('Surgical Gloves');
        $gauze = $this->supply('Gauze Pads');

        // Add: a new service that uses 2 sutures and 1 box of gloves.
        $this->actingAs($admin)
            ->post(route('admin.services.store'), $this->serviceData(['supplies' => [
                ['id' => $suture->id, 'quantity' => 2],
                ['id' => $gloves->id, 'quantity' => 1],
            ]]))
            ->assertSessionHasNoErrors();

        $dental = $this->service('Dental Cleaning');
        $this->assertSame([$suture->id => 2, $gloves->id => 1], $this->amounts($dental));

        // Edit: change an amount, remove the gloves, add gauze.
        $this->actingAs($admin)
            ->put(route('admin.services.update', $dental), $this->serviceData(['supplies' => [
                ['id' => $suture->id, 'quantity' => 3],
                ['id' => $gauze->id, 'quantity' => 4],
            ]]))
            ->assertSessionHasNoErrors();

        $this->assertSame([$suture->id => 3, $gauze->id => 4], $this->amounts($dental));

        // An empty list removes them all.
        $this->actingAs($admin)
            ->put(route('admin.services.update', $dental), $this->serviceData(['supplies' => []]))
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->amounts($dental));
    }

    public function test_services_list_shows_the_supplies_each_one_uses(): void
    {
        $admin = $this->makeUser('admin');
        $this->service('ICU')->supplies()->attach($this->supply("Lactated Ringer's Solution 1L"), ['quantity' => 2]);

        $this->actingAs($admin)
            ->get(route('dashboard.role', ['role' => 'admin']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('services.0.supplies', 0)
                ->where('services.4.name', 'ICU')
                ->has('services.4.supplies', 1)
                ->where('services.4.supplies.0.name', "Lactated Ringer's Solution 1L")
                ->where('services.4.supplies.0.unitOfMeasure', 'bag')
                ->where('services.4.supplies.0.quantity', 2));
    }

    public function test_service_supplies_are_validated(): void
    {
        $admin = $this->makeUser('admin');
        $suture = $this->supply('Absorbable Suture 3-0')->id;

        $badLists = [
            'supplies.0.id' => [['id' => 99999, 'quantity' => 1]],               // supply doesn't exist
            'supplies.0.quantity' => [['id' => $suture, 'quantity' => 0]],       // less than 1
            'supplies.1.id' => [['id' => $suture, 'quantity' => 1], ['id' => $suture, 'quantity' => 2]], // listed twice
            'supplies' => 'abc',                                                  // not a list
        ];
        foreach ($badLists as $errorField => $supplies) {
            $this->actingAs($admin)
                ->post(route('admin.services.store'), $this->serviceData(['supplies' => $supplies]))
                ->assertSessionHasErrors($errorField);
        }

        foreach (['2.5', '10001'] as $badAmount) {
            $this->actingAs($admin)
                ->post(route('admin.services.store'), $this->serviceData(['supplies' => [['id' => $suture, 'quantity' => $badAmount]]]))
                ->assertSessionHasErrors('supplies.0.quantity');
        }

        // A missing list is an error, not "remove everything".
        $this->actingAs($admin)
            ->post(route('admin.services.store'), Arr::except($this->serviceData(), 'supplies'))
            ->assertSessionHasErrors('supplies');

        $this->assertSame(6, Service::query()->count());
        $this->assertDatabaseCount('services_medical_supplies', 0);
    }

    private function service(string $name): Service
    {
        return Service::query()->where('name', $name)->firstOrFail();
    }

    private function supply(string $name): MedicalSupply
    {
        return MedicalSupply::query()->where('name', $name)->firstOrFail();
    }

    /** @return array<int, int> supply id => amount, sorted by id */
    private function amounts(Service $service): array
    {
        return $service->supplies()->get()
            ->mapWithKeys(fn (MedicalSupply $supply) => [$supply->id => $supply->pivot->quantity])
            ->sortKeys()
            ->all();
    }

    /** @param array<string, mixed> $attributes */
    private function makeUser(string $role, array $attributes = []): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'Active',
            // Letters, digits and underscores only, so it always passes the username rules.
            'username' => fake()->unique()->bothify('user_####??'),
            ...$attributes,
        ]);
    }

    /**
     * A valid "Add / Edit Service" form; each test overrides only what it checks.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function serviceData(array $overrides = []): array
    {
        return [
            'name' => 'Dental Cleaning',
            'description' => 'Scaling and polishing to remove plaque and tartar.',
            'price' => '1200.50',
            'supplies' => [],
            ...$overrides,
        ];
    }
}
