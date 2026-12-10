<?php

namespace App\Modules\Draft\Actions;

use App\Events\EndDraftEvent;
use App\Modules\Draft\Models\BanOrder;
use App\Modules\Draft\Models\Draft;
use App\Modules\Draft\Models\DraftConfig;
use App\Modules\Draft\Models\DraftOrder;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class CreateEditDraftOrderAction
{
    public function __invoke($data)
    {
        if (isset($data['command']) && $data['command'] === 'create_ban_order') {
            $this->createBanOrder($data['league_id']);

            return;
        }

        $AvailableTeamsCount = $this->teamsStillDrafting((int) $data['league_id'])->count();
        $shouldFinalize = $AvailableTeamsCount === 0;

        if ($shouldFinalize) {
            $draft = Draft::where('league_id', $data['league_id'])->first();
            $draft->status = 0;
            $draft->current_deadline_at = null;
            $draft->paused_at = null;
            $draft->paused_remaining_seconds = null;
            $draft->save();

            $this->adjustSetStartDateIfNeeded((int) $data['league_id']);

            $league = League::with('draftConfig')->find($data['league_id']);
            if ($league !== null) {
                $draftConfig = $league->draftConfig;
                if ($draftConfig !== null) {
                    $draftConfig->draft_ended_at = Carbon::now();
                    $draftConfig->save();
                }
                $league->status = LeagueStatus::Staging;
                $league->staging_sub_status = LeagueStagingStatus::FreeTradeWindow;
                $league->save();
            }

            activity()
                ->performedOn($draft)
                ->withProperties(['league_id' => $data['league_id']])
                ->log('Draft finalized via order creation');

            EndDraftEvent::dispatch([
                'league_id' => $data['league_id'],
                'end_draft' => 1,
                'draft_id' => $draft->id,
            ]);
        } else {
            $draft = Draft::where('league_id', $data['league_id'])->first();
            $roundnumber = $draft->round_number;
            $teams = $this->teamsStillDrafting((int) $data['league_id'])
                ->orderBy('pick_position', ($roundnumber % 2 == 0) ? 'desc' : 'asc')
                ->get();
            $i = 1;
            foreach ($teams as $team) {
                DraftOrder::create([
                    'league_id' => $data['league_id'],
                    'user_id' => $team->user_id,
                    'team_name' => $team->name,
                    'pick_number' => $i,
                    'team_id' => $team->id,
                    'round_number' => $roundnumber,
                ]);
                $i = $i + 1;
            }

            $lastPick = DraftOrder::where('league_id', $data['league_id'])->where('status', 1)->orderBy('pick_number', 'desc')->first();
            $lastPick->is_last_pick = 1;
            $lastPick->save();
        }
    }

    /**
     * Teams that can still pick: points left and, when the league caps rosters, below the maximum.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Team>
     */
    private function teamsStillDrafting(int $leagueId): Builder
    {
        $maximumDrafts = DraftConfig::query()->where('league_id', $leagueId)->value('maximum_drafts');

        return Team::query()
            ->where('league_id', $leagueId)
            ->where('draft_points', '>', 0)
            ->when($maximumDrafts !== null, fn (Builder $query) => $query->whereRaw(
                '(select count(*) from draft_picks where draft_picks.team_id = teams.id and draft_picks.league_id = teams.league_id) < ?',
                [(int) $maximumDrafts]
            ));
    }

    private function adjustSetStartDateIfNeeded(int $leagueId): void
    {
        $league = League::find($leagueId);
        if ($league === null) {
            return;
        }

        $today = Carbon::today()->toDateString();
        if ($league->set_start_date === null || $league->set_start_date < $today) {
            $league->set_start_date = $today;
            $league->save();
        }
    }

    private function createBanOrder(int $leagueId): void
    {
        $draftConfig = League::with('draftConfig')->find($leagueId)->draftConfig;
        $bansPerUser = $draftConfig->bans_per_user;

        for ($round = 1; $round <= $bansPerUser; $round++) {
            $teams = ($round % 2 == 0)
                ? Team::where('league_id', $leagueId)->orderBy('pick_position', 'desc')->get()
                : Team::where('league_id', $leagueId)->orderBy('pick_position', 'asc')->get();

            $banNumber = 1;
            foreach ($teams as $team) {
                BanOrder::create([
                    'league_id' => $leagueId,
                    'team_id' => $team->id,
                    'user_id' => $team->user_id,
                    'team_name' => $team->name,
                    'ban_number' => $banNumber,
                    'round_number' => $round,
                    'status' => 1,
                    'is_last_ban' => 0,
                ]);
                $banNumber++;
            }
        }

        $lastBan = BanOrder::where('league_id', $leagueId)->orderBy('round_number', 'desc')->orderBy('ban_number', 'desc')->first();
        if ($lastBan) {
            $lastBan->is_last_ban = 1;
            $lastBan->save();
        }
    }
}
