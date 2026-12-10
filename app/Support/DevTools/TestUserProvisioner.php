<?php

namespace App\Support\DevTools;

use App\Kernel\Contracts\TeamOperations;
use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates Dev test coaches and puts them into leagues.
 */
class TestUserProvisioner
{
    public function __construct(private TeamOperations $teamOperations) {}

    /**
     * Create the next $count numbered test users ("Test Coach 07", coach07@domain).
     *
     * @return Collection<int, User>
     */
    public function createUsers(int $count): Collection
    {
        $count = max(1, min($count, 32));
        $next = $this->highestCoachNumber() + 1;
        $this->backfillDiscordStubs();

        return collect(range($next, $next + $count - 1))->map(function (int $number): User {
            $label = str_pad((string) $number, 2, '0', STR_PAD_LEFT);

            $user = new User([
                'name' => 'Test Coach '.$label,
                'email' => 'coach'.$label.'@'.DevTools::emailDomain(),
                'password' => Str::random(40),
                'showdown_username' => 'devcoach'.$label,
                'discord_id' => self::discordStubFor($label),
                'discord_username' => 'devcoach'.$label,
            ]);
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });
    }

    /**
     * @return Collection<int, User>
     */
    public function testUsers(): Collection
    {
        return User::query()
            ->where('email', 'like', '%@'.DevTools::emailDomain())
            ->orderBy('id')
            ->get();
    }

    /**
     * Give a Registration-phase league $count more test coaches, each with a team,
     * creating test users when there are not enough free ones.
     *
     * @return Collection<int, Team>
     */
    public function fillLeague(League $league, int $count): Collection
    {
        if ($league->status !== LeagueStatus::Registration) {
            throw ValidationException::withMessages([
                'league_id' => 'Only leagues in Registration can take new teams.',
            ]);
        }

        $count = max(1, min($count, 32));
        $takenUserIds = Team::query()->where('league_id', $league->id)->whereNotNull('user_id')->pluck('user_id')->all();

        $freeUsers = $this->testUsers()
            ->reject(fn (User $user): bool => in_array($user->id, $takenUserIds, true) || $user->id === (int) $league->league_owner)
            ->take($count)
            ->values();

        if ($freeUsers->count() < $count) {
            $freeUsers = $freeUsers->concat($this->createUsers($count - $freeUsers->count()));
        }

        return $freeUsers->map(function (User $user) use ($league): Team {
            return DB::transaction(function () use ($user, $league): Team {
                $request = Request::create('/teams', 'POST', [
                    'name' => Str::limit($user->name, 30, ''),
                    'league_id' => $league->id,
                    'user_id' => $user->id,
                    'showdown_username' => $user->showdown_username,
                ]);
                $this->teamOperations->createTeam($request);

                return Team::query()->where('league_id', $league->id)->where('user_id', $user->id)->firstOrFail();
            });
        });
    }

    /**
     * Trades require a linked Discord account. Test coaches get a non-numeric stub id,
     * which can never match a real Discord snowflake, so they can trade without a
     * real Discord login and any mention renders as plain text.
     */
    public static function discordStubFor(string $label): string
    {
        return 'devtest-'.$label;
    }

    /**
     * Give test coaches created before stubs existed a Discord stub too.
     */
    public function backfillDiscordStubs(): void
    {
        $this->testUsers()->whereNull('discord_id')->each(function (User $user): void {
            $label = (string) preg_replace('/\D/', '', Str::before($user->email, '@'));
            $user->forceFill([
                'discord_id' => self::discordStubFor($label),
                'discord_username' => $user->discord_username ?? 'devcoach'.$label,
            ])->save();
        });
    }

    private function highestCoachNumber(): int
    {
        return (int) $this->testUsers()
            ->map(fn (User $user): int => (int) preg_replace('/\D/', '', Str::before($user->email, '@')))
            ->max();
    }
}
