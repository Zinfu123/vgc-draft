<?php

namespace App\Http\Requests\Concerns;

use App\Modules\Matches\Models\Set;

trait ResolvesRouteSet
{
    /**
     * Resolve the `{set}` route parameter to its model, or 404.
     */
    protected function routeSet(): Set
    {
        $set = $this->route('set');

        if ($set instanceof Set) {
            return $set;
        }

        return Set::query()->findOrFail((int) $set);
    }
}
