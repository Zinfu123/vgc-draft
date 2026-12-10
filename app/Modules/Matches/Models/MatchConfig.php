<?php

namespace App\Modules\Matches\Models;

use Illuminate\Database\Eloquent\Model;

class MatchConfig extends Model
{
    protected $table = 'match_configs';

    public const DEFAULT_BEST_OF = 3;

    /** @var list<int> */
    public const BEST_OF_OPTIONS = [1, 3];

    protected $fillable = [
        'league_id',
        'number_of_pools',
        'frequency_type',
        'frequency_value',
        'status',
        'enforce_round_count',
        'round_count',
        'best_of',
        'require_team_match_pokepaste_before_results',
        'require_replays_before_results',
        'auto_complete_set_from_replays',
        'overdue_grace_days',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enforce_round_count' => 'boolean',
            'require_team_match_pokepaste_before_results' => 'boolean',
            'require_replays_before_results' => 'boolean',
            'auto_complete_set_from_replays' => 'boolean',
            'overdue_grace_days' => 'integer',
            'best_of' => 'integer',
        ];
    }

    /**
     * Game wins a team needs to take a set in a best-of-N league.
     */
    public static function winsNeededFor(?int $bestOf): int
    {
        $bestOf = in_array($bestOf, self::BEST_OF_OPTIONS, true) ? $bestOf : self::DEFAULT_BEST_OF;

        return intdiv($bestOf, 2) + 1;
    }

    /**
     * Best-of length for a league, falling back to the default when the league has no match config.
     */
    public static function bestOfForLeague(int $leagueId): int
    {
        $bestOf = self::query()->where('league_id', $leagueId)->value('best_of');

        return in_array((int) $bestOf, self::BEST_OF_OPTIONS, true) ? (int) $bestOf : self::DEFAULT_BEST_OF;
    }

    /**
     * Whether a final score is a completed set: one side reached the wins needed, the other did not.
     */
    public static function isValidFinalScore(int $team1Score, int $team2Score, int $bestOf): bool
    {
        $needed = self::winsNeededFor($bestOf);

        return ($team1Score === $needed && $team2Score >= 0 && $team2Score < $needed)
            || ($team2Score === $needed && $team1Score >= 0 && $team1Score < $needed);
    }

    /**
     * Standings points for one side of a finished set: 3 for a clean sweep, 2 for a win that dropped a game,
     * 1 for a loss that took a game, 0 for a clean loss.
     */
    public static function victoryPointsFor(int $playerScore, int $opponentScore): int
    {
        if ($playerScore > $opponentScore) {
            return $opponentScore === 0 ? 3 : 2;
        }

        if ($playerScore < $opponentScore) {
            return $playerScore > 0 ? 1 : 0;
        }

        return 0;
    }
}
