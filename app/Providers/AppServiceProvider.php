<?php

namespace App\Providers;

use App\Services\Ofertare\Setari;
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
        // Setările salvate din interfață suprascriu config/ofertare.php.
        Setari::aplica();
        //
    }
}
