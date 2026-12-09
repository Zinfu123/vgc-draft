<?php

namespace App\Modules\Draft\Models;

use App\Modules\Teams\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A coach's private "what if" roster for a league's draft, built in the draft planner.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property list<int> $league_pokemon_ids
 * @property string|null $notes
 */
class DraftPlan extends Model
{
    public const MaxPlansPerTeam = 10;

    public const MaxPokemonPerPlan = 20;

    protected $table = 'draft_plans';

    protected $fillable = [
        'team_id',
        'name',
        'league_pokemon_ids',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'league_pokemon_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
