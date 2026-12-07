<?php

namespace App\Modules\V2\Pokepaste\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Modules\V2\Pokepaste\Audit\PokepasteModuleAuditor;
use Illuminate\Support\ServiceProvider;

class PokepasteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->app->make(ModuleAuditRegistry::class)
            ->register($this->app->make(PokepasteModuleAuditor::class));
    }
}
