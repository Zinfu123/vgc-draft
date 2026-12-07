<?php

namespace App\Modules\League\Services;

use App\Kernel\Contracts\LeaguePoolAdminOperations;
use App\Models\User;
use App\Modules\League\Actions\LeagueDetailLayoutDataAction;
use App\Modules\League\Actions\ReadLeaguePokemonAction;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Models\LeaguePokemonTemplateRow;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Services\PokedexFilterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class LeaguePoolAdminService implements LeaguePoolAdminOperations
{
    /**
     * @var list<string>
     */
    private const TYPE_OPTIONS = [
        'Bug',
        'Dark',
        'Dragon',
        'Electric',
        'Fairy',
        'Fighting',
        'Fire',
        'Flying',
        'Ghost',
        'Grass',
        'Ground',
        'Ice',
        'Normal',
        'Poison',
        'Psychic',
        'Rock',
        'Steel',
        'Water',
    ];

    public function __construct(
        private ReadLeaguePokemonAction $readLeaguePokemonAction,
        private LeaguePokemonPoolReplaceEvaluator $replaceEvaluator,
        private LeagueDetailLayoutDataAction $leagueDetailLayoutDataAction,
        private ApplyLeaguePokemonTemplateService $applyTemplateService,
        private LeaguePokemonDeletionEvaluator $deletionEvaluator,
        private ImportLeaguePokemonToLeagueFromCsvService $importCsvService,
        private PokedexFilterService $pokedexFilterService,
    ) {}

    public function poolPageProps(int $leagueId, int $userId): array
    {
        $league = $this->leagueForAdmin($leagueId, $userId);

        $verdict = $this->replaceEvaluator->evaluate($league);
        $hasPool = LeaguePokemon::query()->where('league_id', $league->id)->exists();

        return [
            ...($this->leagueDetailLayoutDataAction)($league),
            'templates' => $this->templateSummaries(),
            'pool' => ($this->readLeaguePokemonAction)(['league_id' => $league->id, 'command' => 'all_with_status']),
            'poolReplace' => [
                'has_pool' => $hasPool,
                'allowed' => $verdict['allowed'],
                'blocked_reason' => $verdict['reason'],
            ],
            'pokedexTypeOptions' => self::TYPE_OPTIONS,
            'pokedexGenerationOptions' => PokedexFilterService::generationFilterOptionInts(),
        ];
    }

    public function publishedTemplates(int $leagueId, int $userId): array
    {
        $this->leagueForAdmin($leagueId, $userId);

        return $this->templateSummaries();
    }

    public function templatePreview(int $leagueId, int $templateId, int $userId, int $perPage): array
    {
        $this->leagueForAdmin($leagueId, $userId);
        $template = $this->publishedTemplate($templateId);

        return LeaguePokemonTemplateRow::query()
            ->where('league_pokemon_template_id', $template->id)
            ->join('pokedex', 'league_pokemon_template_rows.pokedex_id', '=', 'pokedex.id')
            ->select(
                'league_pokemon_template_rows.id',
                'league_pokemon_template_rows.cost',
                'pokedex.name',
                'pokedex.sprite_url',
                'pokedex.type1',
                'pokedex.type2',
                'pokedex.nationaldex_id',
            )
            ->orderByDesc('league_pokemon_template_rows.cost')
            ->orderBy('pokedex.name')
            ->paginate($perPage)
            ->withQueryString()
            ->toArray();
    }

    public function applyTemplate(int $leagueId, int $templateId, bool $confirmReplace): void
    {
        $league = $this->editableLeague($leagueId);
        $template = $this->publishedTemplate($templateId);

        try {
            $this->applyTemplateService->apply($league, $template, $confirmReplace);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'template' => $e->getMessage(),
            ]);
        }
    }

    public function updateCost(int $leagueId, int $leaguePokemonId, int $cost): void
    {
        $league = $this->editableLeague($leagueId);
        $leaguePokemon = $this->leaguePokemonInLeague($league, $leaguePokemonId);

        $leaguePokemon->cost = $cost;
        $leaguePokemon->save();
    }

    public function removePokemon(int $leagueId, int $leaguePokemonId, int $userId): void
    {
        $this->leagueForAdmin($leagueId, $userId);
        $league = $this->editableLeague($leagueId);
        $leaguePokemon = $this->leaguePokemonInLeague($league, $leaguePokemonId);

        $verdict = $this->deletionEvaluator->evaluate($leaguePokemon);
        if (! $verdict['allowed']) {
            throw ValidationException::withMessages([
                'delete' => $verdict['reason'] ?? 'Cannot delete this Pokémon.',
            ]);
        }

        $leaguePokemon->delete();
    }

    public function addPokemon(int $leagueId, int $pokedexId, int $cost): void
    {
        $league = $this->editableLeague($leagueId);
        $pokedex = Pokedex::query()->findOrFail($pokedexId);

        LeaguePokemon::query()->updateOrCreate(
            [
                'league_id' => $league->id,
                'pokedex_id' => $pokedex->id,
            ],
            [
                'name' => $pokedex->name,
                'cost' => $cost,
            ]
        );
    }

    public function importCsv(int $leagueId, UploadedFile $csvFile): string
    {
        $league = $this->editableLeague($leagueId);

        $result = $this->importCsvService->import($league->id, $csvFile);

        $message = "Imported {$result['upserted']} Pokémon (CSV).";
        if ($result['skipped_unknown_dex'] > 0) {
            $message .= " Skipped {$result['skipped_unknown_dex']} unknown nationaldex IDs.";
        }

        return $message;
    }

    public function pokedexSearch(int $leagueId, int $userId, array $filters, int $perPage, bool $excludeInPool): array
    {
        $league = $this->leagueForAdmin($leagueId, $userId);

        $exclude = $excludeInPool
            ? LeaguePokemon::query()->where('league_id', $league->id)->pluck('pokedex_id')->all()
            : null;

        return $this->pokedexFilterService->paginate($perPage, $filters, $exclude)->toArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function templateSummaries(): array
    {
        return LeaguePokemonTemplate::query()
            ->published()
            ->with(['versionGroup:id,slug,name,generation'])
            ->withCount('rows')
            ->orderBy('name')
            ->get()
            ->map(fn (LeaguePokemonTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'description' => $t->description,
                'rows_count' => (int) $t->rows_count,
                'version_group' => $t->versionGroup !== null ? [
                    'id' => $t->versionGroup->id,
                    'slug' => $t->versionGroup->slug,
                    'name' => $t->versionGroup->name,
                    'generation' => (int) $t->versionGroup->generation,
                ] : null,
            ])
            ->values()
            ->all();
    }

    private function leagueForAdmin(int $leagueId, int $userId): League
    {
        $league = League::query()->findOrFail($leagueId);
        Gate::forUser(User::query()->findOrFail($userId))->authorize('admin', $league);

        return $league;
    }

    private function editableLeague(int $leagueId): League
    {
        $league = League::query()->findOrFail($leagueId);

        $allowed = $league->status === LeagueStatus::Registration
            || ($league->status === LeagueStatus::Staging && $league->staging_sub_status === LeagueStagingStatus::PreDraft);

        if (! $allowed) {
            abort(403, 'The Pokémon pool cannot be edited during the current league phase.');
        }

        return $league;
    }

    private function publishedTemplate(int $templateId): LeaguePokemonTemplate
    {
        $template = LeaguePokemonTemplate::query()->findOrFail($templateId);
        abort_unless($template->is_published, 404);

        return $template;
    }

    private function leaguePokemonInLeague(League $league, int $leaguePokemonId): LeaguePokemon
    {
        $leaguePokemon = LeaguePokemon::query()->findOrFail($leaguePokemonId);
        abort_if((int) $leaguePokemon->league_id !== (int) $league->id, 404);

        return $leaguePokemon;
    }
}
