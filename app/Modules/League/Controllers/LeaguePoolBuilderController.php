<?php

namespace App\Modules\League\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\ParseLeaguePoolPasteRequest;
use App\Http\Requests\League\SaveLeaguePoolBuilderRequest;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Services\LeaguePoolBuilderService;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class LeaguePoolBuilderController extends Controller
{
    public function __construct(private LeaguePoolBuilderService $poolBuilder) {}

    public function show(Request $request, League $league, LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction): Response
    {
        $this->authorize('admin', $league);

        $leagueVersionGroup = $league->versionGroup();
        $regulations = $this->poolBuilder->regulationOptions();

        $requestedSlug = $request->string('regulation')->toString();
        $versionGroup = $requestedSlug !== '' && collect($regulations)->contains('slug', $requestedSlug)
            ? VersionGroup::query()->where('slug', $requestedSlug)->first()
            : $leagueVersionGroup;
        $regulationName = collect($regulations)->firstWhere('slug', $versionGroup?->slug)['name'] ?? $versionGroup?->name;

        return Inertia::render('league/admin/LeaguePoolBuilder', [
            ...$leagueDetailLayoutDataAction($league),
            'catalog' => $this->poolBuilder->catalog($league, $versionGroup),
            'pool' => $this->poolBuilder->poolState($league),
            'editable' => $this->poolBuilder->isPoolEditable($league),
            'gameName' => $regulationName,
            'regulations' => $regulations,
            'regulation' => $versionGroup?->slug,
            'leagueRegulation' => $leagueVersionGroup?->slug,
            'draftPoints' => $league->draftConfig?->draft_points,
            'minimumDrafts' => $league->draftConfig?->minimum_drafts,
            'templates' => LeaguePokemonTemplate::query()
                ->published()
                ->with('versionGroup:id,name')
                ->withCount('rows')
                ->orderBy('name')
                ->get()
                ->map(fn (LeaguePokemonTemplate $template): array => [
                    'id' => (int) $template->id,
                    'name' => (string) $template->name,
                    'rows_count' => (int) $template->rows_count,
                    'game' => $template->versionGroup?->name,
                ])
                ->values(),
            'copyableLeagues' => $this->poolBuilder->copyableLeagues($request->user(), $league),
        ]);
    }

    public function templateSource(League $league, LeaguePokemonTemplate $template): JsonResponse
    {
        $this->authorize('admin', $league);

        if (! $template->is_published) {
            abort(404);
        }

        return response()->json(['rows' => $this->poolBuilder->templateRows($template)]);
    }

    public function leagueSource(League $league, League $source): JsonResponse
    {
        $this->authorize('admin', $league);
        $this->authorize('admin', $source);

        return response()->json(['rows' => $this->poolBuilder->leagueRows($source)]);
    }

    public function parsePaste(ParseLeaguePoolPasteRequest $request, League $league): JsonResponse
    {
        try {
            return response()->json($this->poolBuilder->parsePaste((string) $request->validated('text')));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }
    }

    public function save(SaveLeaguePoolBuilderRequest $request, League $league): RedirectResponse
    {
        if (! $this->poolBuilder->isPoolEditable($league)) {
            abort(403, 'The Pokémon pool cannot be edited during the current league phase.');
        }

        /** @var list<array{pokedex_id: int, cost: int}> $rows */
        $rows = array_map(
            fn (array $row): array => ['pokedex_id' => (int) $row['pokedex_id'], 'cost' => (int) $row['cost']],
            $request->validated('rows'),
        );

        try {
            $result = $this->poolBuilder->save($league, $rows);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rows' => $e->getMessage()]);
        }

        return back()->with('success', "Pool saved: {$result['added']} added, {$result['updated']} cost changes, {$result['removed']} removed.");
    }
}
