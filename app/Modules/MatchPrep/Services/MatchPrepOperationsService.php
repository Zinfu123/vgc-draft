<?php

namespace App\Modules\MatchPrep\Services;

use App\Kernel\Contracts\MatchPrepOperations;
use App\Models\User;
use App\Modules\Matches\Models\Set;
use App\Modules\MatchPrep\Actions\ReadMatchPrepIndexPayloadAction;
use App\Modules\MatchPrep\Actions\ReadMatchPrepSharePayloadAction;
use App\Modules\MatchPrep\Actions\UpdateMatchPrepShareAction;
use App\Modules\MatchPrep\Actions\UpsertMatchPrepNoteAction;

class MatchPrepOperationsService implements MatchPrepOperations
{
    public function __construct(
        private ReadMatchPrepIndexPayloadAction $readMatchPrepIndexPayloadAction,
        private UpsertMatchPrepNoteAction $upsertMatchPrepNoteAction,
        private UpdateMatchPrepShareAction $updateMatchPrepShareAction,
        private ReadMatchPrepSharePayloadAction $readMatchPrepSharePayloadAction,
    ) {}

    public function indexPageProps(int $userId, int $selectedLeagueId): array
    {
        return ($this->readMatchPrepIndexPayloadAction)(User::query()->findOrFail($userId), $selectedLeagueId);
    }

    public function saveNote(int $userId, int $setId, array $validated): int
    {
        $set = Set::query()->findOrFail($setId);

        ($this->upsertMatchPrepNoteAction)(User::query()->findOrFail($userId), $set, $validated);

        return (int) $set->league_id;
    }

    public function updateShare(int $userId, int $setId, bool $shareEnabled, bool $regenerateUuid): int
    {
        $set = Set::query()->findOrFail($setId);

        ($this->updateMatchPrepShareAction)(User::query()->findOrFail($userId), $set, $shareEnabled, $regenerateUuid);

        return (int) $set->league_id;
    }

    public function sharePageProps(string $shareUuid): ?array
    {
        return ($this->readMatchPrepSharePayloadAction)($shareUuid);
    }
}
