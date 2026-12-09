<?php

namespace App\Kernel\Contracts;

interface DraftPlannerOperations
{
    /**
     * Page props for a coach's draft planner in a league; null when the user has no team there.
     *
     * @return array<string, mixed>|null
     */
    public function pageProps(int $userId, int $leagueId): ?array;

    /**
     * Create (planId null) or update one of the user's plans in the league and return its id.
     *
     * @param  array{name: string, league_pokemon_ids: list<int>, notes: string|null}  $data
     */
    public function savePlan(int $userId, int $leagueId, ?int $planId, array $data): int;

    public function deletePlan(int $userId, int $leagueId, int $planId): void;

    /**
     * Append the plan's still-available Pokémon to the end of the team's draft wishlist and return how many were added.
     */
    public function copyPlanToWishlist(int $userId, int $leagueId, int $planId): int;
}
