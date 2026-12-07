<?php

namespace App\Modules\MatchPrep\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\MatchPrep\Audit\MatchPrepModuleAuditor;
use Illuminate\Support\ServiceProvider;

class MatchPrepServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->app->make(ModuleAuditRegistry::class)
            ->register($this->app->make(MatchPrepModuleAuditor::class));
    }
}
