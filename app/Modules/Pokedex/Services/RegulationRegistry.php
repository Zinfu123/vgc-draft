<?php

namespace App\Modules\Pokedex\Services;

use App\Enums\PokemonGame;
use App\Modules\Pokedex\Enums\GenerationalMechanic;

/**
 * Reads the regulation registry (config/regulations.json via config('pokemon.regulations')):
 * every game version / regulation the app knows, keyed by version group slug.
 *
 * @phpstan-type Regulation array{slug: string, name: string, game: string, generation: int, mod: string|null, modVersion: string|null, frozen: bool, mechanics: list<string>, sortOrder: int, showdownFormatKey: string|null, selectable: bool}
 */
class RegulationRegistry
{
    /**
     * @return array<string, Regulation>
     */
    public function all(): array
    {
        /** @var array<string, Regulation> $regulations */
        $regulations = (array) config('pokemon.regulations', []);

        return $regulations;
    }

    /**
     * @return Regulation|null
     */
    public function find(?string $slug): ?array
    {
        return $slug === null ? null : ($this->all()[$slug] ?? null);
    }

    /**
     * Regulations offered when creating or editing a league, oldest first.
     *
     * @return list<Regulation>
     */
    public function selectable(): array
    {
        $selectable = array_values(array_filter($this->all(), fn (array $regulation): bool => (bool) $regulation['selectable']));
        usort($selectable, fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return $selectable;
    }

    public function isSelectable(string $slug, ?int $generation = null): bool
    {
        $regulation = $this->find($slug);

        return $regulation !== null
            && $regulation['selectable']
            && ($generation === null || (int) $regulation['generation'] === $generation);
    }

    public function label(string $slug): string
    {
        return $this->find($slug)['name'] ?? $slug;
    }

    /**
     * The game family a regulation belongs to (stored on leagues.pokemon_game).
     */
    public function gameFor(string $slug): PokemonGame
    {
        return PokemonGame::tryFrom((string) ($this->find($slug)['game'] ?? '')) ?? PokemonGame::ScarletViolet;
    }

    /**
     * @return list<int> GenerationalMechanic values for the regulation
     */
    public function mechanicsFor(string $slug): array
    {
        $values = [];
        foreach ($this->find($slug)['mechanics'] ?? [] as $name) {
            foreach (GenerationalMechanic::cases() as $mechanic) {
                if (strtolower($mechanic->name) === strtolower((string) $name)) {
                    $values[] = $mechanic->value;
                }
            }
        }

        return $values;
    }
}
