<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\ParseLeaguePoolPasteRequest;
use App\Http\Requests\League\SaveLeaguePoolBuilderRequest;
use App\Kernel\Contracts\LeaguePoolPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeaguePoolBuilderController extends Controller
{
    public function show(Request $request, int $league, LeaguePoolPages $leaguePoolPages): Response
    {
        return Inertia::render('league/admin/LeaguePoolBuilder', $leaguePoolPages->poolBuilderPageProps(
            $league,
            $this->userId($request),
            $request->string('regulation')->toString(),
        ));
    }

    public function templateSource(Request $request, int $league, int $template, LeaguePoolPages $leaguePoolPages): JsonResponse
    {
        return response()->json([
            'rows' => $leaguePoolPages->poolBuilderTemplateRows($league, $template, $this->userId($request)),
        ]);
    }

    public function leagueSource(Request $request, int $league, int $source, LeaguePoolPages $leaguePoolPages): JsonResponse
    {
        return response()->json([
            'rows' => $leaguePoolPages->poolBuilderLeagueRows($league, $source, $this->userId($request)),
        ]);
    }

    public function parsePaste(ParseLeaguePoolPasteRequest $request, int $league, LeaguePoolPages $leaguePoolPages): JsonResponse
    {
        return response()->json($leaguePoolPages->poolBuilderParsePaste((string) $request->validated('text')));
    }

    public function save(SaveLeaguePoolBuilderRequest $request, int $league, LeaguePoolPages $leaguePoolPages): RedirectResponse
    {
        /** @var list<array{pokedex_id: int, cost: int}> $rows */
        $rows = array_map(
            fn (array $row): array => ['pokedex_id' => (int) $row['pokedex_id'], 'cost' => (int) $row['cost']],
            $request->validated('rows'),
        );

        return back()->with('success', $leaguePoolPages->poolBuilderSave($league, $rows));
    }

    private function userId(Request $request): int
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        return (int) $userId;
    }
}
