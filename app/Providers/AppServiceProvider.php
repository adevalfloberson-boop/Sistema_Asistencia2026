<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('families-registration', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(20)->by("family-register|{$email}|{$request->ip()}");
        });

        RateLimiter::for('families-login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(10)->by("family-login|{$email}|{$request->ip()}");
        });

        DB::prohibitDestructiveCommands(
            ! app()->runningUnitTests()
            && (app()->isProduction() || config('database.prohibit_destructive_commands')),
        );

        if (PHP_OS_FAMILY === 'Windows' && ! extension_loaded('openssl')) {
            DevCommands::register(
                sprintf(
                    'php -d extension=openssl -S 127.0.0.1:%d -t public scripts/server.php',
                    (int) env('SERVER_PORT', 2080),
                ),
                'server',
            )->blue();
            DevCommands::register(
                'php -d extension=openssl artisan queue:listen --tries=1 --timeout=0',
                'queue',
            )->purple();
        }
    }
}
