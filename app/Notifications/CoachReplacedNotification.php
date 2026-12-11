<?php

namespace App\Notifications;

use App\Notifications\Channels\DiscordChannel;
use Illuminate\Notifications\Notification;

class CoachReplacedNotification extends Notification
{
    public function __construct(
        public readonly string $leagueName,
        public readonly string $teamName,
        public readonly ?string $previousCoachName,
        public readonly string $newCoachName,
        public readonly string $url,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return [DiscordChannel::class];
    }

    /**
     * @return array{embeds: array<int, mixed>}
     */
    public function toDiscord(mixed $notifiable): array
    {
        $handover = $this->previousCoachName !== null
            ? "**{$this->newCoachName}** is taking over **{$this->teamName}** from {$this->previousCoachName}."
            : "**{$this->newCoachName}** is taking over **{$this->teamName}**.";

        return [
            'embeds' => [
                [
                    'title' => "🔄 {$this->leagueName}: new coach",
                    'description' => "{$handover}\nThe roster, record and remaining schedule carry over. Welcome aboard!\n\n[View the team]({$this->url})",
                    'color' => 0x2196F3,
                    'footer' => ['text' => 'VGC Draft'],
                ],
            ],
        ];
    }
}
