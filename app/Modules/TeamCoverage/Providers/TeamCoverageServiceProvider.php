<?php

namespace App\Modules\TeamCoverage\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\TeamCoverage\Audit\TeamCoverageModuleAuditor;
use Illuminate\Support\ServiceProvider;

class TeamCoverageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->app->make(ModuleAuditRegistry::class)
            ->register($this->app->make(TeamCoverageModuleAuditor::class));
    }
}
