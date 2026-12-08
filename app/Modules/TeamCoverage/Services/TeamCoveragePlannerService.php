<?php

namespace App\Modules\TeamCoverage\Services;

use App\Kernel\Contracts\TeamCoveragePlanner;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\PokedexFilterService;
use App\Modules\Pokedex\Services\PokemonVersionReader;
use App\Modules\Pokedex\Services\TypeEffectivenessTable;
use App\Modules\Teams\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TeamCoveragePlannerService implements TeamCoveragePlanner
{
    public function __construct(
        private PokedexFilterService $pokedexFilterService,
        private PokemonVersionReader $versionReader,
    ) {}

    /**
     * @return array{versionGroups: mixed, defaultVersionSlug: string, typeOrder: list<string>, myTeams: list<array{id: int, name: string, league_id: int, league_name: string, opponents: list<array{id: int, name: string}>}>}
     */
    public function showProps(int $userId): array
    {
        $versionGroups = VersionGroup::query()
            ->orderByDesc('sort_order')
            ->get(['id', 'slug', 'name', 'generation', 'sort_order']);

        $defaultSlug = (string) config('pokemon.default_version_group_slug');
        $selectedGroup = $versionGroups->firstWhere('slug', $defaultSlug)
            ?? $versionGroups->first();

        $ownTeams = Team::query()
            ->where('user_id', $userId)
            ->notDropped()
            ->whereHas('league')
            ->with('league:id,name')
            ->orderByDesc('league_id')
            ->orderBy('name')
            ->get();

        $opponentsByLeague = Team::query()
            ->whereIn('league_id', $ownTeams->pluck('league_id')->unique()->all())
            ->where('user_id', '!=', $userId)
            ->notDropped()
            ->orderBy('name')
            ->get(['id', 'name', 'league_id'])
            ->groupBy('league_id');

        $myTeams = $ownTeams
            ->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => (string) $team->name,
                'league_id' => (int) $team->league_id,
                'league_name' => (string) ($team->league?->name ?? ''),
                'opponents' => ($opponentsByLeague->get($team->league_id) ?? collect())
                    ->map(fn (Team $opponent): array => ['id' => $opponent->id, 'name' => (string) $opponent->name])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        return [
            'versionGroups' => $versionGroups,
            'defaultVersionSlug' => $selectedGroup?->slug ?? $defaultSlug,
            'typeOrder' => TypeEffectivenessTable::TYPE_ORDER,
            'myTeams' => $myTeams,
        ];
    }

    /**
     * @param  array{search?: string|null, type1?: string|null, type2?: string|null, generation?: int|null, per_page?: int}  $validated
     */
    public function searchPokedex(int $perPage, array $validated): LengthAwarePaginator
    {
        return $this->pokedexFilterService->paginate($perPage, [
            'search' => isset($validated['search']) ? trim((string) $validated['search']) : '',
            'type1' => isset($validated['type1']) ? trim((string) $validated['type1']) : '',
            'type2' => isset($validated['type2']) ? trim((string) $validated['type2']) : '',
            'generation' => $validated['generation'] ?? null,
        ], null);
    }

    /**
     * @return array{pokemon: array{id: int, name: string, sprite_url: string|null, type1: string, type2: string|null}, game: array{slug: string, name: string, type1: string|null, type2: string|null}|null, abilities: list<array<string, mixed>>, learnset: list<array<string, mixed>>}
     */
    public function learnsetPayload(int $pokedexId, ?string $gameSlug): array
    {
        $pokedex = Pokedex::query()->findOrFail($pokedexId);

        $requestedSlug = is_string($gameSlug) && $gameSlug !== ''
            ? $gameSlug
            : (string) config('pokemon.default_version_group_slug');

        $selectedGroup = VersionGroup::query()->where('slug', $requestedSlug)->first();
        if ($selectedGroup === null) {
            return [
                'pokemon' => [
                    'id' => $pokedex->id,
                    'name' => $pokedex->name,
                    'sprite_url' => $pokedex->sprite_url,
                    'type1' => $pokedex->type1,
                    'type2' => $pokedex->type2,
                ],
                'game' => null,
                'abilities' => [],
                'learnset' => [],
            ];
        }

        $abilitiesPayload = [];
        $learnsetDisplay = [];
        $gameType1 = null;
        $gameType2 = null;

        $versionData = $this->versionReader->versionData($pokedex->id, (int) $selectedGroup->id);
        if ($versionData !== null) {
            $gameType1 = $versionData->type1;
            $gameType2 = $versionData->type2;
            $abilitiesPayload = $this->versionReader->abilities($pokedex->id, (int) $selectedGroup->id);
            $learnsetDisplay = $this->versionReader->learnset($pokedex->id, (int) $selectedGroup->id);
        }

        return [
            'pokemon' => [
                'id' => $pokedex->id,
                'name' => $pokedex->name,
                'sprite_url' => $pokedex->sprite_url,
                'type1' => $pokedex->type1,
                'type2' => $pokedex->type2,
            ],
            'game' => [
                'slug' => $selectedGroup->slug,
                'name' => $selectedGroup->name,
                'type1' => $gameType1,
                'type2' => $gameType2,
            ],
            'abilities' => $abilitiesPayload,
            'learnset' => $learnsetDisplay,
        ];
    }

    /**
     * @return array{team_id: int, team_name: string, league_id: int, version_group_slug: string, slots: list<array<string, mixed>>}
     */
    public function rosterPayload(int $teamId): array
    {
        $team = Team::query()->findOrFail($teamId);
        $league = $team->league;
        $versionGroup = $league?->versionGroup();

        if ($versionGroup === null) {
            $versionGroup = VersionGroup::query()
                ->where('slug', (string) config('pokemon.default_version_group_slug'))
                ->first();
        }

        $slug = $versionGroup?->slug ?? (string) config('pokemon.default_version_group_slug');

        /** @var \Illuminate\Database\Eloquent\Collection<int, LeaguePokemon> $roster */
        $roster = LeaguePokemon::query()
            ->where('drafted_by', $team->id)
            ->where('league_id', $team->league_id)
            ->with('pokemon')
            ->orderByDesc('cost')
            ->orderBy('name')
            ->get();

        $dexIds = $roster->pluck('pokedex_id')->filter()->unique()->values()->all();

        if ($versionGroup !== null && $dexIds !== []) {
            $gameDataByDexId = PokemonVersionData::query()
                ->whereIn('pokedex_id', $dexIds)
                ->where('version_group_id', $versionGroup->id)
                ->get()
                ->keyBy('pokedex_id');
        } else {
            $gameDataByDexId = collect();
        }

        $slots = [];
        foreach ($roster as $lp) {
            $dex = $lp->pokemon;
            $gameData = $dex !== null ? $gameDataByDexId->get($dex->id) : null;

            $type1 = $gameData?->type1 ?? $dex?->type1;
            $type2 = $gameData?->type2 ?? $dex?->type2;

            $slots[] = [
                'league_pokemon_id' => $lp->id,
                'pokedex_id' => $dex?->id,
                'name' => (string) ($lp->name ?: ($dex?->name ?? '')),
                'sprite_url' => $dex?->sprite_url,
                'cost' => (int) $lp->cost,
                'type1' => $type1,
                'type2' => $type2,
            ];
        }

        return [
            'team_id' => $team->id,
            'team_name' => (string) $team->name,
            'league_id' => $team->league_id,
            'version_group_slug' => $slug,
            'slots' => $slots,
        ];
    }
}
