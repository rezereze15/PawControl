<?php

use App\Http\Controllers\AdminServiceController;
use App\Http\Controllers\AdminSupplyBatchController;
use App\Http\Controllers\AdminSupplyController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ClerkEmergencyController;
use App\Http\Controllers\CustomerFaqChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\MedicalRecordAmendmentController;
use App\Http\Controllers\MedicalRecordController;
use App\Http\Controllers\OwnerAiChatController;
use App\Http\Controllers\OwnerAiSuggestionController;
use App\Http\Controllers\OwnerSalesReportPdfController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PasswordSetupController;
use App\Http\Controllers\PetController;
use App\Http\Controllers\ProfileCompletionController;
use App\Http\Controllers\UserSettingsController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureProfileIsComplete;
use App\Support\LandingPage;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => LandingPage::render())->name('home');

// Landing page: the FAQ chat for anyone (customers' Gemini key; limits per IP in AppServiceProvider).
Route::post('/faq-chat', [CustomerFaqChatController::class, 'visitor'])
    ->middleware('throttle:landing-faq-chat')
    ->name('faq-chat');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');

    // Email verification step (pending registration is identified via the session).
    Route::get('/register/verify', [AuthController::class, 'showVerification'])->name('register.verify');
    Route::post('/register/verify', [AuthController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('register.verify.store');
    Route::post('/register/resend', [AuthController::class, 'resend'])
        ->middleware('throttle:4,1')
        ->name('register.resend');
    Route::post('/register/cancel', [AuthController::class, 'cancel'])->name('register.cancel');

    // Forgot password: email → 6-digit code → new password (state kept in the session).
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendCode'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/forgot-password/verify', [PasswordResetController::class, 'showCode'])->name('password.code');
    Route::post('/forgot-password/verify', [PasswordResetController::class, 'verifyCode'])
        ->middleware('throttle:10,1')
        ->name('password.code.verify');
    Route::post('/forgot-password/resend', [PasswordResetController::class, 'resend'])
        ->middleware('throttle:4,1')
        ->name('password.code.resend');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    // Sign in with Google (OAuth 2.0 via Laravel Socialite).
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:10,1')
        ->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:10,1')
        ->name('google.callback');
});

