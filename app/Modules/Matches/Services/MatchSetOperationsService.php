<?php

namespace App\Modules\Matches\Services;

use App\Events\MatchMessageSentEvent;
use App\Kernel\Contracts\MatchSetOperations;
use App\Models\User;
use App\Modules\League\Models\League;
use App\Modules\Matches\Actions\CreateEditSetsAction;
use App\Modules\Matches\Actions\CreateSeasonSetsAction;
use App\Modules\Matches\Actions\ShowSetsAction;
use App\Modules\Matches\Enums\ScheduleRequestStatus;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\MatchMessage;
use App\Modules\Matches\Models\MatchScheduleRequest;
use App\Modules\Matches\Models\Set;
use App\Modules\Matches\Models\SetGameResult;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Playoffs\Services\PlayoffMatchSetSync;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokepaste\Actions\ImportSetTeamsFromShowdownReplayAction;
use App\Modules\Pokepaste\Actions\ReadMatchPokepastePayloadAction;
use App\Modules\Pokepaste\Actions\ReadMatchPokepasteSideSummariesAction;
use App\Modules\Pokepaste\Services\ShowdownReplayLogFetcher;
use App\Modules\Pokepaste\Services\ShowdownReplayLogUrl;
use App\Modules\Pokepaste\Services\ShowdownReplayPlayerNamesParser;
use App\Modules\Pokepaste\Services\SuggestP1TeamFromShowdownReplay;
use App\Modules\Teams\Models\Team;
use App\Notifications\MatchScheduleRequestedNotification;
use App\Notifications\MatchScheduleRespondedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MatchSetOperationsService implements MatchSetOperations
{
    public function __construct(
        private CreateEditSetsAction $createEditSetsAction,
        private ShowSetsAction $showSetsAction,
        private ReadMatchPokepastePayloadAction $readMatchPokepastePayloadAction,
        private ReadMatchPokepasteSideSummariesAction $readMatchPokepasteSideSummariesAction,
        private ShowdownReplayLogFetcher $logFetcher,
        private ShowdownReplayPlayerNamesParser $playerNamesParser,
        private SuggestP1TeamFromShowdownReplay $suggestP1TeamFromShowdownReplay,
        private ImportSetTeamsFromShowdownReplayAction $importSetTeamsFromShowdownReplayAction,
    ) {}

    public function showPageProps(int $setId, int $userId): ?array
    {
        $set = ($this->showSetsAction)(['set_id' => $setId, 'command' => 'detail']);
        if (! $set) {
            return null;
        }

        $currentUserTeam = Team::query()
            ->where('user_id', $userId)
            ->where('league_id', $set->league_id)
            ->first();

        $isTeam1 = $currentUserTeam !== null && $currentUserTeam->id === $set->team1_id;
        $isTeam2 = $currentUserTeam !== null && $currentUserTeam->id === $set->team2_id;
        if ($isTeam1 && ! $isTeam2) {
            $set->setAttribute('team2_pokepaste', null);
        } elseif ($isTeam2 && ! $isTeam1) {
            $set->setAttribute('team1_pokepaste', null);
        } else {
            $set->setAttribute('team1_pokepaste', null);
            $set->setAttribute('team2_pokepaste', null);
        }

        $matchPokepaste = null;
        if ($currentUserTeam !== null
            && ($currentUserTeam->id === $set->team1_id || $currentUserTeam->id === $set->team2_id)) {
            $matchPokepaste = ($this->readMatchPokepastePayloadAction)($set, $currentUserTeam);
        }

        $league = League::query()->with('matchConfig')->find($set->league_id);
        $user = User::query()->find($userId);
        $isLeagueAdmin = $league !== null
            && $user !== null
            && $user->can('admin', $league);

        $adminMatchPokepastes = null;
        if ($isLeagueAdmin && (int) $set->status !== 0) {
            $set->loadMissing(['team1', 'team2']);
            if ($set->team1 !== null && $set->team2 !== null) {
                $adminMatchPokepastes = [
                    'team1' => ($this->readMatchPokepastePayloadAction)($set, $set->team1),
                    'team2' => ($this->readMatchPokepastePayloadAction)($set, $set->team2),
                ];
            }
        }

        $isParticipant = $currentUserTeam !== null
            && ($currentUserTeam->id === $set->team1_id || $currentUserTeam->id === $set->team2_id);

        return [
            'set' => fn () => $set,
            'league' => fn () => $league ? ['id' => $league->id, 'name' => $league->name] : null,
            'currentUserTeam' => fn () => $currentUserTeam,
            'matchPokepaste' => fn () => $matchPokepaste,
            'adminMatchPokepastes' => fn () => $adminMatchPokepastes,
            'matchPokepasteSides' => fn () => ($this->readMatchPokepasteSideSummariesAction)($set),
            'isLeagueAdmin' => fn () => $isLeagueAdmin,
            'requireTeamMatchPokepasteBeforeResults' => fn () => (bool) ($league?->matchConfig?->require_team_match_pokepaste_before_results ?? false),
            'requireReplaysBeforeResults' => fn () => (bool) ($league?->matchConfig?->require_replays_before_results ?? false),
            'bestOf' => fn () => (int) ($league?->matchConfig?->best_of ?? MatchConfig::DEFAULT_BEST_OF),
            'matchMessages' => Inertia::defer(function () use ($set): array {
                return MatchMessage::query()
                    ->where('set_id', $set->id)
                    ->with('user:id,name')
                    ->orderBy('created_at')
                    ->get()
                    ->map(fn (MatchMessage $msg) => [
                        'id' => $msg->id,
                        'set_id' => $msg->set_id,
                        'user_id' => $msg->user_id,
                        'user_name' => $msg->user->name,
                        'body' => $msg->body,
                        'is_read' => $msg->is_read,
                        'created_at' => $msg->created_at?->toISOString(),
                    ])
                    ->all();
            }),
            'isParticipant' => fn () => $isParticipant,
            'playoffStage' => fn () => $set->playoff_match_id !== null
                ? $this->playoffStageLabel((int) $set->playoff_match_id)
                : null,
            'games' => fn () => $this->gameBreakdown($set),
            'pendingScheduleRequest' => Inertia::defer(function () use ($set, $user): ?array {
                $request = MatchScheduleRequest::query()
                    ->where('set_id', $set->id)
                    ->where('status', ScheduleRequestStatus::Pending->value)
                    ->latest()
                    ->first();

                if ($request === null) {
                    return null;
                }

                return [
                    'id' => $request->id,
                    'proposed_at' => $request->proposed_at?->toISOString(),
                    'offered_times' => array_map(fn ($time): string => $time->toISOString(), $request->offeredTimes()),
                    'proposed_by_user_id' => $request->proposed_by_user_id,
                    'status' => $request->status->value,
                    'is_mine' => $user !== null && $request->proposed_by_user_id === $user->id,
                ];
            }),
        ];
    }


    private function playoffStageLabel(int $playoffMatchId): ?string
    {
        $match = PlayoffMatch::query()->find($playoffMatchId);

        return $match === null ? null : app(PlayoffMatchSetSync::class)->stageLabel($match);
    }

    /**
     * Per-game breakdown parsed from the saved replays, oriented to the set's team1 / team2.
     *
     * @return list<array{
     *     game_number: int,
     *     winner_team_id: int|null,
     *     team1: list<array{id: int, name: string, knockouts: int, fainted: bool}>,
     *     team2: list<array{id: int, name: string, knockouts: int, fainted: bool}>
     * }>
     */
    private function gameBreakdown(Set $set): array
    {
        $results = SetGameResult::query()
            ->where('set_id', $set->id)
            ->orderBy('game_number')
            ->get();

        if ($results->isEmpty()) {
            return [];
        }

        $dexIds = $results
            ->flatMap(fn (SetGameResult $result): array => [...($result->p1_pokemon ?? []), ...($result->p2_pokemon ?? [])])
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $names = Pokedex::query()->whereIn('id', $dexIds)->pluck('name', 'id');

        $side = function (SetGameResult $result, string $prefix) use ($names): array {
            $knockouts = array_count_values(array_map('intval', $result->{$prefix.'_knockouts'} ?? []));
            $deaths = array_map('intval', $result->{$prefix.'_deaths'} ?? []);

            return array_values(array_map(fn ($id): array => [
                'id' => (int) $id,
                'name' => (string) ($names[(int) $id] ?? 'Unknown'),
                'knockouts' => $knockouts[(int) $id] ?? 0,
                'fainted' => in_array((int) $id, $deaths, true),
            ], $result->{$prefix.'_pokemon'} ?? []));
        };

        return $results->map(function (SetGameResult $result) use ($set, $side): array {
            $team1IsP1 = (int) $result->p1_team_id === (int) $set->team1_id;

            return [
                'game_number' => (int) $result->game_number,
                'winner_team_id' => $result->winner_team_id !== null ? (int) $result->winner_team_id : null,
                'team1' => $side($result, $team1IsP1 ? 'p1' : 'p2'),
                'team2' => $side($result, $team1IsP1 ? 'p2' : 'p1'),
            ];
        })->values()->all();
    }
    public function createSetsForLeague(int $leagueId): int
    {
        if (app(CreateSeasonSetsAction::class)->hasRegularSeasonSets($leagueId)) {
            throw ValidationException::withMessages([
                'sets' => 'This league already has its regular season sets. They are created automatically when the season starts.',
            ]);
        }

        ($this->createEditSetsAction)(['league_id' => $leagueId, 'command' => 'create']);

        return $leagueId;
    }

    public function updateSet(array $validated): array
    {
        $result = ($this->createEditSetsAction)($validated);
        $set = Set::query()->find((int) $validated['set_id']);

        return [
            'set_id' => (int) $validated['set_id'],
            'success' => $result === true,
            'awaiting_confirmation' => $set !== null && (int) $set->status === 1 && $set->hasPendingReport(),
        ];
    }

    public function updateReplays(array $data): array
    {
        [$replay1, $replay2, $replay3] = $this->replaysInPlayedOrder([
            $data['replay1'] ?? null,
            $data['replay2'] ?? null,
            $data['replay3'] ?? null,
        ]);

        $result = ($this->createEditSetsAction)([
            'command' => 'updateReplays',
            'set_id' => $data['set_id'],
            'replay1' => $replay1,
            'replay2' => $replay2,
            'replay3' => $replay3,
        ]);

        return [
            'set_id' => (int) $data['set_id'],
            'warnings' => is_array($result) ? array_values($result['warnings'] ?? []) : [],
        ];
    }

    /**
     * Drop empty links and order the rest by Showdown battle number, which rises with every battle,
     * so game 1 is always the first game played whatever box the coach pasted it into.
     *
     * @param  list<string|null>  $urls
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function replaysInPlayedOrder(array $urls): array
    {
        $links = array_values(array_filter(
            array_map(fn (?string $url): string => trim((string) $url), $urls),
            fn (string $url): bool => $url !== '',
        ));

        $battleNumbers = array_map(function (string $url): ?int {
            return preg_match('/-(\d+)(?:-[a-z0-9]+pw)?\/?(?:[?#].*)?$/i', $url, $matches) === 1 ? (int) $matches[1] : null;
        }, $links);

        if (! in_array(null, $battleNumbers, true)) {
            array_multisort($battleNumbers, SORT_ASC, $links);
        }

        return [$links[0] ?? null, $links[1] ?? null, $links[2] ?? null];
    }

    public function previewReplayPlayers(array $validated): array
    {
        $set = Set::query()->with(['team1.user', 'team2.user'])->findOrFail($validated['set_id']);
        $slot = (int) $validated['replay_slot'];
        $replayUrl = match ($slot) {
            1 => $set->replay1,
            2 => $set->replay2,
            3 => $set->replay3,
            default => null,
        };

        try {
            $logUrl = ShowdownReplayLogUrl::resolveLogDownloadUrl((string) $replayUrl);
            $logText = $this->logFetcher->fetch($logUrl);
        } catch (\Throwable $e) {
            return [
                'status' => 422,
                'body' => [
                    'ok' => false,
                    'message' => $e->getMessage(),
                ],
            ];
        }

        $parsed = $this->playerNamesParser->parse($logText);
        if ($parsed['errors'] !== []) {
            return [
                'status' => 422,
                'body' => [
                    'ok' => false,
                    'errors' => $parsed['errors'],
                ],
            ];
        }

        $suggested = $this->suggestP1TeamFromShowdownReplay->suggest($set, $parsed['p1'], $parsed['p2']);

        return [
            'status' => 200,
            'body' => [
                'ok' => true,
                'p1_name' => $parsed['p1'],
                'p2_name' => $parsed['p2'],
                'suggested_p1_team_id' => $suggested,
                'needs_manual_p1_map' => $suggested === null,
            ],
        ];
    }

    public function confirmExpiredReports(): int
    {
        $confirmed = 0;

        Set::query()
            ->where('status', 1)
            ->whereNotNull('reported_by_team_id')
            ->where('reported_at', '<=', now()->subDay())
            ->each(function (Set $set) use (&$confirmed): void {
                if ($this->createEditSetsAction->confirmReportedResult($set)) {
                    $confirmed++;
                }
            });

        return $confirmed;
    }

    public function importReplayTeams(int $setId, int $replaySlot, int $p1TeamId): RedirectResponse
    {
        $set = Set::query()->findOrFail($setId);

        $errors = $this->importSetTeamsFromShowdownReplayAction->import($set, $replaySlot, $p1TeamId);
        $redirect = redirect()->route('sets.show', ['set_id' => $set->id]);

        if ($errors !== null) {
            return $redirect->withErrors($errors);
        }

        $completed = $this->createEditSetsAction->completeFromReplayResults($set);

        return $redirect->with('success', $completed
            ? 'Imported both teams from the replay and recorded the result.'
            : 'Imported team species from the Showdown replay for both teams. Finish abilities, moves, and items in each team paste.');
    }

    public function listMessages(int $setId): array
    {
        Set::query()->findOrFail($setId);

        return MatchMessage::query()
            ->where('set_id', $setId)
            ->with('user:id,name')
            ->orderBy('created_at')
            ->get()
            ->map(fn (MatchMessage $message) => [
                'id' => $message->id,
                'set_id' => $message->set_id,
                'user_id' => $message->user_id,
                'user_name' => $message->user->name,
                'body' => $message->body,
                'is_read' => $message->is_read,
                'created_at' => $message->created_at?->toISOString(),
            ])
            ->all();
    }

    public function storeMessage(int $setId, int $userId, string $body): void
    {
        $set = Set::query()->findOrFail($setId);

        $message = MatchMessage::query()->create([
            'set_id' => $set->id,
            'user_id' => $userId,
            'body' => $body,
            'is_read' => false,
        ]);

        $message->load('user:id,name');

        MatchMessageSentEvent::dispatch([
            'id' => $message->id,
            'set_id' => $message->set_id,
            'user_id' => $message->user_id,
            'user_name' => $message->user->name,
            'body' => $message->body,
            'is_read' => false,
            'created_at' => $message->created_at?->toISOString(),
        ]);
    }

    public function markMessagesRead(int $setId, int $userId): array
    {
        Set::query()->findOrFail($setId);

        MatchMessage::query()
            ->where('set_id', $setId)
            ->where('user_id', '!=', $userId)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return ['ok' => true];
    }

    public function storeScheduleRequest(int $setId, int $userId, array $proposedTimes): array
    {
        $set = Set::query()->with(['team1.user', 'team2.user'])->findOrFail($setId);
        $league = League::query()->find($set->league_id);

        MatchScheduleRequest::query()
            ->where('set_id', $set->id)
            ->where('status', ScheduleRequestStatus::Pending->value)
            ->update(['status' => ScheduleRequestStatus::Declined->value]);

        $scheduleRequest = MatchScheduleRequest::query()->create([
            'set_id' => $set->id,
            'proposed_by_user_id' => $userId,
            ...$this->offeredTimeAttributes($proposedTimes),
            'status' => ScheduleRequestStatus::Pending->value,
        ]);

        $scheduleRequest->load('proposedByUser');

        $targetUser = $this->resolveTargetUser($set, $userId);

        if ($league && $targetUser) {
            $league->notify(new MatchScheduleRequestedNotification($scheduleRequest, $set, $targetUser));
        }

        return [
            'set_id' => (int) $set->id,
            'flash' => ['success' => count($proposedTimes) > 1 ? 'Your times have been sent.' : 'Your time request has been sent.'],
        ];
    }

    public function respondScheduleRequest(int $scheduleRequestId, int $userId, array $validated): array
    {
        /** @var MatchScheduleRequest $scheduleRequest */
        $scheduleRequest = MatchScheduleRequest::query()
            ->with(['set.team1.user', 'set.team2.user', 'proposedByUser'])
            ->findOrFail($scheduleRequestId);

        $set = $scheduleRequest->set;
        $league = League::query()->find($set->league_id);
        $action = $validated['action'];

        if ($action === 'accept') {
            // The accepted time becomes proposed_at so notifications and history show the time that was agreed.
            $acceptedAt = ! empty($validated['accepted_at']) ? Carbon::parse($validated['accepted_at']) : $scheduleRequest->proposed_at;
            $scheduleRequest->update([
                'status' => ScheduleRequestStatus::Accepted->value,
                'proposed_at' => $acceptedAt,
            ]);
            $set->update(['scheduled_at' => $acceptedAt]);

            $otherUser = $this->resolveTargetUser($set, $userId);

            if ($league && $otherUser) {
                $league->notify(new MatchScheduleRespondedNotification($scheduleRequest, $set, User::query()->findOrFail($userId), $otherUser));
            }

            return [
                'set_id' => (int) $set->id,
                'flash' => ['success' => 'Match time confirmed! It has been added to the calendar.'],
            ];
        }

        if ($action === 'decline') {
            $scheduleRequest->update(['status' => ScheduleRequestStatus::Declined->value]);

            $otherUser = $this->resolveTargetUser($set, $userId);

            if ($league && $otherUser) {
                $league->notify(new MatchScheduleRespondedNotification($scheduleRequest, $set, User::query()->findOrFail($userId), $otherUser));
            }

            return [
                'set_id' => (int) $set->id,
                'flash' => ['success' => 'Time request declined.'],
            ];
        }

        if ($action === 'cancel') {
            $scheduleRequest->update(['status' => ScheduleRequestStatus::Declined->value]);

            return [
                'set_id' => (int) $set->id,
                'flash' => ['success' => 'Time request cancelled.'],
            ];
        }

        $scheduleRequest->update(['status' => ScheduleRequestStatus::Declined->value]);

        $newRequest = MatchScheduleRequest::query()->create([
            'set_id' => $set->id,
            'proposed_by_user_id' => $userId,
            ...$this->offeredTimeAttributes($validated['proposed_times'] ?? [$validated['proposed_at']]),
            'status' => ScheduleRequestStatus::Pending->value,
        ]);

        $newRequest->load('proposedByUser');

        $otherUser = $this->resolveTargetUser($set, $userId);

        if ($league && $otherUser) {
            $newRequest->status = ScheduleRequestStatus::Reschedule;
            $league->notify(new MatchScheduleRespondedNotification($newRequest, $set, User::query()->findOrFail($userId), $otherUser));
            $newRequest->status = ScheduleRequestStatus::Pending;
        }

        return [
            'set_id' => (int) $set->id,
            'flash' => ['success' => 'New time proposed. Waiting for your opponent to respond.'],
        ];
    }

    /**
     * @param  list<string>  $times  First choice first
     * @return array{proposed_at: string, alternative_times: list<string>|null}
     */
    private function offeredTimeAttributes(array $times): array
    {
        $isoTimes = array_values(array_map(fn (string $time): string => Carbon::parse($time)->toIso8601String(), $times));

        return [
            'proposed_at' => $isoTimes[0],
            'alternative_times' => count($isoTimes) > 1 ? array_slice($isoTimes, 1) : null,
        ];
    }

    private function resolveTargetUser(Set $set, int $currentUserId): ?User
    {
        $team1User = $set->team1?->user;
        $team2User = $set->team2?->user;

        if ($team1User && $team1User->id !== $currentUserId) {
            return $team1User;
        }

        if ($team2User && $team2User->id !== $currentUserId) {
            return $team2User;
        }

        return null;
    }

    public function saveMatchConfig(int $leagueId, array $validated): void
    {
        $frequencyType = (int) $validated['frequency_type'];

        $matchConfig = MatchConfig::query()->firstOrNew(['league_id' => $leagueId]);
        $matchConfig->number_of_pools = (int) $validated['number_of_pools'];
        $matchConfig->frequency_type = $frequencyType;
        if ($frequencyType === 4) {
            $matchConfig->frequency_value = (int) $validated['frequency_value'];
        }

        foreach (['require_team_match_pokepaste_before_results', 'require_replays_before_results'] as $reportingRule) {
            if (array_key_exists($reportingRule, $validated)) {
                $matchConfig->{$reportingRule} = (bool) $validated[$reportingRule];
            }
        }

        $matchConfig->save();
    }
}
