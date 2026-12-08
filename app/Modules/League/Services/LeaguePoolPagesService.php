<?php

namespace App\Modules\League\Services;

use App\Kernel\Contracts\LeaguePoolPages;
use App\Models\User;
use App\Modules\League\Actions\CreateEditLeaguePokemonAction;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Actions\ReadLeagueDraftAction;
use App\Modules\League\Actions\ReadLeaguePokemonAction;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Teams\Actions\ReadTeamAction;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class LeaguePoolPagesService implements LeaguePoolPages
{
    /**
     * Pool builder regulation filter value that lists every Pokémon.
     */
    public const ALL_REGULATIONS = 'all';

    public function __construct(
        private LeaguePoolBuilderService $poolBuilder,
        private LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction,
        private ReadLeaguePokemonAction $readLeaguePokemonAction,
        private ReadTeamAction $readTeamAction,
        private ReadLeagueDraftAction $readLeagueDraftAction,
        private CreateEditLeaguePokemonAction $createEditLeaguePokemonAction,
    ) {}

    public function pokemonPageProps(int $leagueId, int $userId): array
    {
        $league = League::query()->findOrFail($leagueId);

        $teams = ($this->readTeamAction)(['league_id' => $league->id, 'command' => 'league']);
        $viewer = User::query()->find($userId);
        $adminFlag = $viewer !== null && $viewer->can('admin', $league) ? 1 : 0;
        $matchConfig = MatchConfig::query()->where('league_id', $league->id)->first();
        if ($matchConfig === null) {
            $matchConfig = (object) [
                'id' => 0,
                'league_id' => $league->id,
                'number_of_pools' => 0,
                'wins_required' => 0,
                'frequency_type' => 0,
                'frequency_value' => 0,
                'duration' => 0,
                'status' => 0,
                'require_replays_before_results' => false,
                'auto_complete_set_from_replays' => false,
            ];
        }
        if ($league->logo !== null) {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('s3-league-logos');
            $league->logo = str_replace('\\', '/', $disk->url($league->logo));
        }

        return [
            'league' => $league,
            'section' => 'pokemon',
            'teams' => $teams,
            'draft' => ($this->readLeagueDraftAction)(['league_id' => $league->id]),
            'adminFlag' => $adminFlag,
            'matchConfig' => $matchConfig,
            'pool' => ($this->readLeaguePokemonAction)(['league_id' => $league->id, 'command' => 'all_with_status']),
        ];
    }

    public function importPoolCsv(int $leagueId, UploadedFile $csvFile): void
    {
        ($this->createEditLeaguePokemonAction)([
            'league_id' => $leagueId,
            'csv_file' => $csvFile,
        ]);
    }

    public function templateCatalogPageProps(bool $canManageTemplates): array
    {
        $templates = LeaguePokemonTemplate::query()
            ->published()
            ->with('versionGroup')
            ->orderBy('name')
            ->get();

        $byGeneration = $templates->groupBy(fn (LeaguePokemonTemplate $t): int => (int) ($t->versionGroup?->generation ?? 0))
            ->sortKeysDesc()
            ->map(function ($group) {
                return $group->groupBy(fn (LeaguePokemonTemplate $t): string => $t->versionGroup?->name ?? 'Unknown')
                    ->map(fn ($items) => $items->values()->map(fn (LeaguePokemonTemplate $t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                        'slug' => $t->slug,
                        'description' => $t->description,
                        'version_group' => $t->versionGroup !== null ? [
                            'id' => $t->versionGroup->id,
                            'name' => $t->versionGroup->name,
                            'slug' => $t->versionGroup->slug,
                            'generation' => $t->versionGroup->generation,
                        ] : null,
                    ])->values()->all());
            });

        return [
            'templatesByGeneration' => $byGeneration,
            'versionGroups' => VersionGroup::query()->orderByDesc('sort_order')->get(['id', 'name', 'slug', 'generation']),
            'canManageTemplates' => $canManageTemplates,
        ];
    }

    public function templateCatalogPreview(string $slug): ?array
    {
        $template = LeaguePokemonTemplate::query()->where('slug', $slug)->first();
        if ($template === null || ! $template->is_published) {
            return null;
        }

        $template->loadMissing('versionGroup');

        $rows = $template->rows()
            ->join('pokedex', 'league_pokemon_template_rows.pokedex_id', '=', 'pokedex.id')
            ->orderByDesc('league_pokemon_template_rows.cost')
            ->get([
                'league_pokemon_template_rows.pokedex_id',
                'league_pokemon_template_rows.cost',
                'pokedex.name',
                'pokedex.nationaldex_id',
            ]);

        return [
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
                'description' => $template->description,
                'version_group' => $template->versionGroup !== null ? [
                    'name' => $template->versionGroup->name,
                    'generation' => $template->versionGroup->generation,
                ] : null,
            ],
            'rows' => $rows->map(fn ($r) => [
                'pokedex_id' => $r->pokedex_id,
                'cost' => (int) $r->cost,
                'name' => $r->name,
                'nationaldex_id' => $r->nationaldex_id,
            ])->values()->all(),
        ];
    }

    public function poolBuilderPageProps(int $leagueId, int $userId, string $regulationSlug): array
    {
        $user = User::query()->findOrFail($userId);
        $league = $this->leagueForAdmin($leagueId, $user);

        $leagueVersionGroup = $league->versionGroup();
        $regulations = collect($this->poolBuilder->regulationOptions());

        $showAll = $regulationSlug === self::ALL_REGULATIONS;
        $versionGroup = match (true) {
            $showAll => null,
            $regulationSlug !== '' && $regulations->contains('slug', $regulationSlug) => VersionGroup::query()->where('slug', $regulationSlug)->first(),
            default => $leagueVersionGroup,
        };
        $selected = $versionGroup === null ? null : $regulations->firstWhere('slug', $versionGroup->slug);

        return [
            ...($this->leagueDetailLayoutDataAction)($league),
            'catalog' => $this->poolBuilder->catalog($league, $versionGroup),
            'pool' => $this->poolBuilder->poolState($league),
            'editable' => $this->poolBuilder->isPoolEditable($league),
            'gameName' => $selected['name'] ?? $versionGroup?->name,
            'regulations' => $regulations->values()->all(),
            'regulation' => $versionGroup?->slug ?? self::ALL_REGULATIONS,
            'regulationHasData' => (bool) ($selected['has_data'] ?? false),
            'leagueRegulation' => $leagueVersionGroup?->slug,
            'draftPoints' => $league->draftConfig?->draft_points,
            'minimumDrafts' => $league->draftConfig?->minimum_drafts,
            'templates' => LeaguePokemonTemplate::query()
                ->published()
                ->with('versionGroup:id,name')
                ->withCount('rows')
                ->orderBy('name')
                ->get()
                ->map(fn (LeaguePokemonTemplate $template): array => [
                    'id' => (int) $template->id,
                    'name' => (string) $template->name,
                    'rows_count' => (int) $template->rows_count,
                    'game' => $template->versionGroup?->name,
                ])
                ->values(),
            'copyableLeagues' => $this->poolBuilder->copyableLeagues($user, $league),
        ];
    }

    public function poolBuilderTemplateRows(int $leagueId, int $templateId, int $userId): array
    {
        $this->leagueForAdmin($leagueId, User::query()->findOrFail($userId));

        $template = LeaguePokemonTemplate::query()->findOrFail($templateId);
        abort_unless($template->is_published, 404);

        return $this->poolBuilder->templateRows($template);
    }

    public function poolBuilderLeagueRows(int $leagueId, int $sourceLeagueId, int $userId): array
    {
        $user = User::query()->findOrFail($userId);
        $this->leagueForAdmin($leagueId, $user);
        $source = $this->leagueForAdmin($sourceLeagueId, $user);

        return $this->poolBuilder->leagueRows($source);
    }

    public function poolBuilderParsePaste(string $text): array
    {
        try {
            return $this->poolBuilder->parsePaste($text);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }
    }

    public function poolBuilderSave(int $leagueId, array $rows): string
    {
        $league = League::query()->findOrFail($leagueId);

        if (! $this->poolBuilder->isPoolEditable($league)) {
            abort(403, 'The Pokémon pool cannot be edited during the current league phase.');
        }

        try {
            $result = $this->poolBuilder->save($league, $rows);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rows' => $e->getMessage()]);
        }

        return "Pool saved: {$result['added']} added, {$result['updated']} cost changes, {$result['removed']} removed.";
    }

    private function leagueForAdmin(int $leagueId, User $user): League
    {
        $league = League::query()->findOrFail($leagueId);
        Gate::forUser($user)->authorize('admin', $league);

        return $league;
    }
}
