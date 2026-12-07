<?php

namespace App\Modules\V2\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\CalendarOperations;
use App\Kernel\Contracts\DashboardOperations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardOperations $dashboard, CalendarOperations $calendar): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $userId = (int) $user->id;

        return Inertia::render('Dashboard', [
            'userName' => $user->name,
            'userStats' => fn (): array => $dashboard->userStats($userId),
            'usersActiveLeagues' => fn (): iterable => $dashboard->activeLeagues($userId),
            'usersPastLeagues' => fn (): iterable => $dashboard->pastLeagues($userId),
            'openLeagues' => fn (): iterable => $dashboard->openLeagues($userId),
            'calendarEvents' => Inertia::defer(fn (): array => $calendar->eventsForUser($userId)),
        ]);
    }
}
