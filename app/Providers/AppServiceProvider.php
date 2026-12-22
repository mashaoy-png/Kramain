<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        if ($this->app->runningUnitTests()) {
            return;
        }

        // PHP 8.6 memunculkan E_WARNING untuk SessionHandlerInterface tanpa create_sid()/validateId()
        $previousHandler = set_error_handler(null);
        if ($previousHandler !== null) {
            set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use ($previousHandler) {
                if ($level === E_WARNING && str_contains($message, 'which will be required in PHP 9.0')) {
                    return true;
                }

                return $previousHandler($level, $message, $file, $line);
            });
        }
    }
}
