<?php

namespace App\Modules\Matches\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\Matches\Audit\MatchesModuleAuditor;
use Illuminate\Support\ServiceProvider;

class MatchesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->app->make(ModuleAuditRegistry::class)
            ->register($this->app->make(MatchesModuleAuditor::class));
    }
}
