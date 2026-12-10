<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\League\Services\LegacyLeagueImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MergeLegacyUserCommand extends Command
{
    protected $signature = 'user:merge-legacy
                            {placeholder : Id of the placeholder account the legacy import created}
                            {user : Id of the real account that should own that history}
                            {--commit : Write to the database. Without it the command only prints what it would do}';

    protected $description = 'Move a legacy-import placeholder coach\'s teams and titles onto their real account, then delete the placeholder';

    public function handle(): int
    {
        $placeholder = User::query()->find((int) $this->argument('placeholder'));
        $user = User::query()->find((int) $this->argument('user'));

        if ($placeholder === null || $user === null) {
            $this->error('Both accounts must exist.');

            return self::FAILURE;
        }

        if (! Str::endsWith($placeholder->email, '@'.LegacyLeagueImportService::PLACEHOLDER_EMAIL_DOMAIN)) {
            $this->error("{$placeholder->name} is not a legacy placeholder account, so it will not be merged.");

            return self::FAILURE;
        }

        if ($placeholder->is($user)) {
            $this->error('Pick two different accounts.');

            return self::FAILURE;
        }

        $sharedLeagues = DB::table('teams as placeholder_teams')
            ->join('teams as user_teams', 'user_teams.league_id', '=', 'placeholder_teams.league_id')
            ->where('placeholder_teams.user_id', $placeholder->id)
            ->where('user_teams.user_id', $user->id)
            ->pluck('placeholder_teams.league_id');

        if ($sharedLeagues->isNotEmpty()) {
            $this->error("Both accounts have a team in league(s) {$sharedLeagues->implode(', ')}, so they cannot be merged.");

            return self::FAILURE;
        }

        $counts = [
            'teams' => DB::table('teams')->where('user_id', $placeholder->id)->count(),
            'league titles' => DB::table('leagues')->where('winner', $placeholder->id)->count(),
            'leagues owned' => DB::table('leagues')->where('league_owner', $placeholder->id)->count(),
        ];

        $this->line("Moving {$placeholder->name} (#{$placeholder->id}) onto {$user->name} (#{$user->id}):");
        foreach ($counts as $label => $count) {
            $this->line("  {$count} {$label}");
        }

        if (! $this->option('commit')) {
            $this->info('Dry run: nothing was written. Re-run with --commit to merge.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($placeholder, $user): void {
            DB::table('teams')->where('user_id', $placeholder->id)->update(['user_id' => $user->id]);
            DB::table('leagues')->where('winner', $placeholder->id)->update(['winner' => $user->id]);
            DB::table('leagues')->where('league_owner', $placeholder->id)->update(['league_owner' => $user->id]);
            DB::table('users')->where('id', $placeholder->id)->delete();
        });

        $this->info('Merged.');

        return self::SUCCESS;
    }
}
