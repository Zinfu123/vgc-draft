<?php

namespace App\Kernel\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * League Pokémon page, the public pool template catalog, and the commissioner pool builder.
 *
 * Methods that act for a user authorize them as a league admin and abort with 403 otherwise.
 */
interface LeaguePoolPages
{
    /**
     * @return array<string, mixed>
     */
    public function pokemonPageProps(int $leagueId, int $userId): array;

    public function importPoolCsv(int $leagueId, UploadedFile $csvFile): void;

    /**
     * @return array<string, mixed>
     */
    public function templateCatalogPageProps(bool $canManageTemplates): array;

    /**
     * @return array{template: array<string, mixed>, rows: list<array<string, mixed>>}|null
     */
    public function templateCatalogPreview(string $slug): ?array;

    /**
     * @return array<string, mixed>
     */
    public function poolBuilderPageProps(int $leagueId, int $userId, string $regulationSlug): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function poolBuilderTemplateRows(int $leagueId, int $templateId, int $userId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function poolBuilderLeagueRows(int $leagueId, int $sourceLeagueId, int $userId): array;

    /**
     * Parse a pasted "Name, cost" list. Throws a validation error on bad input.
     *
     * @return array<string, mixed>
     */
    public function poolBuilderParsePaste(string $text): array;

    /**
     * Replace the league's pool with the given rows and return a summary message.
     * Aborts with 403 when the pool is locked; throws a validation error on bad rows.
     *
     * @param  list<array{pokedex_id: int, cost: int}>  $rows
     */
    public function poolBuilderSave(int $leagueId, array $rows): string;
}
