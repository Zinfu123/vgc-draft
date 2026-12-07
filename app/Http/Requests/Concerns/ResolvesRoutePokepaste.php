<?php

namespace App\Http\Requests\Concerns;

use App\Modules\Pokepaste\Models\SetTeamPokepaste;

trait ResolvesRoutePokepaste
{
    /**
     * Resolve the `{pokepaste}` route parameter (a public id) to its model, or 404.
     */
    protected function routePokepaste(): SetTeamPokepaste
    {
        $pokepaste = $this->route('pokepaste');

        if ($pokepaste instanceof SetTeamPokepaste) {
            return $pokepaste;
        }

        return SetTeamPokepaste::query()->where('public_id', (string) $pokepaste)->firstOrFail();
    }
}
