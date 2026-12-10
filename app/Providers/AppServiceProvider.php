<?php

namespace App\Providers;

use App\Kernel\Audit\ModuleAuditRegistry;
use App\Kernel\Contracts\CalendarOperations;
use App\Kernel\Contracts\CoachCareerPages;
use App\Kernel\Contracts\DashboardOperations;
use App\Kernel\Contracts\DraftOperations;
use App\Kernel\Contracts\DraftPlannerOperations;
use App\Kernel\Contracts\LeagueHealthOperations;
use App\Kernel\Contracts\LeagueOperations;
use App\Kernel\Contracts\LeaguePoolAdminOperations;
use App\Kernel\Contracts\LeaguePoolPages;
use App\Kernel\Contracts\LeagueRulesOperations;
use App\Kernel\Contracts\MatchPrepOperations;
use App\Kernel\Contracts\MatchSetOperations;
use App\Kernel\Contracts\OverdueMatchOperations;
use App\Kernel\Contracts\PlayoffsOperations;
use App\Kernel\Contracts\PokedexPages;
use App\Kernel\Contracts\PokepasteOperations;
use App\Kernel\Contracts\PoolOperations;
use App\Kernel\Contracts\PoolTemplateOperations;
use App\Kernel\Contracts\SeasonWrapUpOperations;
use App\Kernel\Contracts\ShowdownFormatter;
use App\Kernel\Contracts\TeamCoveragePlanner;
use App\Kernel\Contracts\TeamOperations;
use App\Kernel\Contracts\TradeOperations;
use App\Kernel\Contracts\UsageStatsPages;
use App\Kernel\Support\ShowdownFormatterService;
use App\Listeners\SuppressNotificationsInDev;
use App\Models\User;
use App\Modules\Calendar\Services\CalendarOperationsService;
use App\Modules\Dashboard\Services\DashboardOperationsService;
use App\Modules\Draft\Services\DraftOperationsService;
use App\Modules\Draft\Services\DraftPlannerService;
use App\Modules\League\Models\League;
use App\Modules\League\Services\LeagueHealthService;
use App\Modules\League\Services\LeagueOperationsService;
use App\Modules\League\Services\LeaguePoolAdminService;
use App\Modules\League\Services\LeaguePoolPagesService;
use App\Modules\League\Services\LeagueRulesService;
use App\Modules\League\Services\PoolTemplateOperationsService;
use App\Modules\League\Services\SeasonWrapUpService;
use App\Modules\Matches\Services\MatchSetOperationsService;
use App\Modules\Matches\Services\OverdueMatchService;
use App\Modules\Matches\Services\PoolOperationsService;
use App\Modules\MatchPrep\Services\MatchPrepOperationsService;
use App\Modules\Playoffs\Services\PlayoffsOperationsService;
use App\Modules\Pokedex\Services\PokedexPagesService;
use App\Modules\Pokepaste\Services\PokepasteOperationsService;
use App\Modules\Stats\Services\CoachCareerPagesService;
use App\Modules\Stats\Services\UsageStatsPagesService;
use App\Modules\TeamCoverage\Services\TeamCoveragePlannerService;
use App\Modules\Teams\Services\TeamOperationsService;
use App\Modules\Trade\Services\TradeOperationsService;
use App\Policies\LeaguePolicy;
use App\Support\CleanupInvalidViteHotFile;
use App\Support\RequestQueryStats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ModuleAuditRegistry::class);
        $this->app->scoped(RequestQueryStats::class);
        $this->app->singleton(ShowdownFormatter::class, ShowdownFormatterService::class);
        $this->app->singleton(PokedexPages::class, PokedexPagesService::class);
        $this->app->singleton(DraftOperations::class, DraftOperationsService::class);
        $this->app->singleton(CoachCareerPages::class, CoachCareerPagesService::class);
        $this->app->singleton(DraftPlannerOperations::class, DraftPlannerService::class);
        $this->app->singleton(LeagueOperations::class, LeagueOperationsService::class);
        $this->app->singleton(MatchSetOperations::class, MatchSetOperationsService::class);
        $this->app->singleton(PlayoffsOperations::class, PlayoffsOperationsService::class);
        $this->app->singleton(PoolOperations::class, PoolOperationsService::class);
        $this->app->singleton(TeamCoveragePlanner::class, TeamCoveragePlannerService::class);
        $this->app->singleton(TeamOperations::class, TeamOperationsService::class);
        $this->app->singleton(TradeOperations::class, TradeOperationsService::class);
        $this->app->singleton(OverdueMatchOperations::class, OverdueMatchService::class);
        $this->app->singleton(SeasonWrapUpOperations::class, SeasonWrapUpService::class);
        $this->app->singleton(LeagueHealthOperations::class, LeagueHealthService::class);
        $this->app->singleton(LeagueRulesOperations::class, LeagueRulesService::class);
        $this->app->singleton(PoolTemplateOperations::class, PoolTemplateOperationsService::class);
        $this->app->singleton(PokepasteOperations::class, PokepasteOperationsService::class);
        $this->app->singleton(MatchPrepOperations::class, MatchPrepOperationsService::class);
        $this->app->singleton(DashboardOperations::class, DashboardOperationsService::class);
        $this->app->singleton(CalendarOperations::class, CalendarOperationsService::class);
        $this->app->singleton(UsageStatsPages::class, UsageStatsPagesService::class);
        $this->app->singleton(LeaguePoolPages::class, LeaguePoolPagesService::class);
        $this->app->singleton(LeaguePoolAdminOperations::class, LeaguePoolAdminService::class);

        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        CleanupInvalidViteHotFile::deleteIfInvalid(
            $this->app->isLocal(),
            public_path('hot'),
        );

        Model::automaticallyEagerLoadRelationships();

        DB::listen(fn (QueryExecuted $query) => $this->app->make(RequestQueryStats::class)->record($query->time));

        Gate::policy(League::class, LeaguePolicy::class);

        Gate::define('site-admin', fn (User $user): bool => in_array(strtolower((string) $user->email), array_map('strtolower', config('app.site_admin_emails', [])), true)
            || ($user->discord_id !== null && in_array((string) $user->discord_id, config('app.site_admin_discord_ids', []), true)));

        Gate::define('manage-pool-templates', fn (User $user): bool => $user->can('site-admin'));

        Event::listen(SocialiteWasCalled::class, \SocialiteProviders\Discord\DiscordExtendSocialite::class);

        Event::listen(NotificationSending::class, SuppressNotificationsInDev::class);
    }
}
