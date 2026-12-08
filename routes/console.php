<?php

use App\Jobs\RebuildPokemonUsageStatsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new RebuildPokemonUsageStatsJob)
    ->name('rebuild-pokemon-usage-stats')
    ->dailyAt('05:00')
    ->withoutOverlapping(180);

Schedule::command('stats:sync-showdown-vgc-usage')
    ->name('sync-showdown-vgc-usage')
    ->dailyAt('06:15')
    ->withoutOverlapping(600);

Schedule::command('matches:notify-unplayed')
    ->name('matches-notify-unplayed')
    ->dailyAt('23:59')
    ->timezone('America/New_York')
    ->withoutOverlapping(5);

Schedule::command('draft:start-scheduled')
    ->name('draft-start-scheduled')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

Schedule::command('leagues:start-scheduled-regular-season')
    ->name('leagues-start-scheduled-regular-season')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

Schedule::command('draft:tick-timers')
    ->name('draft-tick-timers')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->skip(fn () => ! \App\Modules\Draft\Models\Draft::query()
        ->join('draft_config', 'draft_config.league_id', '=', 'drafts.league_id')
        ->whereIn('drafts.status', [1, 2])
        ->where('draft_config.pick_timer_enabled', true)
        ->exists());

Schedule::command('matches:flag-overdue')
    ->name('matches-flag-overdue')
    ->dailyAt('00:30')
    ->timezone('America/New_York')
    ->withoutOverlapping(10);

Schedule::command('matches:confirm-reported-results')
    ->name('matches-confirm-reported-results')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);

Schedule::command('leagues:wrap-up-seasons')
    ->name('leagues-wrap-up-seasons')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);
