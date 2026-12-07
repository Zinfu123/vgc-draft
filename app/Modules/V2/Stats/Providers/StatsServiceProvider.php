<?php

namespace App\Modules\V2\Stats\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\V2\Stats\Audit\StatsModuleAuditor;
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
