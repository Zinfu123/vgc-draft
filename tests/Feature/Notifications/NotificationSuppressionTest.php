<?php

use App\Modules\League\Models\League;
use App\Notifications\DraftStartedNotification;
use Illuminate\Support\Facades\Http;

function notifiableLeague(): League
{
    return new League([
        'name' => 'Suppression Test League',
        'discord_webhook_url' => 'https://discord.com/api/webhooks/123/abc',
    ]);
}

it('suppresses notifications on staging by default', function () {
    Http::fake();
    $this->app['env'] = 'staging';
    config(['notifications.enabled' => null]);

    $league = notifiableLeague();
    $league->notify(new DraftStartedNotification($league));

    Http::assertNothingSent();
});

it('sends notifications on staging when the flag is enabled', function () {
    Http::fake();
    $this->app['env'] = 'staging';
    config(['notifications.enabled' => true]);

    $league = notifiableLeague();
    $league->notify(new DraftStartedNotification($league));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'discord.com'));
});

it('sends notifications in production by default', function () {
    Http::fake();
    $this->app['env'] = 'production';
    config(['notifications.enabled' => null]);

    $league = notifiableLeague();
    $league->notify(new DraftStartedNotification($league));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'discord.com'));
});

it('suppresses notifications when explicitly disabled in production', function () {
    Http::fake();
    $this->app['env'] = 'production';
    config(['notifications.enabled' => false]);

    $league = notifiableLeague();
    $league->notify(new DraftStartedNotification($league));

    Http::assertNothingSent();
});
