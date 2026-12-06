<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SUPABASE = 'https://project.supabase.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.supabase.url' => self::SUPABASE,
            'services.supabase.secret_key' => 'sb_secret_test',
            'services.supabase.profile_photos_bucket' => 'profile-photos',
        ]);

        Http::fake([
            self::SUPABASE.'/storage/v1/object/sign/*' => Http::response(['signedURL' => '/object/sign/profile-photos/x.png?token=abc']),
            self::SUPABASE.'/storage/v1/object/*' => Http::response(['Key' => 'ok']),
        ]);
    }

    public function test_user_can_upload_a_profile_photo_and_old_one_is_deleted(): void
    {
        $user = $this->makeCustomer(['profile_photo_path' => '1/old.png']);

        $this->actingAs($user)
            ->post(route('settings.photo.update'), ['photo' => UploadedFile::fake()->createWithContent('me.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->profile_photo_path;
        $this->assertNotSame('1/old.png', $path);
        $this->assertStringStartsWith($user->id.'/', $path);

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === self::SUPABASE.'/storage/v1/object/profile-photos/'.$path);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r['prefixes'] === ['1/old.png']);

        $this->actingAs($user)->get(route('users.photo.show', $user))
            ->assertRedirect(self::SUPABASE.'/storage/v1/object/sign/profile-photos/x.png?token=abc');
    }

    public function test_each_user_gets_their_own_photo_url_and_only_admins_see_others(): void
    {
        $alice = $this->makeCustomer(['profile_photo_path' => '1/alice.png']);
        $bob = $this->makeCustomer(['profile_photo_path' => '2/bob.png']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'Active']);

        $this->assertNotSame($alice->profilePhotoUrl(), $bob->profilePhotoUrl());

        $this->actingAs($admin)->get(route('users.photo.show', $bob))->assertRedirect();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/object/sign/profile-photos/2/bob.png'));

        $this->actingAs($alice)->get(route('users.photo.show', $bob))->assertForbidden();
    }

    public function test_every_role_can_view_and_update_their_own_settings(): void
    {
        foreach (['customer', 'clerk', 'veterinarian', 'owner', 'admin'] as $role) {
            // Each user gets a fresh browser session, as in real life.
            $this->flushSession();
            $user = User::factory()->create([
                'role' => $role,
                'status' => 'Active',
                'username' => "{$role}-user",
                'address' => 'Old address',
                'password' => Hash::make('oldpass123'),
            ]);

            // The dashboard sends the settings page its data.
            $this->actingAs($user)
                ->get(route('dashboard.role', ['role' => $role]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('profile.id', $user->id)
                    ->where('profile.username', "{$role}-user")
                    ->where('profile.address', 'Old address')
                    ->where('profile.role', $role));

            $this->actingAs($user)
                ->put(route('settings.address.update'), ['address' => "New {$role} address"])
                ->assertSessionHasNoErrors();
            $this->actingAs($user)
                ->post(route('settings.photo.update'), ['photo' => $this->png()])
                ->assertSessionHasNoErrors();
            $this->actingAs($user)
                ->put(route('settings.password.update'), [
                    'current_password' => 'oldpass123',
                    'password' => 'NewPass123!',
                    'password_confirmation' => 'NewPass123!',
                ])
                ->assertSessionHasNoErrors();

            $user->refresh();
            $this->assertSame("New {$role} address", $user->address, $role);
            $this->assertNotNull($user->profile_photo_path, $role);
            $this->assertTrue(Hash::check('NewPass123!', $user->password), $role);
            $this->assertSame($role, $user->role, 'Settings never change the role.');
        }
    }

    public function test_profile_photo_must_be_an_image(): void
    {
        $this->actingAs($this->makeCustomer())
            ->post(route('settings.photo.update'), ['photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        Http::assertNothingSent();
    }

    public function test_user_can_update_address_but_not_other_profile_fields(): void
    {
        $user = $this->makeCustomer();

        $this->actingAs($user)
            ->put(route('settings.address.update'), [
                'address' => 'Blk 28 Lot 3, Quezon City',
                'name' => 'Hacker',
                'email' => 'other@example.test',
                'role' => 'admin',
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Blk 28 Lot 3, Quezon City', $user->address);
        $this->assertNotSame('Hacker', $user->name);
        $this->assertNotSame('other@example.test', $user->email);
        $this->assertSame('customer', $user->role);
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = $this->makeCustomer(['password' => Hash::make('oldpass123')]);

        $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => 'wrong-pass1',
                'password' => 'NewPass123!',
                'password_confirmation' => 'NewPass123!',
            ])
            ->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));

        $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => 'oldpass123',
                'password' => 'NewPass123!',
                'password_confirmation' => 'NewPass123!',
            ])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NewPass123!', $user->fresh()->password));
    }

    public function test_new_password_needs_a_capital_letter_a_number_a_symbol_and_8_characters(): void
    {
        $user = $this->makeCustomer(['password' => Hash::make('oldpass123')]);

        $weak = [
            'Sh0rt!',       // too short
            'newpass123!',  // no capital letter
            'NewPassword!', // no number
            'NewPass1234',  // no special character
        ];

        foreach ($weak as $password) {
            $this->actingAs($user)
                ->put(route('settings.password.update'), [
                    'current_password' => 'oldpass123',
                    'password' => $password,
                    'password_confirmation' => $password,
                ])
                ->assertSessionHasErrors('password');
        }

        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'me.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
        );
    }

    /** @param array<string, mixed> $attributes */
    private function makeCustomer(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'customer', 'status' => 'Active', ...$attributes]);
    }
}
