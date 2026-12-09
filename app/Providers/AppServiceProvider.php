<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\BillingItem;
use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Support\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Role names are cached between requests; a migration may recreate the roles table.
        Event::listen(MigrationsEnded::class, fn () => Role::forgetCachedNames());

        // Sales Reports are cached briefly (SalesReport::build): any change to what they read
        // makes the cached copies out of date, so a new payment or visit shows at once.
        foreach ([Billing::class, BillingItem::class, MedicalRecord::class, MedicalSupply::class, MedicalSupplyBatch::class, Service::class, Appointment::class, Pet::class, User::class] as $model) {
            $model::saved(fn () => SalesReport::forgetCache());
            $model::deleted(fn () => SalesReport::forgetCache());
        }

        // Landing page FAQ chat: open to anyone, so each IP gets a few questions a minute and a
        // daily cap, keeping the customers' free Gemini quota for real visitors. The two limits
        // need different keys, or they would share one counter.
        RateLimiter::for('landing-faq-chat', fn (Request $request) => [
            Limit::perMinute(6)->by('minute:'.$request->ip()),
            Limit::perDay(60)->by('day:'.$request->ip()),
        ]);

        // Record every successful sign-in (password or Google) for the admin's user list.
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                User::query()->whereKey($event->user->getAuthIdentifier())->update(['last_login_at' => now()]);
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
