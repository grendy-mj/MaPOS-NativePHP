<?php

namespace App\Providers;

use App\Http\Middleware\EnsureRole;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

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
        if (config('database.default') === 'nativephp') {
            config([
                'database.connections.nativephp.busy_timeout' => (int) env('DB_BUSY_TIMEOUT', 5000),
                'database.connections.nativephp.journal_mode' => env('DB_JOURNAL_MODE', 'WAL'),
                'database.connections.nativephp.synchronous' => env('DB_SYNCHRONOUS', 'NORMAL'),
                'database.connections.nativephp.transaction_mode' => 'DEFERRED',
                'database.connections.nativephp.pragmas' => [
                    'temp_store' => 'MEMORY',
                    'cache_size' => -64000,
                    'mmap_size' => 268435456,
                ],
            ]);
        }

        Livewire::addPersistentMiddleware([
            EnsureRole::class,
        ]);

        $this->configureDefaults();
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

        Password::defaults(function (): ?Password {
            if (! app()->isProduction()) {
                return null;
            }

            return Password::min(6);
        });
    }
}
