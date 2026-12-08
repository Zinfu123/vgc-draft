<?php

namespace App\Kernel\Contracts;

use Illuminate\Http\RedirectResponse;

interface MatchSetOperations
{
    /**
     * @return array<string, mixed>|null
     */
    public function showPageProps(int $setId, int $userId): ?array;

    public function createSetsForLeague(int $leagueId): int;

    /**
     * @param  array<string, mixed>  $validated
     * @return array{set_id: int, success: bool, awaiting_confirmation: bool}
     */
    public function updateSet(array $validated): array;

    /**
     * Save a set's replay links, parse them, and complete the set when the replays prove a result.
     *
     * @param  array<string, mixed>  $data
     * @return array{set_id: int, warnings: list<string>}
     */
    public function updateReplays(array $data): array;

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function previewReplayPlayers(array $validated): array;

    /**
     * Complete every set whose hand-entered score has waited 24 hours without the opponent answering.
     *
     * @return int Number of sets completed
     */
    public function confirmExpiredReports(): int;

    public function importReplayTeams(int $setId, int $replaySlot, int $p1TeamId): RedirectResponse;

    /**
     * @return list<array<string, mixed>>
     */
    public function listMessages(int $setId): array;

    public function storeMessage(int $setId, int $userId, string $body): void;

    /**
     * @return array{ok: true}
     */
    public function markMessagesRead(int $setId, int $userId): array;

    /**
     * Offer the opponent one to three times to play.
     *
     * @param  list<string>  $proposedTimes  First choice first
     * @return array{set_id: int, flash: array{success: string}}
     */
    public function storeScheduleRequest(int $setId, int $userId, array $proposedTimes): array;

    /**
     * @param  array<string, mixed>  $validated
     * @return array{set_id: int, flash: array{success: string}}
     */
    public function respondScheduleRequest(int $scheduleRequestId, int $userId, array $validated): array;

    /**
     * Create or update a league's match config (league admins only).
     *
     * @param  array{number_of_pools: int, frequency_type: int, frequency_value?: int|null}  $validated
     */
    public function saveMatchConfig(int $leagueId, array $validated): void;
}
