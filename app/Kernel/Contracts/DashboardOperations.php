<?php

namespace App\Kernel\Contracts;

interface DashboardOperations
{
    /**
     * @return array<string, mixed>
     */
    public function userStats(int $userId): array;

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function activeLeagues(int $userId): iterable;

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function pastLeagues(int $userId): iterable;

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function openLeagues(int $userId): iterable;
}
