<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use App\Services\DatabaseFailoverService;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrap();

        // Conmutación inteligente de base de datos (Supabase <-> MySQL local)
        DatabaseFailoverService::ensureConnection();
    }
}
