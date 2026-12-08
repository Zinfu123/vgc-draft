<?php

namespace App\Notifications;

use App\Modules\Matches\Models\Set;
use App\Notifications\Channels\DiscordChannel;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class OverdueMatchesDigestNotification extends Notification
{
    /**
     * @param  Collection<int, array{set: Set, deadline: CarbonImmutable|null}>  $overdueSets
     * @param  list<string>  $adminDiscordIds
     */
    public function __construct(
        public readonly Collection $overdueSets,
        public readonly array $adminDiscordIds,
        public readonly string $adminUrl,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return [DiscordChannel::class];
    }

    /**
     * @return array{content?: string, embeds: array<int, mixed>}
     */
    public function toDiscord(mixed $notifiable): array
    {
        $lines = $this->overdueSets->map(function (array $row): string {
            $set = $row['set'];
            $due = $row['deadline']?->format('M j') ?? 'unknown';
            $matchUrl = route('sets.show', ['set_id' => $set->id]);

            return "• Round {$set->round}: **{$this->teamLabel($set->team1)}** vs **{$this->teamLabel($set->team2)}** (due {$due}) — [View match]({$matchUrl})";
        })->join("\n");

        $message = [
            'embeds' => [
                [
                    'title' => "🚩 {$this->overdueSets->count()} overdue ".($this->overdueSets->count() === 1 ? 'match' : 'matches'),
                    'description' => "These matches are past their deadline and grace period. Admins can award a forfeit or extend the deadline from the [overdue matches page]({$this->adminUrl}).\n\n{$lines}",
                    'color' => 0xE53935,
                    'footer' => ['text' => 'VGC Draft'],
                ],
            ],
        ];

        if ($this->adminDiscordIds !== []) {
            $message['content'] = collect($this->adminDiscordIds)->map(fn (string $id): string => "<@{$id}>")->join(' ');
        }

        return $message;
    }

    private function teamLabel(mixed $team): string
    {
        $user = $team?->user;

        if ($user?->discord_id) {
            return "{$team->name} (<@{$user->discord_id}>)";
        }

        return $team?->name ?? 'Unknown';
    }
}
