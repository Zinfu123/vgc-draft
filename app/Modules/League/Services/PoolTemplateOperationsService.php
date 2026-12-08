<?php

namespace App\Modules\League\Services;

use App\Kernel\Contracts\PoolTemplateOperations;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\Pokedex\Models\VersionGroup;
use InvalidArgumentException;

class PoolTemplateOperationsService implements PoolTemplateOperations
{
    public function __construct(
        private ImportLeaguePokemonTemplateCsvService $importCsvService,
        private CreateLeaguePokemonTemplateFromLeaguePoolService $fromLeagueService,
    ) {}

    public function managePageProps(): array
    {
        $templates = LeaguePokemonTemplate::query()
            ->with('versionGroup')
            ->withCount('rows')
            ->orderBy('name')
            ->get()
            ->map(fn (LeaguePokemonTemplate $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
                'is_published' => (bool) $template->is_published,
                'rows_count' => (int) $template->rows_count,
                'version_group' => $template->versionGroup?->name,
                'updated_at' => $template->updated_at?->toIso8601String(),
            ])
            ->all();

        return [
            'templates' => $templates,
            'versionGroups' => VersionGroup::query()->orderByDesc('sort_order')->get(['id', 'name', 'slug', 'generation']),
        ];
    }

    public function importCsv(string $absolutePath, array $options): array
    {
        try {
            $result = $this->importCsvService->import(
                $absolutePath,
                $options['name'],
                $options['slug'] ?? null,
                (bool) ($options['replace'] ?? false),
                $options['version_group_id'] ?? null,
                (bool) ($options['publish'] ?? true),
            );
        } catch (InvalidArgumentException $e) {
            return ['errors' => ['csv_file' => $this->webMessage($e->getMessage())]];
        }

        $message = "Imported {$result['rows_imported']} Pokémon into \"{$result['template']->name}\".";
        if ($result['rows_skipped_unknown_dex'] > 0) {
            $message .= " Skipped {$result['rows_skipped_unknown_dex']} unknown National Dex IDs.";
        }

        return ['success' => $message];
    }

    public function copyFromLeague(int $leagueId, array $options): array
    {
        try {
            $result = $this->fromLeagueService->createFromLeague(
                $leagueId,
                $options['name'],
                $options['slug'] ?? null,
                (bool) ($options['replace'] ?? false),
                $options['version_group_id'] ?? null,
                (bool) ($options['publish'] ?? true),
            );
        } catch (InvalidArgumentException $e) {
            return ['errors' => ['league_id' => $this->webMessage($e->getMessage())]];
        }

        return ['success' => "Copied {$result['rows_written']} Pokémon into \"{$result['template']->name}\"."];
    }

    public function setPublished(int $templateId, bool $isPublished): array
    {
        $template = LeaguePokemonTemplate::query()->findOrFail($templateId);
        $template->is_published = $isPublished;
        $template->save();

        return ['success' => "\"{$template->name}\" is now ".($isPublished ? 'published' : 'hidden').'.'];
    }

    /**
     * The import services word their errors for the CLI; point web users at the form instead.
     */
    private function webMessage(string $message): string
    {
        return str_replace(
            ['Use --replace to overwrite its rows.', 'provide a --slug', 'provide --slug'],
            ['Tick "Replace existing" to overwrite it.', 'provide a slug', 'provide a slug'],
            $message,
        );
    }
}
