<?php

namespace Tests\Feature;

use App\Mail\RegistrationVerificationCode;
use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function registrationData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Jane',
            'middle_name' => '',
            'last_name' => 'Doe',
            'username' => 'janedoe',
            'address' => '123 Main St',
            'email' => 'jane@gmail.com',
            'phone' => '+639171234567',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'terms' => true,
        ], $overrides);
    }

    /** Registers and returns the plain code captured from the faked mail. */
    private function registerAndCaptureCode(): string
    {
        $this->post('/register', $this->registrationData())->assertRedirect(route('register.verify'));

        $code = null;
        Mail::assertSent(RegistrationVerificationCode::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('jane@gmail.com');
        });

        return $code;
    }

    public function test_register_creates_pending_registration_and_emails_hashed_code(): void
    {
        Mail::fake();

        $code = $this->registerAndCaptureCode();

        $this->assertDatabaseCount('users', 0);
        $pending = PendingRegistration::sole();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $pending->code_hash);
        $this->assertTrue(Hash::check($code, $pending->code_hash));
        $this->assertSame($pending->id, session(PendingRegistration::SESSION_KEY));

        $this->get(route('register.verify'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('landingpage')->where('authModal', 'verify')->where('maskedEmail', 'j***@gmail.com'));
    }

    public function test_correct_code_creates_verified_user_and_logs_in(): void
    {
        Mail::fake();
        $code = $this->registerAndCaptureCode();

        $this->post('/register/verify', ['code' => $code])->assertRedirect(route('dashboard'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('janedoe', $user->username);
        $this->assertTrue(Hash::check('Password1!', $user->password));
        $this->assertDatabaseCount('pending_registrations', 0);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('app.terms_version'), $user->terms_version);
    }

    public function test_wrong_code_counts_attempts_and_invalidates_after_five(): void
    {
        Mail::fake();
        $code = $this->registerAndCaptureCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->post('/register/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/register/verify', ['code' => $wrong])
            ->assertSessionHasErrors(['code' => 'Too many failed attempts. Please request a new code.']);

        $this->assertNull(PendingRegistration::sole()->code_hash);

        // Even the right code no longer works.
        $this->post('/register/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        Mail::fake();
        $code = $this->registerAndCaptureCode();

        $this->travel(11)->minutes();

        $this->post('/register/verify', ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Code expired, please request a new one.']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_resend_respects_cooldown_and_issues_new_code(): void
    {
        Mail::fake();
        $this->registerAndCaptureCode();

        $this->post('/register/resend')->assertSessionHasErrors('resend');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post('/register/resend')->assertSessionHas('success');
        Mail::assertSentCount(2);
    }

    public function test_verify_page_without_pending_registration_redirects_to_register(): void
    {
        $this->get(route('register.verify'))->assertRedirect(route('register'));
        $this->post('/register/verify', ['code' => '123456'])->assertRedirect(route('register'));
    }

    public function test_mail_failure_shows_friendly_error(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->from('/register')
            ->post('/register', $this->registrationData())
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('pending_registrations', 0);
    }

    public function test_register_is_rejected_when_terms_are_not_accepted(): void
    {
        Mail::fake();

        $this->from('/register')
            ->post('/register', $this->registrationData(['terms' => false]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['terms' => 'You must accept the Terms and Conditions and Privacy Policy to sign up.']);

        $this->assertDatabaseCount('pending_registrations', 0);
        Mail::assertNothingSent();
    }

    public function test_register_is_rejected_when_terms_field_is_missing(): void
    {
        Mail::fake();
        $data = $this->registrationData();
        unset($data['terms']); // e.g. a request sent straight to the API, skipping the form

        $this->from('/register')
            ->post('/register', $data)
            ->assertRedirect('/register')
            ->assertSessionHasErrors('terms');

        $this->assertDatabaseCount('pending_registrations', 0);
        Mail::assertNothingSent();
    }

    public function test_register_is_rejected_when_phone_is_not_a_ph_mobile_number(): void
    {
        Mail::fake();

        // Too short, missing +63, old 09… format, letters, not starting with 9.
        foreach (['+63912', '9171234567', '09171234567', '+63917abc4567', '+638171234567'] as $phone) {
            $this->from('/register')
                ->post('/register', $this->registrationData(['phone' => $phone]))
                ->assertRedirect('/register')
                ->assertSessionHasErrors(['phone' => 'Enter a valid PH mobile number, e.g. +63 912 345 6789.']);
        }

        $this->assertDatabaseCount('pending_registrations', 0);
        Mail::assertNothingSent();
    }
}
