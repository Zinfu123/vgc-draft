<?php

namespace App\Kernel\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * Commissioner Pokémon pool page: templates, per-Pokémon edits, CSV import and pokédex search.
 *
 * Methods taking a user id authorize that user as a league admin (403 otherwise). Write methods abort
 * with 403 when the league phase locks the pool and throw validation errors for rejected changes.
 */
interface LeaguePoolAdminOperations
{
    /**
     * @return array<string, mixed>
     */
    public function poolPageProps(int $leagueId, int $userId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function publishedTemplates(int $leagueId, int $userId): array;

    /**
     * Paginated template rows, serialized.
     *
     * @return array<string, mixed>
     */
    public function templatePreview(int $leagueId, int $templateId, int $userId, int $perPage): array;

    public function applyTemplate(int $leagueId, int $templateId, bool $confirmReplace): void;

    public function updateCost(int $leagueId, int $leaguePokemonId, int $cost): void;

    public function removePokemon(int $leagueId, int $leaguePokemonId, int $userId): void;

    public function addPokemon(int $leagueId, int $pokedexId, int $cost): void;

    /**
     * Import a CSV pool and return a summary message.
     */
    public function importCsv(int $leagueId, UploadedFile $csvFile): string;

    /**
     * Paginated pokédex search results, serialized.
     *
     * @param  array{search: string, type1: string, type2: string, generation: int|null}  $filters
     * @return array<string, mixed>
     */
    public function pokedexSearch(int $leagueId, int $userId, array $filters, int $perPage, bool $excludeInPool): array;
}
