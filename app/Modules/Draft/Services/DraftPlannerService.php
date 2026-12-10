<?php

namespace App\Modules\Draft\Services;

use App\Kernel\Contracts\DraftPlannerOperations;
use App\Modules\Draft\Models\DraftPlan;
use App\Modules\Draft\Models\DraftWishlistItem;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\MatchPrep\Actions\BuildLeaguePokemonDraftPreviewAction;
use App\Modules\MatchPrep\Support\SpeedStatSystem;
use App\Modules\Pokedex\Actions\ReadSpeciesBattleProfilesAction;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DraftPlannerService implements DraftPlannerOperations
{
    public function __construct(
        private LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction,
        private BuildLeaguePokemonDraftPreviewAction $buildDraftPreview,
        private ReadSpeciesBattleProfilesAction $readBattleProfiles,
    ) {}

    public function pageProps(int $userId, int $leagueId): ?array
    {
        $league = League::query()->with('draftConfig')->findOrFail($leagueId);
        $team = $this->findTeam($userId, $leagueId);
        if ($team === null) {
            return null;
        }

        $pool = LeaguePokemon::query()
            ->where('league_id', $leagueId)
            ->with('pokemon')
            ->orderByDesc('cost')
            ->orderBy('name')
            ->get();

        $profiles = ($this->readBattleProfiles)(
            $pool->pluck('pokedex_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            $league->versionGroup(),
        );

        $built = ($this->buildDraftPreview)($pool, $profiles);
        $poolPayload = [];
        foreach ($pool->values() as $i => $lp) {
            $poolPayload[] = [
                ...$built[$i],
                'status' => match (true) {
                    (bool) $lp->banned => 'banned',
                    $lp->drafted_by !== null && (int) $lp->drafted_by === $team->id => 'mine',
                    $lp->drafted_by !== null => 'taken',
                    default => 'available',
                },
            ];
        }

        $draftConfig = $league->draftConfig;

        return [
            'leagueShell' => ($this->leagueDetailLayoutDataAction)($league),
            'team_id' => $team->id,
            'pool' => $poolPayload,
            'budget' => [
                'points' => (int) ($draftConfig?->draft_points ?? 0),
                'minimum_picks' => (int) ($draftConfig?->minimum_drafts ?? 0),
                'maximum_picks' => $draftConfig !== null && $draftConfig->enforce_round_count && $draftConfig->round_count !== null
                    ? (int) $draftConfig->round_count
                    : null,
            ],
            'plans' => DraftPlan::query()
                ->where('team_id', $team->id)
                ->orderByDesc('updated_at')
                ->get(['id', 'name', 'league_pokemon_ids', 'notes', 'updated_at'])
                ->map(fn (DraftPlan $plan): array => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'league_pokemon_ids' => array_map('intval', $plan->league_pokemon_ids ?? []),
                    'notes' => $plan->notes,
                    'updated_at' => $plan->updated_at?->toIso8601String(),
                ])
                ->all(),
            'max_plans' => DraftPlan::MaxPlansPerTeam,
            'speed_stat_system' => SpeedStatSystem::forLeague($league),
        ];
    }

    public function savePlan(int $userId, int $leagueId, ?int $planId, array $data): int
    {
        $team = $this->requireTeam($userId, $leagueId);

        $ids = array_values(array_unique(array_map('intval', $data['league_pokemon_ids'])));
        $inLeague = LeaguePokemon::query()->where('league_id', $leagueId)->whereIn('id', $ids)->count();
        if ($inLeague !== count($ids)) {
            throw ValidationException::withMessages(['league_pokemon_ids' => 'Every Pokémon in a plan must be in this league’s pool.']);
        }

        $attributes = [
            'name' => trim($data['name']),
            'league_pokemon_ids' => $ids,
            'notes' => $data['notes'] ?? null,
        ];

        if ($planId === null) {
            if (DraftPlan::query()->where('team_id', $team->id)->count() >= DraftPlan::MaxPlansPerTeam) {
                throw ValidationException::withMessages(['name' => 'You can keep up to '.DraftPlan::MaxPlansPerTeam.' plans. Delete one first.']);
            }

            return DraftPlan::query()->create(['team_id' => $team->id, ...$attributes])->id;
        }

        $plan = DraftPlan::query()->where('team_id', $team->id)->findOrFail($planId);
        $plan->update($attributes);

        return $plan->id;
    }

    public function deletePlan(int $userId, int $leagueId, int $planId): void
    {
        $team = $this->requireTeam($userId, $leagueId);

        DraftPlan::query()->where('team_id', $team->id)->findOrFail($planId)->delete();
    }

    public function copyPlanToWishlist(int $userId, int $leagueId, int $planId): int
    {
        $team = $this->requireTeam($userId, $leagueId);
        $plan = DraftPlan::query()->where('team_id', $team->id)->findOrFail($planId);

        $available = LeaguePokemon::query()
            ->where('league_id', $leagueId)
            ->whereIn('id', $plan->league_pokemon_ids ?? [])
            ->whereNull('drafted_by')
            ->where('banned', false)
            ->pluck('id')
            ->all();

        return DB::transaction(function () use ($team, $plan, $available): int {
            $existing = DraftWishlistItem::query()->where('team_id', $team->id)->pluck('league_pokemon_id')->map(fn ($id): int => (int) $id)->all();
            $nextSort = ((int) DraftWishlistItem::query()->where('team_id', $team->id)->max('sort_order')) + (count($existing) > 0 ? 1 : 0);

            $added = 0;
            foreach ($plan->league_pokemon_ids ?? [] as $leaguePokemonId) {
                $leaguePokemonId = (int) $leaguePokemonId;
                if (! in_array($leaguePokemonId, $available, true) || in_array($leaguePokemonId, $existing, true)) {
                    continue;
                }

                DraftWishlistItem::query()->create([
                    'team_id' => $team->id,
                    'league_pokemon_id' => $leaguePokemonId,
                    'sort_order' => $nextSort++,
                ]);
                $added++;
            }

            return $added;
        });
    }

    private function findTeam(int $userId, int $leagueId): ?Team
    {
        return Team::query()
            ->where('user_id', $userId)
            ->where('league_id', $leagueId)
            ->whereNull('dropped_at')
            ->first();
    }

    private function requireTeam(int $userId, int $leagueId): Team
    {
        $team = $this->findTeam($userId, $leagueId);
        abort_if($team === null, 403);

        return $team;
    }
}
