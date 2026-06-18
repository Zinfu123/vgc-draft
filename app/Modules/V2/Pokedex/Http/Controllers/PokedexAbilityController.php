<?php

namespace App\Modules\V2\Pokedex\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\PokedexPages;
use Inertia\Inertia;
use Inertia\Response;

class PokedexAbilityController extends Controller
{
    public function show(int|string $id, PokedexPages $pokedexPages): Response
    {
        return Inertia::render('pokedex/PokedexAbilityShow', $pokedexPages->abilityProps($id));
    }
}
