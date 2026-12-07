<?php

namespace App\Modules\Dashboard\Services;

use App\Kernel\Contracts\DashboardOperations;
use App\Modules\Dashboard\Actions\ReadDashboardAction;

class DashboardOperationsService implements DashboardOperations
{
    public function __construct(
        private ReadDashboardAction $readDashboardAction,
    ) {}

    public function userStats(int $userId): array
    {
        return ($this->readDashboardAction)(['command' => 'userStats', 'user_id' => $userId]);
    }

    public function activeLeagues(int $userId): iterable
    {
        return ($this->readDashboardAction)(['command' => 'usersActiveLeagues', 'user_id' => $userId]);
    }

    public function pastLeagues(int $userId): iterable
    {
        return ($this->readDashboardAction)(['command' => 'usersPastLeagues', 'user_id' => $userId]);
    }

    public function openLeagues(int $userId): iterable
    {
        return ($this->readDashboardAction)(['command' => 'openLeagues', 'user_id' => $userId]);
    }
}
