<?php

namespace App\Modules\Matches\Actions;

use App\Kernel\Support\ShowdownFormatHelper;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Pokepaste\Services\ShowdownReplayDamageParser;
use App\Modules\Pokepaste\Services\ShowdownReplayKoParser;
use App\Modules\Pokepaste\Services\ShowdownReplayLogFetcher;
use App\Modules\Pokepaste\Services\ShowdownReplayLogUrl;
use App\Modules\Pokepaste\Services\ShowdownReplayPlayerNamesParser;
use App\Modules\Pokepaste\Services\ShowdownReplaySelectedPokemonParser;
use App\Modules\Pokepaste\Services\ShowdownReplayWinnerParser;
use App\Modules\Pokepaste\Services\ShowdownUsernameNormalizer;
use App\Modules\Pokepaste\Services\SuggestP1TeamFromShowdownReplay;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ParseSetGameResultsFromReplaysAction
{
    public function __construct(
        private ShowdownReplayLogFetcher $logFetcher,
        private ShowdownReplayPlayerNamesParser $playerNamesParser,
        private ShowdownReplayWinnerParser $winnerParser,
        private ShowdownReplaySelectedPokemonParser $selectedParser,
        private ShowdownReplayKoParser $koParser,
        private ShowdownReplayDamageParser $damageParser,
        private SuggestP1TeamFromShowdownReplay $suggestP1Team,
    ) {}

    public function __invoke(Set $set): void
    {
        $this->parseWithWarnings($set);
    }

    /**
     * Parse every saved replay into per-game results and report the games that could not be read.
     *
     * Games whose replay slot is now empty are removed so the breakdown never shows stale games.
     *
     * @return array<int, string> Coach-facing problems keyed by game number
     */
    public function parseWithWarnings(Set $set): array
    {
        $set->loadMissing(['team1.user', 'team2.user']);
        $warnings = [];

        $slots = [
            1 => $set->replay1,
            2 => $set->replay2,
            3 => $set->replay3,
        ];

        $emptyGameNumbers = array_keys(array_filter(
            $slots,
            fn ($replayUrl): bool => ! is_string($replayUrl) || trim($replayUrl) === '',
        ));
        if ($emptyGameNumbers !== []) {
            SetGameResult::query()
                ->where('set_id', $set->id)
                ->whereIn('game_number', $emptyGameNumbers)
                ->delete();
        }

        foreach ($slots as $gameNumber => $replayUrl) {
            if (! is_string($replayUrl) || trim($replayUrl) === '') {
                continue;
            }

            try {
                $logUrl = ShowdownReplayLogUrl::resolveLogDownloadUrl($replayUrl);
                $logText = $this->logFetcher->fetch($logUrl);
            } catch (\Throwable $e) {
                Log::warning("SetGameResult: could not fetch replay {$replayUrl} for set {$set->id}: {$e->getMessage()}");
                $warnings[$gameNumber] = "Game {$gameNumber}: the replay could not be loaded from Showdown. Check the link is public and correct.";

                continue;
            }

            $playerNames = $this->playerNamesParser->parse($logText);
            if ($playerNames['errors'] !== []) {
                $warnings[$gameNumber] = "Game {$gameNumber}: the replay is missing its player names.";

                continue;
            }

            $p1TeamId = $this->suggestP1Team->suggest($set, $playerNames['p1'], $playerNames['p2']);
            if ($p1TeamId === null) {
                Log::warning("SetGameResult: could not resolve p1 team for replay slot {$gameNumber} on set {$set->id}");
                $warnings[$gameNumber] = "Game {$gameNumber}: the Showdown names ({$playerNames['p1']} vs {$playerNames['p2']}) don't match either coach's Showdown username. Add your Showdown username to your profile, then save the replays again.";

                continue;
            }

            $p2TeamId = $p1TeamId === (int) $set->team1_id ? (int) $set->team2_id : (int) $set->team1_id;

            $winnerParsed = $this->winnerParser->parse($logText);
            if ($winnerParsed['errors'] !== [] || $winnerParsed['is_tie']) {
                $winnerTeamId = null;
                $warnings[$gameNumber] = $winnerParsed['is_tie']
                    ? "Game {$gameNumber}: the replay ended in a tie."
                    : "Game {$gameNumber}: the replay has no winner. Was the game finished?";
            } else {
                $winnerTeamId = $this->resolveWinnerTeamId(
                    $set,
                    $p1TeamId,
                    $p2TeamId,
                    $winnerParsed['winner'],
                    $playerNames['p1'],
                    $playerNames['p2'],
                );
            }

            $selected = $this->selectedParser->parse($logText);
            $knockouts = $this->koParser->parse($logText);
            $damage = $this->damageParser->parse($logText);

            $p1Pokemon = $this->mapSpeciesToDexIds($selected['p1'], $p1TeamId, (int) $set->league_id);
            $p2Pokemon = $this->mapSpeciesToDexIds($selected['p2'], $p2TeamId, (int) $set->league_id);
            $p1Knockouts = $this->mapSpeciesToDexIds($knockouts['p1'], $p1TeamId, (int) $set->league_id);
            $p2Knockouts = $this->mapSpeciesToDexIds($knockouts['p2'], $p2TeamId, (int) $set->league_id);
            $p1Deaths = $this->mapSpeciesToDexIds($knockouts['p1Deaths'], $p1TeamId, (int) $set->league_id);
            $p2Deaths = $this->mapSpeciesToDexIds($knockouts['p2Deaths'], $p2TeamId, (int) $set->league_id);
            $p1Damage = $this->mapSpeciesToDexIdsForDamage($damage['p1'], $p1TeamId, (int) $set->league_id);
            $p2Damage = $this->mapSpeciesToDexIdsForDamage($damage['p2'], $p2TeamId, (int) $set->league_id);

            SetGameResult::updateOrCreate(
                ['set_id' => $set->id, 'game_number' => $gameNumber],
                [
                    'p1_team_id' => $p1TeamId,
                    'p2_team_id' => $p2TeamId,
                    'winner_team_id' => $winnerTeamId,
                    'p1_pokemon' => $p1Pokemon,
                    'p2_pokemon' => $p2Pokemon,
                    'p1_knockouts' => $p1Knockouts,
                    'p2_knockouts' => $p2Knockouts,
                    'p1_deaths' => $p1Deaths,
                    'p2_deaths' => $p2Deaths,
                    'p1_damage' => $p1Damage,
                    'p2_damage' => $p2Damage,
                ]
            );
        }

        Cache::forget("league:{$set->league_id}:kill_leaders");

        return $warnings;
    }

    private function resolveWinnerTeamId(Set $set, int $p1TeamId, int $p2TeamId, string $winnerName, ?string $p1ReplayName = null, ?string $p2ReplayName = null): ?int
    {
        $normalized = ShowdownUsernameNormalizer::normalize($winnerName);

        if ($normalized !== null && $normalized === ShowdownUsernameNormalizer::normalize($p1ReplayName)) {
            return $p1TeamId;
        }

        if ($normalized !== null && $normalized === ShowdownUsernameNormalizer::normalize($p2ReplayName)) {
            return $p2TeamId;
        }

        $p1Team = $p1TeamId === (int) $set->team1_id ? $set->team1 : $set->team2;
        $p1Username = ShowdownUsernameNormalizer::normalize($p1Team?->effectiveShowdownUsername());

        if ($normalized !== null && $p1Username !== null && $normalized === $p1Username) {
            return $p1TeamId;
        }

        return $p2TeamId;
    }

    /**
     * Map a species→damage map to pokedex_id→damage, resolving species against the team roster.
     * Species not found on the roster are silently skipped.
     *
     * @param  array<string, int>  $speciesDamage
     * @return array<int, int>
     */
    private function mapSpeciesToDexIdsForDamage(array $speciesDamage, int $teamId, int $leagueId): array
    {
        $roster = LeaguePokemon::query()
            ->where('drafted_by', $teamId)
            ->where('league_id', $leagueId)
            ->with('pokemon:id,name,nationaldex_id')
            ->get();

        $result = [];
        foreach ($speciesDamage as $raw => $damage) {
            $lp = $this->findRosterEntry((string) $raw, $roster);
            if ($lp?->pokedex_id !== null) {
                $dexId = (int) $lp->pokedex_id;
                $result[$dexId] = ($result[$dexId] ?? 0) + (int) $damage;
            }
        }

        return $result;
    }

    /**
     * Map species names (from |switch| lines) to pokedex_ids via the team's draft roster.
     * Species not found on the roster are silently skipped.
     *
     * @param  list<string>  $species
     * @return list<int>
     */
    private function mapSpeciesToDexIds(array $species, int $teamId, int $leagueId): array
    {
        $roster = LeaguePokemon::query()
            ->where('drafted_by', $teamId)
            ->where('league_id', $leagueId)
            ->with('pokemon:id,name,nationaldex_id')
            ->get();

        $dexIds = [];
        foreach ($species as $raw) {
            $lp = $this->findRosterEntry($raw, $roster);
            if ($lp?->pokedex_id !== null) {
                $dexIds[] = (int) $lp->pokedex_id;
            }
        }

        return $dexIds;
    }

    /**
     * First roster entry whose species matches, trying the exact form before its base
     * species (so Rotom-Wash matches a roster that lists only Rotom).
     *
     * @param  Collection<int, LeaguePokemon>  $roster
     */
    private function findRosterEntry(string $species, Collection $roster): ?LeaguePokemon
    {
        foreach (ShowdownFormatHelper::speciesRosterMatchKeys($species) as $key) {
            foreach ($roster as $lp) {
                foreach (array_filter([$lp->pokemon?->name, $lp->name]) as $name) {
                    if (ShowdownFormatHelper::speciesToMatchKey((string) $name) === $key) {
                        return $lp;
                    }
                }
            }
        }

        return null;
    }
}
