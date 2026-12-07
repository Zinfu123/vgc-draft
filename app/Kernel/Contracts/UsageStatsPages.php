<?php

namespace App\Kernel\Contracts;

interface UsageStatsPages
{
    /**
     * Props for the league-wide usage stats page (top 500 by draft picks, plus chart series).
     *
     * @return array{meta: array<string, mixed>, rows: list<array<string, mixed>>, charts: array<string, list<mixed>>}
     */
    public function indexPageProps(): array;

    /**
     * Props for one Pokémon's usage page, or null when the Pokémon does not exist.
     *
     * @return array{pokemon: array<string, mixed>, stat: array<string, mixed>|null, games: list<array<string, mixed>>}|null
     */
    public function showPageProps(int $pokedexId): ?array;
}
