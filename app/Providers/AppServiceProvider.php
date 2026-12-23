<?php

namespace App\Providers;

use App\Models\StudentApiSetting;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        RateLimiter::for('student-login', fn (Request $request): Limit => Limit::perMinute(StudentApiSetting::limits()['login_per_minute'])->by($request->ip() ?? 'unknown'));
        foreach (['student-api' => 'student_per_minute', 'student-join' => 'join_per_minute'] as $name => $field) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute(StudentApiSetting::limits()[$field])
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown')));
        }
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
