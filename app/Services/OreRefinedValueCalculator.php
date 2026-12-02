<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class OreRefinedValueCalculator
{
    private const SOURCE = 'worker-ore-refined-value';
    private const MAX_REPROCESSING_YIELD = 0.90628;

    /**
     * Calculate a per-unit mineral-output value for each enabled ore/ice type.
     * Market inputs are the Jita buy prices already collected by worker_ore.
     *
     * @param array<int, int> $oreTypeIds
     * @return array{calculated:int,missing:int}
     */
    public function calculateAndStore(array $oreTypeIds): array
    {
        $oreTypeIds = array_values(array_unique(array_filter(array_map('intval', $oreTypeIds), fn (int $id) => $id > 0)));
        if (!$oreTypeIds) {
            return ['calculated' => 0, 'missing' => 0];
        }

        $types = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->whereIn('t.type_id', $oreTypeIds)
            ->where('t.published', true)
            ->get([
                't.type_id', 't.type_name', 't.portion_size',
                'g.category_id',
            ]);

        $baseNames = $types->filter(fn ($type) => str_starts_with(mb_strtolower($type->type_name), 'compressed '))
            ->map(fn ($type) => trim(mb_substr($type->type_name, mb_strlen('Compressed '))))
            ->unique()->values();

        $baseTypes = $baseNames->isEmpty() ? collect() : DB::table('eve_item_types')
            ->whereIn('type_name', $baseNames)
            ->where('published', true)
            ->get(['type_id', 'type_name'])
            ->keyBy(fn ($type) => mb_strtolower($type->type_name));

        $recipeTypeIds = $types->mapWithKeys(function ($type) use ($baseTypes) {
            $isCompressed = str_starts_with(mb_strtolower($type->type_name), 'compressed ');
            $baseName = $isCompressed ? trim(mb_substr($type->type_name, mb_strlen('Compressed '))) : null;
            $base = $baseName !== null ? $baseTypes->get(mb_strtolower($baseName)) : null;
            return [(int) $type->type_id => (int) ($base?->type_id ?? ($isCompressed ? 0 : $type->type_id))];
        });

        $validRecipeIds = $recipeTypeIds->values()->filter(fn ($id) => (int) $id > 0)->unique()->values();
        $recipes = $validRecipeIds->isEmpty() ? collect() : DB::table('eve_type_materials')
            ->whereIn('type_id', $validRecipeIds)
            ->get(['type_id', 'material_type_id', 'quantity'])
            ->groupBy('type_id');

        $outputIds = $recipes->flatten(1)->pluck('material_type_id')->unique()->map(fn ($id) => (int) $id)->values();
        $outputTypes = $outputIds->isEmpty() ? collect() : DB::table('eve_item_types')
            ->whereIn('type_id', $outputIds)
            ->where('published', true)
            ->get(['type_id', 'type_name'])
            ->keyBy('type_id');

        $regionId = (string) config('buyback.region_id', '10000002');
        $marketRows = $outputIds->isEmpty() ? collect() : DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->whereIn('type_id', $outputIds)
            ->where('source', 'like', 'esi-jita-4-4-depth-%')
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->where(function ($query) {
                $query->whereNull('buy_depth_null_count')
                    ->orWhere('buy_depth_null_count', 0);
            })
            ->orderByDesc('buy_observed_at')
            ->get(['type_id', 'buy_price', 'buy_observed_at'])
            ->groupBy('type_id');

        $calculated = 0;
        $missing = 0;
        $now = now();

        foreach ($types as $type) {
            $typeId = (int) $type->type_id;
            $recipeId = (int) $recipeTypeIds->get($typeId, 0);
            $recipe = $recipeId > 0 ? $recipes->get($recipeId, collect()) : collect();
            $portionSize = max(1, (int) $type->portion_size);

            if ((int) $type->category_id !== 25) {
                continue;
            }

            if ($recipe->isEmpty()) {
                DB::table('market_price_current')->where('region_id', $regionId)
                    ->where('type_id', $typeId)->where('source', self::SOURCE)->delete();
                $missing++;
                continue;
            }

            $valuePerPortion = 0.0;
            $oldestObservedAt = null;
            $complete = true;

            foreach ($recipe as $material) {
                $outputId = (int) $material->material_type_id;
                $output = $outputTypes->get($outputId);
                $priceRows = $marketRows->get($outputId, collect());
                $price = $priceRows->first();

                if (!$output || !$price) {
                    $complete = false;
                    break;
                }

                $yieldedQuantity = (int) floor((int) $material->quantity * self::MAX_REPROCESSING_YIELD);
                $valuePerPortion += $yieldedQuantity * (float) $price->buy_price;

                $observedAt = $price->buy_observed_at;
                if ($observedAt && (!$oldestObservedAt || $observedAt < $oldestObservedAt)) {
                    $oldestObservedAt = $observedAt;
                }
            }

            if (!$complete || !$oldestObservedAt) {
                DB::table('market_price_current')->where('region_id', $regionId)
                    ->where('type_id', $typeId)->where('source', self::SOURCE)->delete();
                $missing++;
                continue;
            }

            $unitValue = round($valuePerPortion / $portionSize, 4);
            DB::table('market_price_current')->updateOrInsert(
                ['region_id' => $regionId, 'type_id' => $typeId, 'source' => self::SOURCE],
                [
                    'buy_price' => $unitValue,
                    'sell_price' => null,
                    'buy_observed_at' => $oldestObservedAt,
                    'sell_observed_at' => null,
                    'buy_snapshot_id' => null,
                    'sell_snapshot_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $calculated++;
        }

        return ['calculated' => $calculated, 'missing' => $missing];
    }
}
