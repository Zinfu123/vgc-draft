<?php

namespace App\Modules\V2\Pokepaste\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pokepaste\ParseShowdownPasteRequest;
use App\Http\Requests\Pokepaste\UpdatePokepasteDetailsVisibleRequest;
use App\Http\Requests\Pokepaste\UpdateTeamPokepasteRequest;
use App\Kernel\Contracts\PokepasteOperations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PokepasteController extends Controller
{
    public function show(Request $request, string $pokepaste, PokepasteOperations $pokepasteOperations): Response
    {
        return Inertia::render('pokepaste/PokepasteShow', $pokepasteOperations->showPageProps(
            $pokepaste,
            $request->user()?->id,
            $request->boolean('view'),
            $request->boolean('edit'),
        ));
    }

    public function update(UpdateTeamPokepasteRequest $request, string $pokepaste, PokepasteOperations $pokepasteOperations): RedirectResponse
    {
        return $pokepasteOperations->updatePaste(
            $pokepaste,
            $request->validated('slots'),
            $request->boolean('details_visible'),
        );
    }

    public function updateDetailsVisible(UpdatePokepasteDetailsVisibleRequest $request, string $pokepaste, PokepasteOperations $pokepasteOperations): RedirectResponse
    {
        return $pokepasteOperations->updateDetailsVisible($pokepaste, $request->boolean('details_visible'));
    }

    public function parse(ParseShowdownPasteRequest $request, string $pokepaste, PokepasteOperations $pokepasteOperations): JsonResponse
    {
        return $pokepasteOperations->parsePaste($pokepaste, $request->validated('paste'));
    }
}
