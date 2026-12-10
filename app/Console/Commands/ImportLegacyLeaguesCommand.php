<?php

namespace App\Console\Commands;

use App\Modules\League\Services\LegacyLeagueImportService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ImportLegacyLeaguesCommand extends Command
{
    protected $signature = 'league:import-legacy
                            {path=database/data/legacy-leagues : Directory with the prototype app\'s CSV dump (one headerless CSV per table) and an optional playoffs.json}
                            {--league=* : Prototype league id to import (repeatable; default 1 and 2)}
                            {--user-map=* : Pin a prototype coach to an existing account as legacyUserId:userId (repeatable)}
                            {--commit : Write to the database. Without it the command only prints what it would do}';

    protected $description = 'Import completed leagues from the prototype app as historical leagues (no notifications are sent)';

    public function handle(LegacyLeagueImportService $importer): int
    {
        $path = $this->resolveDirectory((string) $this->argument('path'));
        if ($path === null) {
            $this->error('Directory not found: '.$this->argument('path'));

            return self::FAILURE;
        }

        $leagueIds = array_map('intval', $this->option('league') ?: [1, 2]);

        try {
            $plan = $importer->plan($path, $leagueIds, $this->parseUserMap());
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->printPlan($plan);

        if (! $this->option('commit')) {
            $this->newLine();
            $this->info('Dry run: nothing was written. Re-run with --commit to import.');

            return self::SUCCESS;
        }

        $created = $importer->import($plan);
        $this->newLine();
        foreach ($created as $legacyId => $leagueId) {
            $this->info("Prototype league {$legacyId} is now league {$leagueId}.");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function printPlan(array $plan): void
    {
        $this->table(
            ['Prototype id', 'Coach', 'Account', 'Matched by'],
            collect($plan['users'])->map(fn (array $user, int $legacyId): array => [
                $legacyId,
                $user['legacy_name'],
                $user['user_id'] ?? 'new: '.$user['placeholder_email'],
                $user['matched_by'],
            ])->values()->all(),
        );

        foreach ($plan['leagues'] as $league) {
            $this->newLine();
            $champion = $plan['users'][$league['winner_legacy_user_id']]['legacy_name'] ?? '—';
            $this->line("<options=bold>{$league['name']}</> (prototype id {$league['legacy_id']})");
            $this->line(sprintf(
                '  %d teams, %d pool pokemon (%d on rosters), %d regular-season sets, %d games with results, %s',
                count($league['teams']),
                count($league['pool']),
                collect($league['pool'])->whereNotNull('drafted_by_legacy_league_user_id')->count(),
                count($league['sets']),
                collect($league['sets'])->sum(fn (array $set): int => count($set['games'])),
                $league['playoff'] !== null ? count($league['playoff']['matches']).' playoff matches' : 'no playoffs',
            ));
            $this->line("  Draft budget: {$league['draft_budget']} points");
            $this->line("  Champion: {$champion}".($league['champion_from_standings'] ? ' (regular-season leader; no playoff data)' : ''));
            foreach ($league['warnings'] as $warning) {
                $this->warn("  {$warning}");
            }
        }
    }

    /**
     * @return array<int, int>
     */
    private function parseUserMap(): array
    {
        $map = [];
        foreach ($this->option('user-map') as $pair) {
            if (! preg_match('/^(\d+):(\d+)$/', trim($pair), $m)) {
                throw new InvalidArgumentException("Bad --user-map value \"{$pair}\"; expected legacyUserId:userId.");
            }
            $map[(int) $m[1]] = (int) $m[2];
        }

        return $map;
    }

    private function resolveDirectory(string $raw): ?string
    {
        foreach ([$raw, base_path(trim($raw, '/\\'))] as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_dir($resolved)) {
                return $resolved;
            }
        }

        return null;
    }
}
