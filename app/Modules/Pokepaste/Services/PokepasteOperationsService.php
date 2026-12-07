<?php

namespace App\Modules\Pokepaste\Services;

use App\Kernel\Contracts\PokepasteOperations;
use App\Models\User;
use App\Modules\Matches\Models\Set;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Pokepaste\Actions\BuildPokepasteViewCardsAction;
use App\Modules\Pokepaste\Actions\ParseShowdownPasteAction;
use App\Modules\Pokepaste\Actions\ReadPokepastePageAction;
use App\Modules\Pokepaste\Actions\UpdatePokepasteDetailsVisibleAction;
use App\Modules\Pokepaste\Actions\UpdateSetTeamPokepasteAction;
use App\Modules\Pokepaste\Models\SetTeamPokepaste;
use App\Modules\Pokepaste\Support\PokepasteSlotDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class PokepasteOperationsService implements PokepasteOperations
{
    public function __construct(
        private EnsureSetTeamPokepasteSlotRows $ensureSlotRows,
        private AuthorizePokepasteEditor $authorizePokepasteEditor,
        private ReadPokepastePageAction $readPokepastePageAction,
        private BuildPokepasteViewCardsAction $buildPokepasteViewCardsAction,
        private UpdateSetTeamPokepasteAction $updateSetTeamPokepasteAction,
        private UpdatePokepasteDetailsVisibleAction $updatePokepasteDetailsVisibleAction,
        private ParseShowdownPasteAction $parseShowdownPasteAction,
    ) {}

    public function showPageProps(string $publicId, ?int $userId, bool $forceView, bool $forceEdit): array
    {
        $pokepaste = $this->findPokepaste($publicId);
        $pokepaste->loadMissing(['team', 'matchable']);
        abort_if(
            $pokepaste->team === null
            || $pokepaste->resolveLeague() === null,
            404
        );

        $user = $userId !== null ? User::query()->find($userId) : null;

        $playoffMatch = $pokepaste->playoffMatch();
        if ($playoffMatch instanceof PlayoffMatch && ! $playoffMatch->isComplete()) {
            abort_unless(
                $user !== null
                    && (int) $pokepaste->team->user_id === (int) $user->id,
                403
            );
        }

        $set = $pokepaste->setModel();
        if ($set instanceof Set) {
            abort_unless(
                in_array((int) $pokepaste->team_id, [(int) $set->team1_id, (int) $set->team2_id], true),
                404
            );
        }

        $isOwner = $user !== null
            && (int) $pokepaste->team->user_id === (int) $user->id;
        $canEdit = $user !== null
            && $this->authorizePokepasteEditor->userMayEdit($pokepaste, $user);

        $hasData = $this->pokepasteHasSlotData($pokepaste);

        $editMode = false;
        if ($canEdit) {
            if ($forceView) {
                $editMode = false;
            } elseif ($forceEdit) {
                $editMode = true;
            } else {
                $editMode = ! $hasData;
            }
        }

        $pageData = ($this->readPokepastePageAction)($pokepaste);
        $detailsVisible = (bool) $pokepaste->details_visible;

        if (! $editMode && ! $detailsVisible) {
            $pageData['view_cards'] = $this->buildPokepasteViewCardsAction
                ->redactForLimitedPublicView($pageData['view_cards']);
            $pageData['showdown_export'] = '';
        }

        if (! $canEdit) {
            $pageData = [
                'set' => $pageData['set'],
                'playoff_match' => $pageData['playoff_match'],
                'league' => $pageData['league'],
                'team' => $pageData['team'],
                'view_cards' => $pageData['view_cards'],
                'showdown_export' => $pageData['showdown_export'] ?? '',
                'roster' => [],
                'slots' => PokepasteSlotDefaults::sixEmptySlots(),
                'held_items' => [],
                'all_tera_types' => [],
                'natures' => [],
            ];
        }

        return array_merge($pageData, [
            'pokepaste_public_id' => (string) $pokepaste->public_id,
            'is_owner' => $isOwner,
            'can_edit' => $canEdit,
            'edit_mode' => $editMode,
            'paste_has_data' => $hasData,
            'details_visible' => $detailsVisible,
            'show_limited_public_view' => ! $editMode && ! $detailsVisible,
        ]);
    }

    public function updatePaste(string $publicId, array $slots, bool $detailsVisible): RedirectResponse
    {
        $pokepaste = $this->findPokepaste($publicId);
        $league = $pokepaste->resolveLeague();
        abort_if($league === null, 404);

        return ($this->updateSetTeamPokepasteAction)($pokepaste, $league, $slots, $detailsVisible);
    }

    public function updateDetailsVisible(string $publicId, bool $detailsVisible): RedirectResponse
    {
        return ($this->updatePokepasteDetailsVisibleAction)($this->findPokepaste($publicId), $detailsVisible);
    }

    public function parsePaste(string $publicId, string $paste): JsonResponse
    {
        return ($this->parseShowdownPasteAction)($this->findPokepaste($publicId), $paste);
    }

    private function findPokepaste(string $publicId): SetTeamPokepaste
    {
        return SetTeamPokepaste::query()->where('public_id', $publicId)->firstOrFail();
    }

    private function pokepasteHasSlotData(SetTeamPokepaste $pokepaste): bool
    {
        ($this->ensureSlotRows)($pokepaste);

        return $pokepaste->pasteSlots()->whereNotNull('league_pokemon_id')->exists();
    }
}
