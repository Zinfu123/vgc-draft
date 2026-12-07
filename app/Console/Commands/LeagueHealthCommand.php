<?php

namespace App\Console\Commands;

use App\Kernel\Contracts\LeagueHealthOperations;
use Illuminate\Console\Command;

class LeagueHealthCommand extends Command
{
    protected $signature = 'league:health
                            {league? : League ID to check. Omit to check every active league}
                            {--strict : Exit with a failure code when any warning is found}';

    protected $description = 'List what each active league needs from its admins (overdue matches, stalled drafts, missing setup, and more).';

    public function handle(LeagueHealthOperations $leagueHealth): int
    {
        $leagueArgument = $this->argument('league');
        $leagueIds = $leagueArgument !== null ? [(int) $leagueArgument] : $leagueHealth->activeLeagueIds();

        if ($leagueIds === []) {
            $this->info('No active leagues.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($leagueIds as $leagueId) {
            foreach ($leagueHealth->attentionItems($leagueId) as $item) {
                $rows[] = [$leagueId, strtoupper($item['severity']), $item['key'], $item['message']];
            }
        }

        if ($rows === []) {
            $this->info('All clear: nothing needs admin attention.');

            return self::SUCCESS;
        }

        $this->table(['League', 'Severity', 'Check', 'Details'], $rows);

        $warnings = count(array_filter($rows, fn (array $row): bool => $row[1] === 'WARNING'));
        $this->line("{$warnings} warning(s), ".(count($rows) - $warnings).' info item(s).');

        return $this->option('strict') && $warnings > 0 ? self::FAILURE : self::SUCCESS;
    }
}
