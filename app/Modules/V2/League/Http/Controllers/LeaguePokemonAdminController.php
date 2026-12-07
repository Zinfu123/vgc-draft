<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\ApplyLeaguePokemonTemplateRequest;
use App\Http\Requests\League\ImportLeaguePokemonCsvRequest;
use App\Http\Requests\League\StoreLeaguePokemonRequest;
use App\Http\Requests\League\UpdateLeaguePokemonCostRequest;
use App\Kernel\Contracts\LeaguePoolAdminOperations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeaguePokemonAdminController extends Controller
{
    public function show(Request $request, int $league, LeaguePoolAdminOperations $poolAdmin): Response
    {
        return Inertia::render('league/admin/LeaguePokemonPool', $poolAdmin->poolPageProps($league, $this->userId($request)));
    }

    public function templatesIndex(Request $request, int $league, LeaguePoolAdminOperations $poolAdmin): JsonResponse
    {
        return response()->json(['data' => $poolAdmin->publishedTemplates($league, $this->userId($request))]);
    }

    public function templatePreview(Request $request, int $league, int $template, LeaguePoolAdminOperations $poolAdmin): JsonResponse
    {
        $userId = $this->userId($request);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:10', 'max:100'],
        ]);

        return response()->json($poolAdmin->templatePreview($league, $template, $userId, (int) ($validated['per_page'] ?? 36)));
    }

    public function applyTemplate(ApplyLeaguePokemonTemplateRequest $request, int $league, int $template, LeaguePoolAdminOperations $poolAdmin): RedirectResponse
    {
        $poolAdmin->applyTemplate($league, $template, $request->boolean('confirm_replace'));

        return redirect()
            ->route('leagues.admin.pokemon-pool', ['league' => $league])
            ->with('success', 'League Pokémon pool updated from template.');
    }

    public function updatePokemon(UpdateLeaguePokemonCostRequest $request, int $league, int $leaguePokemon, LeaguePoolAdminOperations $poolAdmin): RedirectResponse
    {
        $poolAdmin->updateCost($league, $leaguePokemon, $request->integer('cost'));

        return back()->with('success', 'Cost updated.');
    }

    public function destroy(Request $request, int $league, int $leaguePokemon, LeaguePoolAdminOperations $poolAdmin): RedirectResponse
    {
        $poolAdmin->removePokemon($league, $leaguePokemon, $this->userId($request));

        return back()->with('success', 'Pokémon removed from the league pool.');
    }

    public function store(StoreLeaguePokemonRequest $request, int $league, LeaguePoolAdminOperations $poolAdmin): RedirectResponse
    {
        $poolAdmin->addPokemon($league, $request->integer('pokedex_id'), $request->integer('cost'));

        return back()->with('success', 'Pokémon added to the league pool.');
    }

    public function importCsv(ImportLeaguePokemonCsvRequest $request, int $league, LeaguePoolAdminOperations $poolAdmin): RedirectResponse
    {
        return back()->with('success', $poolAdmin->importCsv($league, $request->file('csv_file')));
    }

    public function pokedexSearch(Request $request, int $league, LeaguePoolAdminOperations $poolAdmin): JsonResponse
    {
        $userId = $this->userId($request);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'type1' => ['sometimes', 'nullable', 'string', 'max:30'],
            'type2' => ['sometimes', 'nullable', 'string', 'max:30'],
            'generation' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:99'],
            'per_page' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'exclude_in_pool' => ['sometimes', 'boolean'],
        ]);

        return response()->json($poolAdmin->pokedexSearch(
            $league,
            $userId,
            [
                'search' => isset($validated['search']) ? trim((string) $validated['search']) : '',
                'type1' => isset($validated['type1']) ? trim((string) $validated['type1']) : '',
                'type2' => isset($validated['type2']) ? trim((string) $validated['type2']) : '',
                'generation' => isset($validated['generation']) ? (int) $validated['generation'] : null,
            ],
            (int) ($validated['per_page'] ?? 36),
            $request->boolean('exclude_in_pool'),
        ));
    }

    private function userId(Request $request): int
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        return (int) $userId;
    }
}
