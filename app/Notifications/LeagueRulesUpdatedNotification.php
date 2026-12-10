<?php

namespace App\Notifications;

use App\Modules\League\Models\League;
use App\Modules\League\Models\LeagueRuleVersion;
use App\Notifications\Channels\DiscordChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class LeagueRulesUpdatedNotification extends Notification
{
    public function __construct(
        public readonly League $league,
        public readonly LeagueRuleVersion $version,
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
        $lines = collect($this->version->changes ?? [])
            ->take(15)
            ->map(fn (string $change): string => '• '.Str::limit($change, 180))
            ->implode("\n");

        $description = $lines !== '' ? $lines : 'The league rules were updated.';
        if ($this->version->note) {
            $description = Str::limit($this->version->note, 400)."\n\n".$description;
        }

        return [
            'embeds' => [
                [
                    'title' => "📜 Rules updated · {$this->league->name}",
                    'url' => route('leagues.rules', ['league' => $this->league->id]),
                    'description' => $description,
                    'color' => 0x0F766E,
                    'footer' => ['text' => "Version {$this->version->version} · VGC Draft"],
                ],
            ],
        ];
    }
}
