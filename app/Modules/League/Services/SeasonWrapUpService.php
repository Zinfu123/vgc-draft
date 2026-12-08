<?php

namespace App\Modules\League\Services;

use App\Enums\Playoffs\PlayoffFormat;
use App\Enums\Playoffs\PlayoffStatus;
use App\Kernel\Contracts\SeasonWrapUpOperations;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Services\PlayoffBracketService;
use App\Notifications\SeasonWrappedUpNotification;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SeasonWrapUpService implements SeasonWrapUpOperations
{
    public function __construct(
        private PlayoffBracketService $playoffBracketService,
    ) {}

    public function wrapUpCompletedSeasons(): array
    {
        $outcomes = [];

        $leagues = League::query()
            ->where('status', LeagueStatus::RegularSeason->value)
            ->get();

        foreach ($leagues as $league) {
            if (! $this->regularSeasonIsComplete($league)) {
                continue;
            }

            $outcomes[$league->id] = $league->playoffs_enabled
                ? $this->startPlayoffs($league)
                : $this->finalize($league);
        }

        return $outcomes;
    }

    private function regularSeasonIsComplete(League $league): bool
    {
        $sets = Set::query()->regularSeason()->where('league_id', $league->id);

        if (! (clone $sets)->exists()) {
            return false;
        }

        return ! (clone $sets)
            ->where('status', 1)
            ->where('is_bye', false)
            ->exists();
    }

    private function finalize(League $league): string
    {
        $champion = $this->playoffBracketService->suggestedSeedTeams($league)->first();

        if ($champion === null) {
            return 'skipped: no active teams in standings';
        }

        $league->winner = $champion->user_id;
        $league->status = LeagueStatus::Completed;
        $league->save();

        $league->notify(new SeasonWrappedUpNotification(
            $league->name,
            $champion->name,
            [],
            route('leagues.standings', ['league' => $league->id]),
        ));

        return "finalized: {$champion->name} is champion";
    }

    private function startPlayoffs(League $league): string
    {
        $standings = $this->playoffBracketService->suggestedSeedTeams($league);

        /** @var Playoff $playoff */
        $playoff = $league->playoff()->firstOrCreate(
            ['league_id' => $league->id],
            [
                'format' => PlayoffFormat::SingleElimination,
                'bracket_size' => 4,
                'status' => PlayoffStatus::Draft,
                'seed_order' => null,
            ]
        );

        if ($playoff->status !== PlayoffStatus::Draft || $playoff->matches()->exists()) {
            return 'skipped: playoff bracket already exists';
        }

        $bracketSize = $this->bracketSizeFor((int) $playoff->bracket_size, $standings->count());
        if ($bracketSize === null) {
            return 'skipped: not enough teams for a playoff bracket';
        }

        try {
            DB::transaction(function () use ($league, $playoff, $standings, $bracketSize): void {
                $playoff->format = PlayoffFormat::SingleElimination;
                $playoff->bracket_size = $bracketSize;
                $playoff->seed_order = $standings->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $playoff->save();

                $this->playoffBracketService->generateSingleElimination($playoff);

                $league->status = LeagueStatus::Playoffs;
                $league->save();
            });
        } catch (InvalidArgumentException $e) {
            return 'skipped: '.$e->getMessage();
        }

        $league->notify(new SeasonWrappedUpNotification(
            $league->name,
            null,
            $standings->take($bracketSize)->pluck('name')->all(),
            route('leagues.playoffs', ['league' => $league->id]),
        ));

        return "playoffs started with a {$bracketSize}-team bracket";
    }

    /**
     * Keep the configured bracket size when enough teams qualify, otherwise
     * fall back to the largest supported size that the league can fill.
     */
    private function bracketSizeFor(int $configuredSize, int $teamCount): ?int
    {
        if (PlayoffBracketService::isValidBracketSize($configuredSize) && $configuredSize <= $teamCount) {
            return $configuredSize;
        }

        $fitting = collect(PlayoffBracketService::allowedBracketSizes())
            ->filter(fn (int $size): bool => $size <= $teamCount)
            ->sortDesc()
            ->first();

        return $fitting;
    }
}
