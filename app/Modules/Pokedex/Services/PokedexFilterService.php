<?php

namespace App\Modules\Pokedex\Services;

use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class PokedexFilterService
{
    /**
     * Distinct generations from {@see VersionGroup} (used for Pokédex / admin filters).
     *
     * @return list<int>
     */
    public static function generationFilterOptionInts(): array
    {
        return VersionGroup::query()
            ->distinct()
            ->orderBy('generation')
            ->pluck('generation')
            ->map(fn ($g): int => (int) $g)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function abilityFilterOptionsForVersionGroup(int $versionGroupId): array
    {
        return DB::table('pokemon_version_abilities')
            ->where('version_group_id', $versionGroupId)
            ->distinct()
            ->orderBy('ability_name')
            ->pluck('ability_name')
            ->map(fn ($name): string => (string) $name)
            ->values()
            ->all();
    }

    /**
     * @param  array{search?: string, type1?: string, type2?: string, generation?: int|null, game?: string, ability?: string, move?: string}  $filters
     * @param  list<int>|null  $excludePokedexIds
     */
    public function paginate(int $perPage, array $filters, ?array $excludePokedexIds = null): LengthAwarePaginator
    {
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        if ($search !== '') {
            return Pokedex::search($search)
                ->query(function (Builder $query) use ($filters, $excludePokedexIds): void {
                    $query->select('pokedex.id', 'pokedex.name', 'pokedex.sprite_url', 'pokedex.type1', 'pokedex.type2', 'pokedex.nationaldex_id');
                    $this->applyFilterConstraints($query, $filters, $excludePokedexIds);
                    $query->orderBy('pokedex.name');
                })
                ->paginate($perPage)
                ->withQueryString();
        }

        $query = Pokedex::query()
            ->select('pokedex.id', 'pokedex.name', 'pokedex.sprite_url', 'pokedex.type1', 'pokedex.type2', 'pokedex.nationaldex_id');

        $this->applyFilterConstraints($query, $filters, $excludePokedexIds);
        $query->orderBy('pokedex.name');

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array{search?: string, type1?: string, type2?: string, generation?: int|null, game?: string, ability?: string, move?: string}  $filters
     * @param  list<int>|null  $excludePokedexIds
     */
    private function applyFilterConstraints(Builder $query, array $filters, ?array $excludePokedexIds): void
    {
        $type1 = isset($filters['type1']) ? trim((string) $filters['type1']) : '';
        $type2 = isset($filters['type2']) ? trim((string) $filters['type2']) : '';
        $generation = $filters['generation'] ?? null;
        $game = isset($filters['game']) ? trim((string) $filters['game']) : '';
        $ability = isset($filters['ability']) ? trim((string) $filters['ability']) : '';
        $move = isset($filters['move']) ? trim((string) $filters['move']) : '';

        $query
            ->when($type1 !== '', function (Builder $q) use ($type1): void {
                $q->where(function (Builder $inner) use ($type1): void {
                    $inner->where('pokedex.type1', $type1)->orWhere('pokedex.type2', $type1);
                });
            })
            ->when($type2 !== '', function (Builder $q) use ($type2): void {
                $q->where(function (Builder $inner) use ($type2): void {
                    $inner->where('pokedex.type1', $type2)->orWhere('pokedex.type2', $type2);
                });
            })
            ->when($generation !== null, function (Builder $q) use ($generation): void {
                $q->whereIn('pokedex.id', function (QueryBuilder $sub) use ($generation): void {
                    $sub->select('src.pokedex_id')
                        ->from('pokemon_version_data as src')
                        ->join('version_groups as vg', 'vg.id', '=', 'src.version_group_id')
                        ->where('vg.generation', (int) $generation);
                });
            })
            ->when($ability !== '', function (Builder $q) use ($game, $ability): void {
                $versionGroupId = $this->resolveVersionGroupId($game);
                $abilityId = $this->toShowdownId($ability);
                $q->whereIn('pokedex.id', function (QueryBuilder $sub) use ($versionGroupId, $abilityId): void {
                    $sub->select('pokedex_id')
                        ->from('pokemon_version_abilities')
                        ->where('version_group_id', $versionGroupId)
                        ->where('ability_slug', $abilityId);
                });
            })
            ->when($move !== '', function (Builder $q) use ($game, $move): void {
                $versionGroupId = $this->resolveVersionGroupId($game);
                $moveSlug = $this->toShowdownId($move);
                $q->whereIn('pokedex.id', function (QueryBuilder $sub) use ($versionGroupId, $moveSlug): void {
                    $sub->select('pokedex_id')
                        ->from('pokemon_version_moves')
                        ->where('version_group_id', $versionGroupId)
                        ->where('move_slug', $moveSlug);
                });
            })
            ->when($excludePokedexIds !== null && $excludePokedexIds !== [], function (Builder $q) use ($excludePokedexIds): void {
                $q->whereNotIn('pokedex.id', $excludePokedexIds);
            });
    }

    private function resolveVersionGroupId(string $gameSlug): int
    {
        if ($gameSlug !== '') {
            $id = VersionGroup::query()->where('slug', $gameSlug)->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        $defaultSlug = (string) config('pokemon.default_version_group_slug');
        $defaultId = VersionGroup::query()->where('slug', $defaultSlug)->value('id');
        if ($defaultId !== null) {
            return (int) $defaultId;
        }

        return (int) VersionGroup::query()->orderByDesc('sort_order')->value('id');
    }

    /**
     * Normalize a label to a Showdown id (lowercase alphanumerics only),
     * matching the slugs stored in the Showdown tables (e.g. "Sludge Bomb" -> "sludgebomb").
     */
    private function toShowdownId(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(trim($value))) ?? '';
    }
}
