<?php

namespace App\Modules\V2\MatchPrep\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\V2\MatchPrep\Audit\MatchPrepModuleAuditor;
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
