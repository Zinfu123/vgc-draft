<?php

namespace App\Modules\Calendar\Services;

use App\Kernel\Contracts\CalendarOperations;
use App\Models\User;
use App\Modules\Calendar\Actions\ReadCalendarEventsAction;

class CalendarOperationsService implements CalendarOperations
{
    public function __construct(
        private ReadCalendarEventsAction $readCalendarEventsAction,
    ) {}

    public function eventsForUser(int $userId): array
    {
        return ($this->readCalendarEventsAction)(User::query()->findOrFail($userId));
    }
}
