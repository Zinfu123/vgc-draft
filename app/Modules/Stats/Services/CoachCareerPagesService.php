<?php

namespace App\Modules\Stats\Services;

use App\Kernel\Contracts\CoachCareerPages;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Shared\Actions\LogoToUrlAction;
use App\Modules\Stats\Actions\ReadCoachCareerRecordsAction;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\Cache;

class CoachCareerPagesService implements CoachCareerPages
{
    public function __construct(
        private ReadCoachCareerRecordsAction $readCareerRecords,
    ) {}

    public function indexPageProps(): array
    {
        return [
            'coaches' => Cache::remember('coaches:career-leaderboard', now()->addMinutes(10), fn (): array => $this->leaderboardRows()),
        ];
    }

    public function showPageProps(int $userId): ?array
    {
        $user = User::query()->find($userId, ['id', 'name', 'discord_avatar_url', 'showdown_username']);
        if ($user === null) {
            return null;
        }

        $data = ($this->readCareerRecords)([$userId]);
        if ($data['teams']->isEmpty()) {
            return null;
        }

        $logoAction = new LogoToUrlAction;
        $seasons = $data['teams']
            ->map(function (Team $team) use ($data, $logoAction, $userId): array {
                /** @var League $league */
                $league = $data['leagues']->get($team->league_id);
                $record = $data['team_records'][$team->id];

                return [
                    'team_id' => $team->id,
                    'team_name' => $team->name,
                    'team_logo' => $team->logo !== null ? $logoAction->logoToUrl($team->logo) : null,
                    'league_id' => $league->id,
                    'league_name' => $league->name,
                    'league_status' => $league->status instanceof LeagueStatus ? $league->status->label() : (LeagueStatus::tryFrom((int) $league->status)?->label() ?? ''),
                    'champion' => (int) $league->winner === $userId,
                    'dropped' => $team->dropped_at !== null,
                    'started_at' => $league->created_at?->toDateString(),
                    ...$record,
                ];
            })
            ->sortByDesc('started_at')
            ->values()
            ->all();

        $totals = $this->sumRecords(array_values(array_intersect_key($data['team_records'], $data['teams']->all())));

        $headToHead = $data['head_to_head'][$userId] ?? [];
        $opponentNames = $headToHead === [] ? collect() : User::query()->whereIn('id', array_keys($headToHead))->pluck('name', 'id');
        $headToHeadRows = collect($headToHead)
            ->map(fn (array $record, int $opponentId): array => [
                'user_id' => $opponentId,
                'name' => (string) ($opponentNames[$opponentId] ?? 'Unknown coach'),
                ...$record,
            ])
            ->sortByDesc(fn (array $row): int => $row['wins'] + $row['losses'])
            ->values()
            ->all();

        $usage = $data['pokemon_usage'][$userId] ?? [];
        uasort($usage, fn (array $a, array $b): int => [$b['games'], $b['kills']] <=> [$a['games'], $a['kills']]);
        $usage = array_slice($usage, 0, 12, true);
        $dex = $usage === [] ? collect() : Pokedex::query()->whereIn('id', array_keys($usage))->get(['id', 'name', 'sprite_url', 'type1', 'type2'])->keyBy('id');
        $topPokemon = [];
        foreach ($usage as $dexId => $row) {
            $mon = $dex->get($dexId);
            if ($mon === null) {
                continue;
            }
            $topPokemon[] = [
                'pokedex_id' => $dexId,
                'name' => $mon->name,
                'sprite_url' => $mon->sprite_url,
                'type1' => $mon->type1,
                'type2' => $mon->type2,
                ...$row,
            ];
        }

        return [
            'coach' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->discord_avatar_url,
                'showdown_username' => $user->showdown_username,
            ],
            'totals' => [
                ...$totals,
                'seasons' => count($seasons),
                'titles' => count(array_filter($seasons, fn (array $s): bool => $s['champion'])),
            ],
            'seasons' => $seasons,
            'head_to_head' => $headToHeadRows,
            'top_pokemon' => $topPokemon,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaderboardRows(): array
    {
        $data = ($this->readCareerRecords)();

        $byUser = $data['teams']->groupBy('user_id');
        $users = $byUser->isEmpty() ? collect() : User::query()->whereIn('id', $byUser->keys())->get(['id', 'name', 'discord_avatar_url'])->keyBy('id');

        return $byUser
            ->map(function ($teams, $userId) use ($data, $users): ?array {
                $user = $users->get((int) $userId);
                if ($user === null) {
                    return null;
                }

                $totals = $this->sumRecords($teams->map(fn (Team $team): array => $data['team_records'][$team->id])->values()->all());
                $titles = $teams->filter(fn (Team $team): bool => (int) ($data['leagues']->get($team->league_id)?->winner) === (int) $userId)->count();

                return [
                    'user_id' => (int) $userId,
                    'name' => $user->name,
                    'avatar_url' => $user->discord_avatar_url,
                    'seasons' => $teams->count(),
                    'titles' => $titles,
                    ...$totals,
                ];
            })
            ->filter()
            ->sortByDesc(fn (array $row): array => [$row['titles'], $row['set_wins'], $row['set_win_rate'] ?? 0])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{set_wins: int, set_losses: int, game_wins: int, game_losses: int, kills: int, faints: int}>  $records
     * @return array{set_wins: int, set_losses: int, game_wins: int, game_losses: int, kills: int, faints: int, set_win_rate: float|null, game_win_rate: float|null}
     */
    private function sumRecords(array $records): array
    {
        $sum = ['set_wins' => 0, 'set_losses' => 0, 'game_wins' => 0, 'game_losses' => 0, 'kills' => 0, 'faints' => 0];
        foreach ($records as $record) {
            foreach ($sum as $key => $value) {
                $sum[$key] = $value + $record[$key];
            }
        }

        $sets = $sum['set_wins'] + $sum['set_losses'];
        $games = $sum['game_wins'] + $sum['game_losses'];

        return [
            ...$sum,
            'set_win_rate' => $sets > 0 ? round($sum['set_wins'] / $sets * 100, 1) : null,
            'game_win_rate' => $games > 0 ? round($sum['game_wins'] / $games * 100, 1) : null,
        ];
    }
}
