<?php

namespace App\Kernel\Contracts;

interface MatchPrepOperations
{
    /**
     * @return array<string, mixed>
     */
    public function indexPageProps(int $userId, int $selectedLeagueId): array;

    /**
     * Save the user's prep note for a set and return the set's league id.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveNote(int $userId, int $setId, array $validated): int;

    /**
     * Turn the share link for the user's prep note on or off and return the set's league id.
     */
    public function updateShare(int $userId, int $setId, bool $shareEnabled, bool $regenerateUuid): int;

    /**
     * @return array<string, mixed>|null
     */
    public function sharePageProps(string $shareUuid): ?array;
}
