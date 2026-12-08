<?php

namespace App\Modules\MatchPrep\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\MatchPrep\UpdateMatchPrepShareRequest;
use App\Http\Requests\MatchPrep\UpsertMatchPrepNoteRequest;
use App\Kernel\Contracts\MatchPrepOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MatchPrepController extends Controller
{
    public function index(Request $request, MatchPrepOperations $matchPrepOperations): Response
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        return Inertia::render(
            'match-prep/MatchPrepIndex',
            $matchPrepOperations->indexPageProps((int) $userId, $request->integer('league_id')),
        );
    }

    public function update(UpsertMatchPrepNoteRequest $request, int $set, MatchPrepOperations $matchPrepOperations): RedirectResponse
    {
        $leagueId = $matchPrepOperations->saveNote((int) $request->user()->id, $set, $request->validated());

        return redirect()->route('match-prep.index', ['league_id' => $leagueId, 'set' => $set]);
    }

    public function updateShare(UpdateMatchPrepShareRequest $request, int $set, MatchPrepOperations $matchPrepOperations): RedirectResponse
    {
        $leagueId = $matchPrepOperations->updateShare(
            (int) $request->user()->id,
            $set,
            $request->boolean('share_enabled'),
            $request->boolean('regenerate_uuid'),
        );

        return redirect()->route('match-prep.index', ['league_id' => $leagueId, 'set' => $set]);
    }

    public function showShare(string $shareUuid, MatchPrepOperations $matchPrepOperations): Response
    {
        $payload = $matchPrepOperations->sharePageProps($shareUuid);
        abort_if($payload === null, 404);

        return Inertia::render('match-prep/MatchPrepShareShow', $payload);
    }
}
