<?php

namespace App\Modules\League\Services;

use App\Kernel\Support\ShowdownFormatHelper;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Models\LeaguePokemonTemplateRow;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\DraftPoolPokedexResolver;
use App\Modules\Stats\Models\VgcLadderSpeciesUsage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Builds a pool template holding every Pokémon legal in a regulation (version group),
 * one row per draftable species, with starting costs tiered from ladder usage and
 * base stat totals. League creators adjust the costs after applying it.
 */
class BuildRegulationPoolTemplateService
{
    /**
     * Forms that only exist in battle (or are cosmetic) and draft as their base species.
     * Forms already aliased in ShowdownFormatHelper (Rotom, Aegislash, Tatsugiri…) are not repeated.
     *
     * @var array<string, string>
     */
    private const BATTLE_ONLY_FORMS = [
        'castform-sunny' => 'castform',
        'castform-rainy' => 'castform',
        'castform-snowy' => 'castform',
        'meloetta-pirouette' => 'meloetta',
        'eiscue-noice' => 'eiscue',
        'morpeko-hangry' => 'morpeko',
        'palafin-hero' => 'palafin',
        'terapagos-terastal' => 'terapagos',
        'terapagos-stellar' => 'terapagos',
        'darmanitan-zen' => 'darmanitan',
        'darmanitan-galar-zen' => 'darmanitan-galar',
        'mimikyu-busted' => 'mimikyu',
        'minior-meteor' => 'minior',
        'wishiwashi-school' => 'wishiwashi',
        'cramorant-gulping' => 'cramorant',
        'cramorant-gorging' => 'cramorant',
        'zygarde-complete' => 'zygarde',
    ];

    public function __construct(private DraftPoolPokedexResolver $pokedexResolver) {}

    public static function templateSlugFor(VersionGroup $versionGroup): string
    {
        return "{$versionGroup->slug}-legal-pool";
    }

