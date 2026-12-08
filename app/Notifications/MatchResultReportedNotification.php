<?php

namespace App\Notifications;

use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;
use App\Notifications\Channels\DiscordChannel;
use Illuminate\Notifications\Notification;

/**
 * Pings the opponent to confirm a score the other coach entered by hand.
 */
class MatchResultReportedNotification extends Notification
{
    public function __construct(
        public readonly Set $set,
        public readonly Team $reporter,
        public readonly Team $opponent,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return [DiscordChannel::class];
    }

    /**
     * @return array{content: string, embeds: array<int, mixed>}
     */
    public function toDiscord(mixed $notifiable): array
    {
        $opponentUser = $this->opponent->user;
        $mention = $opponentUser?->discord_id ? "<@{$opponentUser->discord_id}>" : ($opponentUser->name ?? $this->opponent->name);

        $team1Name = $this->set->team1?->name ?? 'Team 1';
        $team2Name = $this->set->team2?->name ?? 'Team 2';
        $matchUrl = route('sets.show', ['set_id' => $this->set->id]);

        return [
            'content' => $mention,
            'embeds' => [
                [
                    'title' => '📝 Confirm match result',
                    'description' => "**{$this->reporter->name}** reported **{$team1Name}** {$this->set->reported_team1_score} — {$this->set->reported_team2_score} **{$team2Name}**.\n\n[Confirm or correct it]({$matchUrl}). It counts automatically after 24 hours.",
                    'color' => 0x5865F2,
                    'footer' => ['text' => "Round {$this->set->round} · VGC Draft"],
                ],
            ],
        ];
    }
}
