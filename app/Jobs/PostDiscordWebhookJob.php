<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Posts an already-built Discord message to a webhook from the queue, so the person
 * who triggered it doesn't wait on Discord. Rate limits and Discord outages are retried.
 */
class PostDiscordWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(
        public readonly string $webhookUrl,
        public readonly array $message,
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(): void
    {
        $response = Http::timeout(10)->post($this->webhookUrl, $this->message);

        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException("Discord webhook returned HTTP {$response->status()}.");
        }
    }
}
