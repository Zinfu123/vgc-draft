<?php

namespace App\Notifications\Channels;

use App\Jobs\PostDiscordWebhookJob;
use Illuminate\Notifications\Notification;

class DiscordReplayChannel
{
    public function send(mixed $notifiable, Notification $notification): void
    {
        $webhookUrl = $notifiable->routeNotificationFor('discordReplay', $notification);

        if (! $webhookUrl) {
            return;
        }

        /** @var array{content?: string, embeds?: array<int, mixed>} $message */
        $message = $notification->toDiscord($notifiable);

        // The message is built now, from the state at notify time; only the HTTP post is queued.
        PostDiscordWebhookJob::dispatch($webhookUrl, $message);
    }
}
