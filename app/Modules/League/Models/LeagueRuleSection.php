<?php

namespace App\Modules\League\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeagueRuleSection extends Model
{
    /** Auto sections a commissioner note can be attached to. */
    public const ATTACHABLE_SECTIONS = ['draft', 'battle', 'trading', 'timeline'];

    protected $fillable = [
        'league_id',
        'attached_to',
        'title',
        'body',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<League, $this>
     */
    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}
