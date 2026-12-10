<?php

namespace App\Support\DevTools;

use App\Kernel\Contracts\DraftOperations;
use App\Modules\Draft\Models\BanOrder;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftOrder;
use App\Modules\Draft\Models\DraftPick;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Teams\Models\Team;

/**
 * Makes bans and picks for whichever team is on the clock, through the same
 * DraftOperations calls the draft page uses, so a Dev test draft can be
 * fast-forwarded without clicking through every coach.
 */
class DraftAutopilot
{
    public const STATUS_PICKING = 1;

    public const STATUS_BANNING = 2;

    public function __construct(private DraftOperations $draftOperations) {}

    /**
     * @return array{actions: int, bans: int, picks: int, skips: int, stopped_because: string}
     */
    public function run(int $leagueId, int $maxActions): array
    {
        $summary = ['actions' => 0, 'bans' => 0, 'picks' => 0, 'skips' => 0, 'stopped_because' => 'limit reached'];
        $maxActions = max(1, min($maxActions, 500));

        while ($summary['actions'] < $maxActions) {
            $draft = Draft::query()->where('league_id', $leagueId)->first();

            if ($draft === null) {
                $summary['stopped_because'] = 'no draft has been started for this league';
                break;
            }

            $result = match ($draft->status) {
                self::STATUS_BANNING => $this->banForCurrentTeam($leagueId),
                self::STATUS_PICKING => $this->pickForCurrentTeam($leagueId),
                default => null,
            };

            if ($result === null) {
                $summary['stopped_because'] = 'the draft is not running';
                break;
            }

            if (isset($result['error'])) {
                $summary['stopped_because'] = $result['error'];
                break;
            }

            $summary['actions']++;
            $summary[$result['did']]++;
        }

        return $summary;
    }

    /**
     * @return array{did?: string, error?: string}
     */
    private function banForCurrentTeam(int $leagueId): array
    {
        $banOrder = BanOrder::query()->where('league_id', $leagueId)->where('status', 1)
            ->orderBy('round_number')->orderBy('ban_number')->first();
        $team = $banOrder ? Team::query()->find($banOrder->team_id) : null;

        if ($team === null || $team->user_id === null) {
            return ['error' => 'no team is on the clock to ban'];
        }

        $target = LeaguePokemon::query()->where('league_id', $leagueId)
            ->where('is_drafted', false)->where('banned', false)
            ->inRandomOrder()->first();

        if ($target === null) {
            return ['error' => 'no Pokémon left to ban'];
        }

        $outcome = $this->draftOperations->ban($leagueId, (int) $team->user_id, (int) $target->id);

        return isset($outcome['errors']) ? ['error' => (string) collect($outcome['errors'])->first()] : ['did' => 'bans'];
    }

    /**
     * @return array{did?: string, error?: string}
     */
    private function pickForCurrentTeam(int $leagueId): array
    {
        $order = DraftOrder::query()->where('league_id', $leagueId)->where('status', 1)->orderBy('pick_number')->first();
        $team = $order ? Team::query()->find($order->team_id) : null;

        if ($team === null || $team->user_id === null) {
            return ['error' => 'no team is on the clock to pick'];
        }

        $league = League::query()->with('draftConfig')->findOrFail($leagueId);
        $picksMade = DraftPick::query()->where('league_id', $leagueId)->where('team_id', $team->id)->count();
        $mandatoryAfterThis = max(0, (int) ($league->draftConfig->minimum_drafts ?? 0) - $picksMade - 1);
        $budget = (int) $team->draft_points - $mandatoryAfterThis;

        $target = LeaguePokemon::query()->where('league_id', $leagueId)
            ->where('is_drafted', false)->where('banned', false)
            ->where('cost', '>', 0)->where('cost', '<=', $budget)
            ->inRandomOrder()->first();

        if ($target === null) {
            $this->draftOperations->forceSkip($leagueId);

            return ['did' => 'skips'];
        }

        $outcome = $this->draftOperations->pick($leagueId, (int) $team->user_id, (int) $target->id, (int) $target->cost);

        return isset($outcome['errors']) ? ['error' => (string) collect($outcome['errors'])->first()] : ['did' => 'picks'];
    }
}
