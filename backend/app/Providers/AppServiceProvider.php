<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Iam\Services\TotpService;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext());
        $this->app->singleton(TotpService::class, fn () => new TotpService());
        $this->app->singleton(AuditLogger::class, fn () => new AuditLogger());
    }

    public function boot(): void
    {
        //
    }
}
