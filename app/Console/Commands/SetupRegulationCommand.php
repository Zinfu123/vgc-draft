<?php

namespace App\Console\Commands;

use App\Enums\PokemonGame;
use App\Modules\Pokedex\Enums\GenerationalMechanic;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class SetupRegulationCommand extends Command
{
    protected $signature = 'pokemon:setup-regulation
                            {slug : Version group slug, as listed in config(pokemon.version_group_sources)}
                            {--name= : Display name (defaults to the matching PokemonGame label)}
                            {--sort-order= : Sort order; new rows default to 100 above the current highest}
                            {--mechanic=* : Generational mechanic(s): none, tera, mega, dynamax}
                            {--format-key= : Showdown/Smogon format key used by the usage-stats sync (e.g. gen9vgc2027regi)}
                            {--ladder-rating= : Smogon ladder rating cutoff for the usage-stats sync}
                            {--generate : Run `npm run showdown:generate <slug>` before ingesting}
                            {--skip-metadata : Skip reloading the global moves/abilities/items tables}
                            {--skip-template : Do not build the full legal pool template for this regulation}
                            {--dry-run : Show what would change without writing anything}';

    protected $description = 'Set up a new regulation or game version: create/update its version group row and ingest its Showdown data in one step.';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');

        /** @var array<string, array{mod: string|null, gen: int}> $sources */
        $sources = (array) config('pokemon.version_group_sources', []);
        if (! array_key_exists($slug, $sources)) {
            $this->error("[{$slug}] is not in config('pokemon.version_group_sources').");
            $this->line('Known slugs: '.(implode(', ', array_keys($sources)) ?: 'none'));
            $this->line('Add it to config/pokemon.php and to VERSION_GROUPS in scripts/showdown/generate.mjs first.');

            return self::FAILURE;
        }

        $mechanics = $this->resolveMechanics();
        if ($mechanics === null) {
            return self::FAILURE;
        }

        $game = $this->gameForSlug($slug);
        if ($game === null) {
            $this->warn("No PokemonGame enum case maps to [{$slug}], so leagues can't select it yet. Add a case to app/Enums/PokemonGame.php.");
        }

        $existing = VersionGroup::query()->where('slug', $slug)->first();
        $attributes = $this->attributesFor($slug, (int) $sources[$slug]['gen'], $existing, $game, $mechanics);

        $this->table(['Field', 'Current', 'New'], collect($attributes)->map(fn ($value, string $field): array => [
            $field,
            $this->display($existing?->getAttribute($field)),
            $this->display($value),
        ])->values()->all());

        if ($this->option('dry-run')) {
            $this->info(($existing === null ? 'Would create' : 'Would update')." version group [{$slug}], then ingest its Showdown data and build its pool template.");

            return self::SUCCESS;
        }

        if ($this->option('generate')) {
            $this->info("Generating Showdown CSVs for [{$slug}]…");
            $result = Process::path(base_path())->timeout(600)->run(['npm', 'run', 'showdown:generate', '--', $slug]);
            $this->line(trim($result->output()));
            if ($result->failed()) {
                $this->error('npm run showdown:generate failed: '.trim($result->errorOutput()));

                return self::FAILURE;
            }
        }

        $dataDir = base_path((string) config('pokemon.showdown_data_path')."/{$slug}");
        if (! is_file("{$dataDir}/pokemon.csv")) {
            $this->error("No generated data at {$dataDir}. Re-run with --generate or run `npm run showdown:generate {$slug}`.");

            return self::FAILURE;
        }

        $versionGroup = VersionGroup::query()->updateOrCreate(['slug' => $slug], $attributes);
        $this->info(($versionGroup->wasRecentlyCreated ? 'Created' : 'Updated')." version group #{$versionGroup->id} [{$slug}].");

        $ingestExitCode = $this->call('pokemon:ingest-showdown', array_filter([
            'slug' => $slug,
            '--skip-metadata' => (bool) $this->option('skip-metadata'),
        ]));

        if ($ingestExitCode !== self::SUCCESS) {
            return self::FAILURE;
        }

        if (! $this->option('skip-template')) {
            $this->call('league:pokemon-template-from-regulation', ['slug' => [$slug]]);
        }

        $this->newLine();
        $this->info("Regulation [{$slug}] is ready.");
        if (filled($versionGroup->showdown_format_key)) {
            $this->line('Usage stats for it will sync at the next 06:15 run of stats:sync-showdown-vgc-usage.');
        }
        if ($game === null) {
            $this->line('Remember: add a PokemonGame case so leagues can pick it.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<int>|null null when an unknown mechanic was passed
     */
    private function resolveMechanics(): ?array
    {
        $values = [];
        foreach ((array) $this->option('mechanic') as $name) {
            $mechanic = collect(GenerationalMechanic::cases())
                ->first(fn (GenerationalMechanic $case): bool => strtolower($case->name) === strtolower(trim((string) $name)));

            if ($mechanic === null) {
                $this->error("Unknown mechanic [{$name}]. Use one of: ".collect(GenerationalMechanic::cases())->map(fn ($case) => strtolower($case->name))->join(', ').'.');

                return null;
            }

            $values[] = $mechanic->value;
        }

        return array_values(array_unique($values));
    }

    private function gameForSlug(string $slug): ?PokemonGame
    {
        foreach (PokemonGame::cases() as $game) {
            if ($game->versionGroupSlug() === $slug) {
                return $game;
            }
        }

        return null;
    }

    /**
     * Options that were passed always win; otherwise existing values are kept
     * and new rows get sensible defaults.
     *
     * @param  list<int>  $mechanics
     * @return array<string, mixed>
     */
    private function attributesFor(string $slug, int $generation, ?VersionGroup $existing, ?PokemonGame $game, array $mechanics): array
    {
        $attributes = [
            'generation' => $generation,
            'name' => $this->option('name') ?? $existing?->name ?? $game?->label() ?? $slug,
            'sort_order' => $this->option('sort-order') !== null
                ? (int) $this->option('sort-order')
                : ($existing?->sort_order ?? ((int) VersionGroup::query()->max('sort_order')) + 100),
            'generational_mechanics' => $mechanics !== []
                ? $mechanics
                : ($existing?->generational_mechanics ?? [GenerationalMechanic::None->value]),
        ];

        if ($this->option('format-key') !== null) {
            $attributes['showdown_format_key'] = (string) $this->option('format-key');
        }

        if ($this->option('ladder-rating') !== null) {
            $attributes['showdown_ladder_rating'] = (int) $this->option('ladder-rating');
        }

        return $attributes;
    }

    private function display(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        return is_array($value) ? json_encode($value) : (string) $value;
    }
}