    /**
     * @return array{template: LeaguePokemonTemplate|null, created: bool, rows: list<array{pokedex_id: int, name: string, cost: int, usage_percent: float|null, base_stat_total: int}>, priced_from_usage: int, usage_period: string|null}
     */
    public function build(VersionGroup $versionGroup, bool $refresh = false, bool $isPublished = true, bool $dryRun = false): array
    {
        $slug = self::templateSlugFor($versionGroup);
        $existing = LeaguePokemonTemplate::query()->where('slug', $slug)->first();

        if ($existing !== null && ! $refresh && ! $dryRun) {
            throw new InvalidArgumentException("Template [{$slug}] already exists. Pass --refresh to rebuild its rows (this overwrites cost edits).");
        }

        $species = $this->draftableSpecies($versionGroup);
        if ($species === []) {
            throw new InvalidArgumentException("No Pokémon data is ingested for version group [{$versionGroup->slug}]. Run pokemon:setup-regulation {$versionGroup->slug} first.");
        }

        [$usageBySpeciesKey, $usagePeriod] = $this->latestUsage($versionGroup);

        $rows = [];
        $pricedFromUsage = 0;
        foreach ($species as $pokedexId => $entry) {
            $usagePercent = $usageBySpeciesKey[$entry['species_key']] ?? null;
            if ($usagePercent !== null) {
                $pricedFromUsage++;
            }

            $rows[] = [
                'pokedex_id' => $pokedexId,
                'name' => $entry['name'],
                'cost' => $this->costFor($usagePercent, $entry['base_stat_total']),
                'usage_percent' => $usagePercent,
                'base_stat_total' => $entry['base_stat_total'],
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['cost'], $a['name']] <=> [$a['cost'], $b['name']]);

        $result = [
            'template' => $existing,
            'created' => false,
            'rows' => $rows,
            'priced_from_usage' => $pricedFromUsage,
            'usage_period' => $usagePeriod,
        ];

        if ($dryRun) {
            return $result;
        }

        return DB::transaction(function () use ($versionGroup, $slug, $existing, $rows, $isPublished, $usagePeriod, $result): array {
            $attributes = [
                'name' => "{$versionGroup->name} — full legal pool",
                'description' => 'Every Pokémon legal in this regulation. Starting costs are tiered from '
                    .($usagePeriod !== null ? "Showdown ladder usage ({$usagePeriod}) and " : '')
                    .'base stat totals; adjust them for your league.',
                'version_group_id' => $versionGroup->id,
                'is_published' => $isPublished,
            ];

            if ($existing === null) {
                $template = LeaguePokemonTemplate::query()->create(['slug' => $slug, ...$attributes]);
            } else {
                $template = $existing;
                $template->update($attributes);
                LeaguePokemonTemplateRow::query()->where('league_pokemon_template_id', $template->id)->delete();
            }

            $now = now();
            LeaguePokemonTemplateRow::query()->insert(array_map(fn (array $row): array => [
                'league_pokemon_template_id' => $template->id,
                'pokedex_id' => $row['pokedex_id'],
                'cost' => $row['cost'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $rows));

            return [...$result, 'template' => $template->fresh(), 'created' => $existing === null];
        });
    }

    /**
     * One entry per draftable species, keyed by its canonical pokedex id. Megas and
     * battle-only forms fold into their base species and lift its base stat total.
     *
     * @return array<int, array{name: string, species_key: string, base_stat_total: int}>
     */
    private function draftableSpecies(VersionGroup $versionGroup): array
    {
        $entries = PokemonVersionData::query()
            ->where('version_group_id', $versionGroup->id)
            ->with('pokedex')
            ->get();

        $species = [];
        foreach ($entries as $entry) {
            if (! $entry->pokedex instanceof Pokedex) {
                continue;
            }

            $name = strtolower((string) $entry->pokedex->name);
            $baseName = $this->draftBaseName($name);
            $pokemon = $baseName === $name
                ? $this->pokedexResolver->resolvePokedex($entry->pokedex)
                : $this->pokedexResolver->resolveByName($baseName);

            if ($pokemon === null) {
                continue;
            }

            $baseStatTotal = (int) $entry->hp + (int) $entry->atk + (int) $entry->def
                + (int) $entry->spa + (int) $entry->spd + (int) $entry->spe;

            $pokedexId = (int) $pokemon->id;
            $species[$pokedexId] = [
                'name' => (string) $pokemon->name,
                'species_key' => ShowdownFormatHelper::speciesToMatchKey((string) $pokemon->name),
                'base_stat_total' => max($baseStatTotal, $species[$pokedexId]['base_stat_total'] ?? 0),
            ];
        }

        return $species;
    }

    private function draftBaseName(string $name): string
    {
        if (isset(self::BATTLE_ONLY_FORMS[$name])) {
            return self::BATTLE_ONLY_FORMS[$name];
        }

        if (str_starts_with($name, 'vivillon-')) {
            return 'vivillon';
        }

        return (string) preg_replace('/-(mega|primal)(-[a-z]+)?$/', '', $name);
    }

    /**
     * Usage % per species key from the newest imported period of the regulation's ladder format.
     *
     * @return array{0: array<string, float>, 1: string|null}
     */
    private function latestUsage(VersionGroup $versionGroup): array
    {
        $formatKey = (string) $versionGroup->showdown_format_key;
        if ($formatKey === '') {
            return [[], null];
        }

        $period = VgcLadderSpeciesUsage::query()->where('format_key', $formatKey)->max('period');
        if ($period === null) {
            return [[], null];
        }

        $usage = [];
        VgcLadderSpeciesUsage::query()
            ->where('format_key', $formatKey)
            ->where('period', $period)
            ->whereNotNull('usage_percent')
            ->get(['species_key', 'usage_percent'])
            ->each(function (VgcLadderSpeciesUsage $row) use (&$usage): void {
                $key = $this->draftBaseName((string) $row->species_key);
                $usage[$key] = max((float) $row->usage_percent, $usage[$key] ?? 0.0);
            });

        return [$usage, (string) $period];
    }

    private function costFor(?float $usagePercent, int $baseStatTotal): int
    {
        /** @var array{usage_percent_tiers: list<array{0: float, 1: int}>, base_stat_total_tiers: list<array{0: int, 1: int}>, minimum_cost: int} $tiers */
        $tiers = config('pokemon.regulation_template_costs');

        $cost = (int) $tiers['minimum_cost'];
        foreach ($tiers['usage_percent_tiers'] as [$threshold, $tierCost]) {
            if ($usagePercent !== null && $usagePercent >= $threshold) {
                $cost = max($cost, (int) $tierCost);

                break;
            }
        }

        foreach ($tiers['base_stat_total_tiers'] as [$threshold, $tierCost]) {
            if ($baseStatTotal >= $threshold) {
                $cost = max($cost, (int) $tierCost);

                break;
            }
        }

        return $cost;
    }
}
