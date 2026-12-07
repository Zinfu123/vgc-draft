<?php

namespace App\Modules\V2\Matches\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Match\SaveMatchConfigRequest;
use App\Kernel\Contracts\MatchSetOperations;
use Illuminate\Http\RedirectResponse;

class MatchConfigController extends Controller
{
    public function update(SaveMatchConfigRequest $request, int $league, MatchSetOperations $matchSetOperations): RedirectResponse
    {
        $matchSetOperations->saveMatchConfig($league, $request->validated());

        return back()->with('success', 'Match config saved.');
    }
}
