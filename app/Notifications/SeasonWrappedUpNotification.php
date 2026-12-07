<?php

namespace App\Notifications;

use App\Notifications\Channels\DiscordChannel;
use Illuminate\Notifications\Notification;

class SeasonWrappedUpNotification extends Notification
{
    /**
     * @param  list<string>  $seededTeamNames  only set when a playoff bracket was generated
     */
    public function __construct(
        public readonly string $leagueName,
        public readonly ?string $championTeamName,
        public readonly array $seededTeamNames,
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
        if ($this->championTeamName !== null) {
            return [
                'embeds' => [
                    [
                        'title' => "🏆 {$this->leagueName}: season complete",
                        'description' => "Every regular-season match is in. **{$this->championTeamName}** finishes first and is the league champion!\n\n[View standings]({$this->url})",
                        'color' => 0xFFC107,
                        'footer' => ['text' => 'VGC Draft'],
                    ],
                ],
            ];
        }

        $seeds = collect($this->seededTeamNames)
            ->map(fn (string $name, int $index): string => ($index + 1).". {$name}")
            ->join("\n");

        return [
            'embeds' => [
                [
                    'title' => "🏁 {$this->leagueName}: playoffs are set",
                    'description' => "Every regular-season match is in. The playoff bracket has been seeded from the final standings:\n\n{$seeds}\n\n[View the bracket]({$this->url})",
                    'color' => 0x4CAF50,
                    'footer' => ['text' => 'VGC Draft'],
                ],
            ],
        ];
    }
}
