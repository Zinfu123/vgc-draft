<?php

namespace App\Console\Commands;

use App\Modules\Pokedex\Services\ShowdownDataIngestService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class IngestShowdownDataCommand extends Command
{
    protected $signature = 'pokemon:ingest-showdown
                            {slug? : Version group slug to ingest (e.g. scarlet-violet). Omit with --all to ingest every configured slug}
                            {--all : Ingest every slug listed in config(pokemon.version_group_sources)}
                            {--metadata-only : Only (re)load the global moves/abilities/items tables}
                            {--skip-metadata : Skip the global metadata load (assume already ingested)}';

    protected $description = 'Ingest generated Pokemon Showdown CSVs into the slug-native version tables';

    public function handle(ShowdownDataIngestService $service): int
    {
        if (! $this->option('skip-metadata')) {
            $this->info('Ingesting global metadata (moves, abilities, items)…');
            $meta = $service->ingestMetadata();
            $this->line("  moves={$meta['moves']} abilities={$meta['abilities']} items={$meta['items']}");
        }

        if ($this->option('metadata-only')) {
            $this->info('Metadata ingest complete.');

            return self::SUCCESS;
        }

        $slugs = $this->resolveSlugs();
        if ($slugs === []) {
            $this->error('Provide a slug argument or pass --all.');

            return self::FAILURE;
        }

        foreach ($slugs as $slug) {
            $this->info("Ingesting version group [{$slug}]…");
            try {
                $result = $service->ingestVersionGroup($slug);
            } catch (InvalidArgumentException $e) {
                $this->error('  '.$e->getMessage());

                return self::FAILURE;
            }

            $this->line("  pokemon={$result['pokemon']} moves={$result['moves']} abilities={$result['abilities']} items={$result['items']}");

            if ($result['created'] !== []) {
                $this->info('  Added new pokedex rows: '.implode(', ', $result['created']).'.');
            }

            if ($result['unmatched'] !== []) {
                $count = count($result['unmatched']);
                $this->warn("  {$count} CSV species had no matching pokedex row (e.g. ".implode(', ', array_slice($result['unmatched'], 0, 5)).').');
            }
        }

        $this->info('Showdown ingest complete.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function resolveSlugs(): array
    {
        if ($this->option('all')) {
            /** @var array<string, mixed> $sources */
            $sources = (array) config('pokemon.version_group_sources', []);

            return array_keys($sources);
        }

        $slug = $this->argument('slug');

        return $slug !== null && $slug !== '' ? [(string) $slug] : [];
    }
}
