<?php

namespace App\Modules\V2\Calendar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\CalendarOperations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request, CalendarOperations $calendar): Response
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        $events = $calendar->eventsForUser((int) $userId);

        return Inertia::render('calendar/CalendarIndex', [
            'draftDays' => $events['draft_days'],
            'matchWeekStarts' => $events['match_week_starts'],
            'scheduledMatches' => $events['scheduled_matches'],
        ]);
    }
}
