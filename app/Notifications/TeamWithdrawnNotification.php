<?php

namespace App\Notifications;

use App\Notifications\Channels\DiscordChannel;
use Illuminate\Notifications\Notification;

class TeamWithdrawnNotification extends Notification
{
    public function __construct(
        public readonly string $leagueName,
        public readonly string $teamName,
        public readonly ?string $coachName,
        public readonly int $forfeitCount,
        public readonly bool $playedSetsKept,
        public readonly bool $playoffWalkover,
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
        $coach = $this->coachName !== null ? " ({$this->coachName})" : '';
        $lines = ["**{$this->teamName}**{$coach} has withdrawn from the league."];

        if ($this->forfeitCount > 0) {
            $matches = $this->forfeitCount === 1 ? 'match' : 'matches';
            $lines[] = "{$this->forfeitCount} {$matches} against them now count as forfeit wins for their opponents.";
        }

        $lines[] = $this->playedSetsKept
            ? 'Matches already played against them stand as played.'
            : 'Matches already played against them were changed to forfeit wins for their opponents.';

        if ($this->playoffWalkover) {
            $lines[] = 'Their playoff opponent advances by walkover.';
        }

        $lines[] = 'Their Pokémon are back in the free agency pool.';
        $lines[] = "\n[View standings]({$this->url})";

        return [
            'embeds' => [
                [
                    'title' => "🚪 {$this->leagueName}: team withdrawn",
                    'description' => implode("\n", $lines),
                    'color' => 0x9E9E9E,
                    'footer' => ['text' => 'VGC Draft'],
                ],
            ],
        ];
    }
}