// Everything below needs a logged-in user. EnsureProfileIsComplete also blocks Google
// sign-ups that haven't filled in the "complete your profile" modal yet; only logout,
// the dashboard (which shows the modal, without data) and the modal's save endpoint are exempt.
// auth.session: signs out other sessions once the user's password changes (e.g. after a reset).
// EnsurePasswordIsChanged: accounts a clerk created with a default password reach only
// the "set up your new password" page (and logout) until they choose their own.
Route::middleware(['auth', 'auth.session', EnsurePasswordIsChanged::class, EnsureProfileIsComplete::class])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])
        ->withoutMiddleware([EnsurePasswordIsChanged::class, EnsureProfileIsComplete::class])
        ->name('logout');

    Route::get('/password/setup', [PasswordSetupController::class, 'show'])
        ->withoutMiddleware([EnsurePasswordIsChanged::class, EnsureProfileIsComplete::class])
        ->name('password.setup');
    Route::post('/password/setup', [PasswordSetupController::class, 'store'])
        ->withoutMiddleware([EnsurePasswordIsChanged::class, EnsureProfileIsComplete::class])
        ->middleware('throttle:10,1')
        ->name('password.setup.store');

    // Save endpoint for the "complete your profile" modal on the dashboard (no page of its own).
    Route::post('/profile/complete', [ProfileCompletionController::class, 'store'])
        ->withoutMiddleware(EnsureProfileIsComplete::class)
        ->middleware('throttle:10,1')
        ->name('profile.complete');

    // Appointments
    Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::get('/appointments/availability', [AppointmentController::class, 'availability'])
        ->name('appointments.availability');
    Route::get('/appointments/{appointment}/proof', [AppointmentController::class, 'proof'])
        ->name('appointments.proof');
    Route::post('/appointments/{appointment}/accept', [AppointmentController::class, 'accept'])
        ->name('appointments.accept');
    Route::post('/appointments/{appointment}/reject', [AppointmentController::class, 'reject'])
        ->name('appointments.reject');

    // Clerk: emergency walk-ins (pet + visit created on the owner's behalf).
    Route::middleware('role:clerk')->prefix('clerk/emergency')->name('clerk.emergency.')->group(function (): void {
        Route::get('/owners', [ClerkEmergencyController::class, 'owners'])
            ->middleware('throttle:60,1')
            ->name('owners');
        Route::get('/owners/{owner}/pets', [ClerkEmergencyController::class, 'pets'])
            ->whereNumber('owner')
            ->middleware('throttle:60,1')
            ->name('owners.pets');
        Route::post('/', [ClerkEmergencyController::class, 'store'])->name('store');
    });

    // Clerk: settle a bill from the receipt popup.
    Route::post('/billings/{billing}/pay', [BillingController::class, 'markPaid'])
        ->middleware('role:clerk')
        ->name('billings.pay');

    // Medical records: veterinarians encode findings, services, supplies and files.
    Route::prefix('medical-records/{medicalRecord}')->name('medical-records.')->scopeBindings()->group(function (): void {
        Route::middleware('role:veterinarian')->group(function (): void {
            Route::post('/select', [MedicalRecordController::class, 'select'])->name('select');
            Route::post('/start', [MedicalRecordController::class, 'start'])->name('start');
            Route::put('/', [MedicalRecordController::class, 'update'])->name('update');
            Route::post('/files', [MedicalRecordController::class, 'uploadFile'])
                ->middleware('throttle:30,1')
                ->name('files.store');
            Route::delete('/files/{file}', [MedicalRecordController::class, 'deleteFile'])->name('files.destroy');
            // Corrections to a Completed record go through the clinic owner's approval.
            Route::post('/amendments', [MedicalRecordAmendmentController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('amendments.store');
        });
        // Vets, clerks, the clinic owner, and the pet's own owner (checked in the controller).
        Route::get('/files/{file}', [MedicalRecordController::class, 'showFile'])->name('files.show');
    });

    // Clinic owner: approve or reject corrections to completed medical records.
    Route::middleware('role:owner')->prefix('record-amendments/{amendment}')->name('record-amendments.')->group(function (): void {
        Route::post('/approve', [MedicalRecordAmendmentController::class, 'approve'])->name('approve');
        Route::post('/reject', [MedicalRecordAmendmentController::class, 'reject'])->name('reject');
    });

    // Clinic owner: AI suggestions on the Sales Reports (Google Gemini, cached per period).
    // Throttled because each uncached request uses the free tier's daily quota.
    Route::get('/owner/ai-suggestions', [OwnerAiSuggestionController::class, 'show'])
        ->middleware(['role:owner', 'throttle:10,1'])
        ->name('owner.ai-suggestions');
    // Clinic owner: Sales Reports → Export to PDF (the period on screen, every paid bill in it).
    Route::get('/owner/sales-report/pdf', [OwnerSalesReportPdfController::class, 'show'])
        ->middleware(['role:owner', 'throttle:10,1'])
        ->name('owner.sales-report.pdf');
    // Clinic owner: the "Ask AI" chat about the clinic's business (same anonymised totals).
    Route::post('/owner/ai-chat', [OwnerAiChatController::class, 'store'])
        ->middleware(['role:owner', 'throttle:15,1'])
        ->name('owner.ai-chat');

    // Customers: the FAQ chat (Google Gemini; answers from resources/ai/customer-faq.md).
    Route::post('/customer/faq-chat', [CustomerFaqChatController::class, 'store'])
        ->middleware(['role:customer', 'throttle:10,1'])
        ->name('customer.faq-chat');

    // Pets
    Route::post('/pets', [PetController::class, 'store'])->name('pets.store');
    Route::get('/pets/{pet}/photo', [PetController::class, 'showPhoto'])->name('pets.photo.show');
    Route::post('/pets/{pet}/photo', [PetController::class, 'updatePhoto'])->name('pets.photo.update');

    // Self-service settings: profile photo, address and password only.
    Route::get('/users/{user}/photo', [UserSettingsController::class, 'showPhoto'])->name('users.photo.show');
    Route::post('/settings/photo', [UserSettingsController::class, 'updatePhoto'])->name('settings.photo.update');
    Route::put('/settings/address', [UserSettingsController::class, 'updateAddress'])->name('settings.address.update');
    Route::put('/settings/password', [UserSettingsController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('settings.password.update');

    // Admin: manage user accounts and roles.
    Route::middleware('role:admin')->prefix('admin/users')->name('admin.users.')->group(function (): void {
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
        Route::patch('/{user}/status', [AdminUserController::class, 'updateStatus'])->name('status');
    });

    // Admin: manage the clinic's services. Services are never deleted, only deactivated.
    Route::middleware('role:admin')->prefix('admin/services')->name('admin.services.')->group(function (): void {
        Route::post('/', [AdminServiceController::class, 'store'])->name('store');
        Route::put('/{service}', [AdminServiceController::class, 'update'])->name('update');
        Route::patch('/{service}/status', [AdminServiceController::class, 'updateStatus'])->name('status');
        Route::patch('/{service}/booking', [AdminServiceController::class, 'updateBooking'])->name('booking');
    });

    // Admin: manage medical supplies. Supplies are never deleted, only deactivated.
    Route::middleware('role:admin')->prefix('admin/supplies')->name('admin.supplies.')->group(function (): void {
        Route::post('/', [AdminSupplyController::class, 'store'])->name('store');
        Route::put('/{supply}', [AdminSupplyController::class, 'update'])->name('update');
        Route::patch('/{supply}/status', [AdminSupplyController::class, 'updateStatus'])->name('status');

        // Batches: stock goes in, gets corrected or thrown out only here. {batch} must belong to {supply}.
        Route::get('/{supply}/batches', [AdminSupplyBatchController::class, 'index'])->name('batches.index');
        Route::post('/{supply}/batches', [AdminSupplyBatchController::class, 'store'])->name('batches.store');
        Route::scopeBindings()->group(function (): void {
            Route::put('/{supply}/batches/{batch}', [AdminSupplyBatchController::class, 'update'])->name('batches.update');
            Route::post('/{supply}/batches/{batch}/adjust', [AdminSupplyBatchController::class, 'adjust'])->name('batches.adjust');
            Route::post('/{supply}/batches/{batch}/dispose', [AdminSupplyBatchController::class, 'dispose'])->name('batches.dispose');
        });
    });

    Route::get('/dashboard', [DashboardController::class, 'redirect'])
        ->withoutMiddleware(EnsureProfileIsComplete::class)
        ->name('dashboard');
    Route::get('/dashboard/{role}', [DashboardController::class, 'show'])
        ->withoutMiddleware(EnsureProfileIsComplete::class)
        ->whereIn('role', ['customer', 'clerk', 'admin', 'veterinarian', 'owner'])
        ->name('dashboard.role');
    Route::get('/customers', fn () => redirect()->route('dashboard'))->name('customers');
});
