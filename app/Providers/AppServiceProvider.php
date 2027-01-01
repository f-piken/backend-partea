<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Pemilik dan Super Admin memperoleh akses penuh aplikasi.
        // Batasan hierarki pengelolaan akun/role tetap ditegakkan di controller.
        Gate::before(function ($user, string $ability) {
            if ($user->hasAnyRole(['Super Admin', 'Pemilik'])) {
                return true;
            }

            return null;
        });
    }
}
