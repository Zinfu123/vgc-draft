<?php

use App\Jobs\PostDiscordWebhookJob;
use App\Modules\League\Models\League;
use App\Notifications\DraftStartedNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function queuedWebhookLeague(): League
{
    return new League([
        'name' => 'Queue Test League',
        'discord_webhook_url' => 'https://discord.com/api/webhooks/123/abc',
    ]);
}

it('queues the discord post with the message built at notify time', function () {
    Queue::fake();
    Http::fake();
    config(['notifications.enabled' => true]);

    $league = queuedWebhookLeague();
    $league->notify(new DraftStartedNotification($league));

    Http::assertNothingSent();
    Queue::assertPushed(PostDiscordWebhookJob::class, fn (PostDiscordWebhookJob $job): bool => $job->webhookUrl === 'https://discord.com/api/webhooks/123/abc'
        && str_contains((string) json_encode($job->message), 'Queue Test League'));
});

it('posts the message to the webhook when the job runs', function () {
    Http::fake(['discord.com/*' => Http::response(null, 204)]);

    (new PostDiscordWebhookJob('https://discord.com/api/webhooks/123/abc', ['content' => 'hello']))->handle();

    Http::assertSent(fn ($request) => $request->url() === 'https://discord.com/api/webhooks/123/abc'
        && $request['content'] === 'hello');
});

it('throws so the queue retries when discord rate limits or fails', function (int $status) {
    Http::fake(['discord.com/*' => Http::response(null, $status)]);

    (new PostDiscordWebhookJob('https://discord.com/api/webhooks/123/abc', ['content' => 'hello']))->handle();
})->with([429, 500, 503])->throws(RuntimeException::class);

it('does not retry when discord rejects the webhook', function () {
    Http::fake(['discord.com/*' => Http::response(null, 404)]);

    (new PostDiscordWebhookJob('https://discord.com/api/webhooks/123/abc', ['content' => 'hello']))->handle();

    Http::assertSentCount(1);
});

it('survives queue serialization', function () {
    $job = new PostDiscordWebhookJob('https://discord.com/api/webhooks/123/abc', ['embeds' => [['title' => 'Hi']]]);

    $restored = unserialize(serialize($job));

    expect($restored->webhookUrl)->toBe('https://discord.com/api/webhooks/123/abc')
        ->and($restored->message)->toBe(['embeds' => [['title' => 'Hi']]]);
});
