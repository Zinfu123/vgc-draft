<?php

namespace App\Kernel\Contracts;

interface UsageStatsPages
{
    /**
     * Props for the usage stats page (top 500 by draft picks, plus chart series), across all
     * leagues or, when $regulation is a regulation slug with stats, only leagues on that regulation.
     *
     * @return array{filters: array{regulation: string}, regulations: list<array{slug: string, name: string}>, meta: array<string, mixed>, rows: list<array<string, mixed>>, charts: array<string, list<mixed>>}
     */
    public function indexPageProps(string $regulation = ''): array;

    /**
     * Props for one Pokémon's usage page, or null when the Pokémon does not exist.
     *
     * @return array{filters: array{regulation: string}, regulations: list<array{slug: string, name: string}>, pokemon: array<string, mixed>, stat: array<string, mixed>|null, games: list<array<string, mixed>>}|null
     */
    public function showPageProps(int $pokedexId, string $regulation = ''): ?array;
}
