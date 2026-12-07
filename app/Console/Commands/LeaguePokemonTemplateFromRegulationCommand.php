<?php

namespace App\Console\Commands;

use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Services\BuildRegulationPoolTemplateService;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Console\Command;
use InvalidArgumentException;

class LeaguePokemonTemplateFromRegulationCommand extends Command
{
    protected $signature = 'league:pokemon-template-from-regulation
                            {slug?* : Version group slug(s); defaults to every Pokémon Champions regulation in config(pokemon.version_group_sources)}
                            {--refresh : Rebuild templates that already exist (overwrites any cost edits)}
                            {--no-publish : Create or update the templates as unpublished}
                            {--dry-run : Show the costs that would be written without saving}';

    protected $description = 'Build a regulation pool template from its draft board CSV, or from every legal Pokémon with costs tiered from ladder usage and base stat totals.';

    public function handle(BuildRegulationPoolTemplateService $service): int
    {
        $slugs = (array) $this->argument('slug');
        if ($slugs === []) {
            /** @var array<string, array{mod: string|null, gen: int}> $sources */
            $sources = (array) config('pokemon.version_group_sources', []);
            $slugs = array_keys(array_filter($sources, fn (array $source): bool => $source['mod'] === 'champions'));
        }

        $failed = false;
        foreach ($slugs as $slug) {
            $versionGroup = VersionGroup::query()->where('slug', $slug)->first();
            if ($versionGroup === null) {
                $this->warn("Skipping [{$slug}]: no version group row yet. Run pokemon:setup-regulation {$slug} first.");

                continue;
            }

            $templateSlug = BuildRegulationPoolTemplateService::templateSlugFor($versionGroup);
            if (! $this->option('refresh') && ! $this->option('dry-run') && LeaguePokemonTemplate::query()->where('slug', $templateSlug)->exists()) {
                $this->line("[{$slug}] template [{$templateSlug}] already exists; skipping. Pass --refresh to rebuild it.");

                continue;
            }

            try {
                $result = $service->build(
                    $versionGroup,
                    refresh: (bool) $this->option('refresh'),
                    isPublished: ! (bool) $this->option('no-publish'),
                    dryRun: (bool) $this->option('dry-run'),
                );
            } catch (InvalidArgumentException $e) {
                $this->warn($e->getMessage());
                $failed = true;

                continue;
            }

            $count = count($result['rows']);
            $usageNote = match (true) {
                $result['source'] === 'board' => 'costs from the draft board',
                $result['usage_period'] !== null => "{$result['priced_from_usage']} priced from {$result['usage_period']} ladder usage",
                default => 'no ladder usage imported yet, priced by base stat total',
            };
            foreach ($result['merged'] as $merge) {
                $this->line("  merged {$merge} (drafted as one species; kept the higher cost)");
            }
            if ($result['unknown'] !== []) {
                $this->warn('  not in the pokedex, skipped: '.implode(', ', $result['unknown']));
            }

            if ($this->option('dry-run')) {
                $this->info("[{$slug}] would write {$count} Pokémon ({$usageNote}).");
                $this->table(
                    ['Pokémon', 'Cost', 'Usage %', 'BST'],
                    array_map(fn (array $row): array => [$row['name'], $row['cost'], $row['usage_percent'] ?? '—', $row['base_stat_total'] ?? '—'], $result['rows'])
                );

                continue;
            }

            $verb = $result['created'] ? 'Created' : 'Rebuilt';
            $this->info("{$verb} template #{$result['template']?->id} \"{$result['template']?->name}\" with {$count} Pokémon ({$usageNote}).");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
