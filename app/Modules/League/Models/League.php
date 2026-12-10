<?php

namespace App\Modules\League\Models;

use App\Enums\PokemonGame;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\Pokedex\Models\VersionGroup;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class League extends Model
{
    use LogsActivity, Notifiable;

    /** Default cap on coaches (teams) when a league is created. */
    public const DEFAULT_MAXIMUM_TEAMS = 10;

    public const MIN_MAXIMUM_TEAMS = 2;

    public const MAX_MAXIMUM_TEAMS = 64;

    protected $table = 'leagues';

    protected $fillable = [
        'name',
        'status',
        'staging_sub_status',
        'free_trade_window_hours',
        'trades_per_team',
        'playoffs_enabled',
        'trade_deadline_at',
        'regular_season_started_at',
        'winner',
        'set_frequency',
        'logo',
        'discord_webhook_url',
        'discord_replay_webhook_url',
        'set_start_date',
        'set_end_date',
        'open',
        'require_showdown_username',
        'maximum_teams',
        'league_owner',
        'pokemon_generation',
        'pokemon_game',
        'regulation',
        'created_at',
        'updated_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (League $league): void {
            if ($league->isDirty('status') && $league->status === LeagueStatus::Completed) {
                $league->set_end_date = now()->toDateString();
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'status', 'open', 'winner'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pokemon_generation' => 'integer',
            'pokemon_game' => PokemonGame::class,
            'require_showdown_username' => 'boolean',
            'playoffs_enabled' => 'boolean',
            'free_trade_window_hours' => 'integer',
            'trades_per_team' => 'integer',
            'trade_deadline_at' => 'datetime',
            'regular_season_started_at' => 'datetime',
            'status' => LeagueStatus::class,
            'staging_sub_status' => LeagueStagingStatus::class,
        ];
    }

    public function routeNotificationForDiscord(): ?string
    {
        return $this->discord_webhook_url ?: null;
    }

    public function routeNotificationForDiscordReplay(): ?string
    {
        return $this->discord_replay_webhook_url ?: $this->discord_webhook_url ?: null;
    }

    /**
     * Whether the trade deadline has passed and trades are locked.
     */
    public function isTradeDeadlinePassed(): bool
    {
        return $this->trade_deadline_at !== null && Carbon::now()->gte($this->trade_deadline_at);
    }

    /**
     * Why trades cannot be made right now, or null when they can.
     * Mirrors the checks in the trade actions so the page can say so up front.
     */
    public function tradesClosedReason(): ?string
    {
        $phaseAllowsTrades = match ($this->status) {
            LeagueStatus::RegularSeason, LeagueStatus::Playoffs => true,
            LeagueStatus::Staging => $this->isFreeTradeWindowActive(),
            default => false,
        };

        if (! $phaseAllowsTrades) {
            return 'Trades are not allowed during the current league phase.';
        }

        if ($this->isTradeDeadlinePassed()) {
            return 'The trade deadline for this league has passed.';
        }

        return null;
    }

    /**
     * Whether the league is in a running state (Registration through Playoffs).
     */
    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /**
     * Whether the free trade window is currently open.
     * The window runs for free_trade_window_hours from the first day of the regular season.
     * Leagues still in Staging after the draft also trade freely from the end of the draft.
     */
    public function isFreeTradeWindowActive(): bool
    {
        $endsAt = $this->freeTradeWindowEndsAt();

        return $endsAt !== null && Carbon::now()->lt($endsAt);
    }

    /**
     * When the free trade window closes, or null if not applicable.
     */
    public function freeTradeWindowEndsAt(): ?Carbon
    {
        if ($this->free_trade_window_hours <= 0) {
            return null;
        }

        $opensAt = $this->freeTradeWindowOpensAt();

        return $opensAt?->copy()->addHours($this->free_trade_window_hours);
    }

    /**
     * When the free trade window opened: the start of the regular season, or the end of the
     * draft while the league is still waiting in Staging for its season start date.
     */
    private function freeTradeWindowOpensAt(): ?Carbon
    {
        if ($this->status === LeagueStatus::RegularSeason) {
            return $this->regular_season_started_at;
        }

        if ($this->status === LeagueStatus::Staging && $this->staging_sub_status === LeagueStagingStatus::FreeTradeWindow) {
            return $this->draftConfig?->draft_ended_at;
        }

        return null;
    }

    public function teams(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Modules\Teams\Models\Team::class, 'league_id');
    }

    public function draft(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\Draft\Models\Draft::class, 'league_id');
    }

    public function draftConfig(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\Draft\Models\DraftConfig::class, 'league_id');
    }

    public function matchConfig(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\Matches\Models\MatchConfig::class, 'league_id');
    }

    public function playoff(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\Playoffs\Models\Playoff::class, 'league_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Modules\League\Models\LeaguePokemon, $this>
     */
    public function leaguePokemon(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeaguePokemon::class, 'league_id');
    }

    public function winnerUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'winner');
    }

    /**
     * The league's regulation (version group slug), falling back to its game family for older rows.
     */
    public function regulationSlug(): string
    {
        return $this->regulation ?? ($this->pokemon_game ?? PokemonGame::ScarletViolet)->versionGroupSlug();
    }

    public function versionGroup(): ?VersionGroup
    {
        return VersionGroup::query()->where('slug', $this->regulationSlug())->first();
    }
}
