<?php

namespace App\Modules\Stats\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\Stats\Audit\StatsModuleAuditor;
use Illuminate\Support\ServiceProvider;

class StatsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->app->make(ModuleAuditRegistry::class)
            ->register($this->app->make(StatsModuleAuditor::class));
    }
}
