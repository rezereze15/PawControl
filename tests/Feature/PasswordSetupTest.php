<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** First login of a pet owner account a clerk created during an emergency walk-in. */
class PasswordSetupTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Brand-new1!';

    private function clerkCreatedAccount(array $attributes = []): User
    {
        return User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'username' => 'juandelacruz',
            'email' => 'juan@example.com',
            'password' => 'Juan123',
            'role' => 'customer',
            'status' => 'Active',
            'must_change_password' => true,
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function setupForm(array $overrides = []): array
    {
        return ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD, 'terms' => true, ...$overrides];
    }

    public function test_logging_in_with_the_default_password_goes_to_the_setup_page(): void
    {
        $this->clerkCreatedAccount();

        // By username or by email, whatever page the owner was heading to.
        $this->get(route('dashboard'));
        $this->post('/login', ['username' => 'juandelacruz', 'password' => 'Juan123'])->assertRedirect(route('password.setup'));
        $this->post(route('logout'));
        $this->post('/login', ['username' => 'juan@example.com', 'password' => 'Juan123'])->assertRedirect(route('password.setup'));

        $this->get(route('password.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SetupPassword')
                ->where('name', 'Juan Dela Cruz')
                ->where('username', 'juandelacruz')
                ->where('email', 'juan@example.com')
                ->where('needsTerms', true));
    }

    public function test_nothing_else_is_reachable_until_the_password_is_changed(): void
    {
        $this->actingAs($this->clerkCreatedAccount());

        $this->get(route('dashboard'))->assertRedirect(route('password.setup'));
        $this->get(route('dashboard.role', ['role' => 'customer']))->assertRedirect(route('password.setup'));
        $this->post(route('pets.store'), [])->assertRedirect(route('password.setup'));
        $this->getJson(route('appointments.availability', ['month' => '2026-12']))->assertForbidden();

        // Logging out still works.
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_saving_a_new_password_unlocks_the_dashboard(): void
    {
        $user = $this->clerkCreatedAccount();

        $this->actingAs($user)
            ->post(route('password.setup.store'), $this->setupForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Your new password is saved. Welcome to PawControl!');

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('app.terms_version'), $user->terms_version);

        $this->get(route('dashboard.role', ['role' => 'customer']))->assertOk();
        $this->get(route('password.setup'))->assertRedirect(route('dashboard'));

        // The default password no longer works; the new one does.
        $this->post(route('logout'));
        $this->post('/login', ['username' => 'juandelacruz', 'password' => 'Juan123'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'juandelacruz', 'password' => self::NEW_PASSWORD])->assertRedirect(route('dashboard'));
    }

    public function test_the_new_password_must_differ_from_the_default(): void
    {
        // A default that happens to meet the strength rules, so only the "different" check can refuse it.
        $user = $this->clerkCreatedAccount(['password' => self::NEW_PASSWORD]);

        $this->actingAs($user)
            ->post(route('password.setup.store'), $this->setupForm())
            ->assertSessionHasErrors(['password' => 'Choose a password different from the default password you were given.']);

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_the_new_password_must_be_strong_confirmed_and_the_terms_accepted(): void
    {
        $user = $this->clerkCreatedAccount();

        $this->actingAs($user)->post(route('password.setup.store'), $this->setupForm(['password' => 'Juan1234', 'password_confirmation' => 'Juan1234']))
            ->assertSessionHasErrors('password');
        $this->actingAs($user)->post(route('password.setup.store'), $this->setupForm(['password_confirmation' => 'Other-pass1!']))
            ->assertSessionHasErrors('password');
        $this->actingAs($user)->post(route('password.setup.store'), $this->setupForm(['terms' => false]))
            ->assertSessionHasErrors('terms');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_terms_are_not_asked_again_once_accepted(): void
    {
        $user = $this->clerkCreatedAccount(['terms_accepted_at' => now()->subDay(), 'terms_version' => 'old']);

        $this->actingAs($user)->get(route('password.setup'))->assertInertia(fn (Assert $page) => $page->where('needsTerms', false));
        $this->actingAs($user)->post(route('password.setup.store'), $this->setupForm(['terms' => null]))->assertSessionHasNoErrors();

        $this->assertSame('old', $user->fresh()->terms_version);
    }

    public function test_other_accounts_never_see_the_setup_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer', 'status' => 'Active']));

        $this->get(route('password.setup'))->assertRedirect(route('dashboard'));
        $this->post(route('password.setup.store'), $this->setupForm())->assertRedirect(route('dashboard'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('password.setup'))->assertRedirect(route('login'));
        $this->post(route('password.setup.store'), $this->setupForm())->assertRedirect(route('login'));
    }
}
