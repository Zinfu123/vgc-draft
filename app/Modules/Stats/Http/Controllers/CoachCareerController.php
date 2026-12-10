<?php

namespace App\Modules\Stats\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\CoachCareerPages;
use Inertia\Inertia;
use Inertia\Response;

class CoachCareerController extends Controller
{
    public function index(CoachCareerPages $pages): Response
    {
        return Inertia::render('coaches/Index', $pages->indexPageProps());
    }

    public function show(int $user, CoachCareerPages $pages): Response
    {
        $props = $pages->showPageProps($user);
        abort_if($props === null, 404);

        return Inertia::render('coaches/Show', $props);
    }
}
