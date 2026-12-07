<?php

namespace App\Kernel\Contracts;

interface LeagueHealthOperations
{
    /**
     * Things a league admin should look at, most urgent first.
     *
     * @return list<array{key: string, severity: 'warning'|'info', message: string, count: int, action: array{label: string, href: string}|null}>
     */
    public function attentionItems(int $leagueId): array;

    /**
     * @return list<int> ids of leagues in Registration, Staging, Regular Season or Playoffs
     */
    public function activeLeagueIds(): array;
}
