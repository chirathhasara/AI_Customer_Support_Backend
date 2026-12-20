<?php

namespace App\Providers;

use App\Contracts\CustomerBillingProvider;
use App\Services\Billing\LocalDemoBillingProvider;
use App\Services\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext);
        $this->app->bind(CustomerBillingProvider::class, LocalDemoBillingProvider::class);
    }

    public function boot(): void
    {
        //
    }
}
