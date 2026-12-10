<?php

namespace App\Services\Appraisal;

use App\Jobs\SendDiscordDefaultPayoutRuleNotification;
use App\Services\Eve\ExcludedMissionOre;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AppraisalCalculator
{
    public function calculate(array $parsedItems, ?string $requiredCategoryName = null, bool $ignoreNonMatching = false): array
    {
        // Mission-only ores and special variants are never accepted for buyback.
        $parsedItems = array_values(array_filter(
            $parsedItems,
            fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));
        if (!$parsedItems) {
            throw ValidationException::withMessages([
                'inventory' => 'Mission-only ores and excluded special ore variants are not accepted for buyback.',
            ]);
        }

        $names = array_column($parsedItems, 'name');
        $types = DB::table('eve_item_types as t')
            ->leftJoin('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)->whereIn('t.type_name', $names)
            ->get(['t.type_id','t.type_name','t.group_id','t.portion_size','t.volume','g.category_id','g.category_name','g.group_name'])
            ->keyBy(fn ($type) => mb_strtolower($type->type_name));

        $appraisalPayoutRules = DB::table('appraisal_payout_rules')->get()->keyBy('type_id');
        $marketOrderDepths = DB::table('market_order_depth')->pluck('buy_depth', 'type_id');
        // All enabled NPC worker items are priced only from the configured NPC station.
        $npcPriceRows = DB::table('worker_npc_price')
            ->where('enabled', true)
            ->get(['type_id', 'item_name'])
            ->keyBy('type_id');
        $npcPriceTypeIds = $npcPriceRows->keys()->map(fn ($id) => (int) $id)->flip()->all();
        $npcDepth100Names = [
            'neural network analyzer',
            'sleeper data library',
            'ancient coordinates database',
            'sleeper drone ai nexus',
        ];
        $compressedGasTypes = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where('g.group_name', 'Compressed Gas')
            ->get(['t.type_id', 't.type_name'])
            ->keyBy(fn ($gas) => mb_strtolower($gas->type_name));
        $unresolvedTypes = [];
        $unpricedTypes = [];
        $unpricedItemReasons = [];
        $lines = [];
        // All percentage-based buyback offers are calculated from Jita Buy prices.
        // Do not allow BUYBACK_PRICE_SIDE or a sell-side setting to inflate appraisal bases.
        $side = 'buy';
        $regionId = (string) config('buyback.region_id', '10000002');

        // Current-price lookup depth identifies the matching row already stored in market_price_current.
        // Appraisals never trigger a market refresh; the scheduled price refresher owns that job.
        foreach ($parsedItems as $item) {
            $type = $types->get(mb_strtolower($item['name']));
            if (!$type) {
                if (!$ignoreNonMatching) $unresolvedTypes[] = $item['name'];
                continue;
            }

            if ($requiredCategoryName !== null && mb_strtolower((string) $type->category_name) !== mb_strtolower($requiredCategoryName)) {
                if (!$ignoreNonMatching) $unresolved[] = $item['name'] . ' (not in the ' . $requiredCategoryName . ' category)';
                continue;
            }

            $appraisalPayoutRule = $appraisalPayoutRules->get((int) $type->type_id);
            if (!$appraisalPayoutRule) {
                $appraisalPayoutRule = $this->createDefaultPayoutRule((int) $type->type_id, $type->type_name);
                if (!$appraisalPayoutRule) {
                    throw ValidationException::withMessages([
                        'inventory' => $type->type_name . ' (type ID ' . $type->type_id . ') has no payout percentage in appraisal_payout_rules.',
                    ]);
                }
                $appraisalPayoutRules->put((int) $type->type_id, $appraisalPayoutRule);
            }

            $pricingType = $type;
            $pricingQuantity = (int) $item['quantity'];
            $valuationMode = 'market';
            $outputQuantity = null;
            $conversionRatio = null;
            $outputName = null;
            $refinedMineralDetails = [];
            $oreJitaBuyPrice = null;
            $effectiveRatePercent = null;

            $compressedGasName = str_starts_with(mb_strtolower($type->type_name), 'compressed ')
                ? $type->type_name
                : 'Compressed ' . $type->type_name;
            $compressedGasType = $compressedGasTypes->get(mb_strtolower($compressedGasName));
            $isGas = $compressedGasType !== null;

            // Overseer's Personal Effects are priced only from the dedicated
            // NPC Price Worker snapshot at Vellaine V - Moon 2 - CONCORD Bureau.
            // They never fall back to Jita, even if a Jita price exists.
            if (isset($npcPriceTypeIds[(int) $type->type_id])) {
                $npcItemName = mb_strtolower((string) ($npcPriceRows->get((int) $type->type_id)->item_name ?? $type->type_name));
                $directDepth = in_array($npcItemName, $npcDepth100Names, true) ? 100 : 1;
                $marketPrice = $this->currentNpcPrice((int) $type->type_id, $directDepth);
                if ($marketPrice === null) {
                    $unpricedTypes[] = $item['name'] . ' (NPC Price Worker has no current Vellaine buy price)';
                    $unpricedItemReasons[$item['name']] = 'No current buy price is available from Vellaine V - Moon 2 - CONCORD Bureau. The NPC Price Worker updates once per day.';
                    continue;
                }

                $unitPrice = $marketPrice['price'];
                $price = (object) [
                    'source' => 'market-price-current-npc-price-worker-buy',
                    'observed_at' => $marketPrice['observed_at'],
                ];
                $lineValue = round($unitPrice * $pricingQuantity, 2);
                $valuationMode = 'npc_price_worker_market';
            // Ore and ice refining valuation belongs exclusively to worker_ore.
            // The appraisal engine reads its published per-unit result and never
            // loads SDE recipes, calculates yields, or prices refined outputs.
            } elseif ((int) $type->category_id === 25) {
                $marketPrice = $this->currentWorkerOrePrice((int) $type->type_id, $regionId);
                if ($marketPrice === null) {
                    $unpricedTypes[] = $item['name'] . ' (worker_ore has not published a complete refined value yet)';
                    $unpricedItemReasons[$item['name']] = 'The worker_ore refined value is not available yet. Wait for worker_ore to refresh ore and mineral prices.';
                    continue;
                }

                $unitPrice = $marketPrice['price'];
                $price = (object) [
                    'source' => 'worker-ore-refined-value',
                    'observed_at' => $marketPrice['observed_at'],
                ];
                $lineValue = round($unitPrice * $pricingQuantity, 2);
                $valuationMode = 'worker_ore_refined';
            } elseif ($isGas) {
                $depth = max(1, (int) $marketOrderDepths->get((int) $compressedGasType->type_id, 2000));
                $marketPrice = $this->currentJitaPrice((int) $compressedGasType->type_id, $regionId, $depth);
                if ($marketPrice === null) {
                    $unpricedTypes[] = $item['name'] . ' (no current Jita buy price for its compressed gas reference)';
                    $unpricedItemReasons[$item['name']] = 'No current compressed-gas Jita buy price is available yet.';
                    continue;
                }

                $unitPrice = $marketPrice['price'];
                $price = (object) [
                    'source' => 'market-price-current-jita-buy-' . $depth . '-unit-depth',
                    'observed_at' => $marketPrice['observed_at'],
                ];
                $lineValue = round($unitPrice * $pricingQuantity, 2);
                $valuationMode = 'gas_market';
            } else {
                $directDepth = max(1, (int) $marketOrderDepths->get((int) $type->type_id, 2000));
                $marketPrice = $this->currentJitaPrice((int) $type->type_id, $regionId, $directDepth);
                $unitPrice = $marketPrice['price'] ?? null;
                $price = $marketPrice
                    ? (object) ['source' => 'market-price-current-jita-buy', 'observed_at' => $marketPrice['observed_at']]
                    : null;

                if ($unitPrice === null || $unitPrice <= 0 || !$price) {
                    $unpricedTypes[] = $item['name'] . ' (type ID ' . $type->type_id . ': no valid Jita price)';
                    $unpricedItemReasons[$item['name']] = 'No current Jita market price is available yet.';
                    continue;
                }

                $lineValue = round($unitPrice * $pricingQuantity, 2);
            }

            // Every item type, including PI, gas, ice, minerals, ore and ships,
            // gets its payout percentage exclusively from appraisal_payout_rules.
            $rate = (float) $appraisalPayoutRule->payout_percent;
            $effectiveCategoryId = $pricingType->category_id;
            $effectiveCategoryName = $pricingType->category_name;

            $grossPayout = $lineValue * $rate / 100;
            $shippingCost = round(max(0, (float) ($type->volume ?? 0)) * $pricingQuantity * 350, 2);
            $payoutValue = round(max(0, $grossPayout - $shippingCost), 2);

            $lines[] = [
                'type_id' => (int) $type->type_id,
                'type_name' => $type->type_name,
                'quantity' => (int) $item['quantity'],
                // Unit market value published by the relevant worker.
                'unit_price' => round($lineValue / (int) $item['quantity'], 4),
                'line_value' => $lineValue,
                'payout_percent' => $rate,
                'payout_value' => $payoutValue,
                'payout_shipping_cost' => $shippingCost,
                'ore_jita_buy_price' => $oreJitaBuyPrice,
                'effective_rate_percent' => $effectiveRatePercent,
                'category_id' => $effectiveCategoryId,
                'category_name' => $effectiveCategoryName,
                'rate_source' => 'appraisal_payout_rules',
                'source' => $price->source,
                'observed_at' => $price->observed_at,
                'valuation_mode' => $valuationMode,
                'output_type_id' => null,
                'output_name' => null,
                'output_quantity' => $outputQuantity,
                'conversion_ratio' => $conversionRatio,
                'output_unit_price' => $unitPrice,
                'refined_materials' => $refinedMineralDetails,
            ];
        }

        // Keep every recognized item visible in the submitted appraisal. If its
        // current market price is unavailable, save a zero-value line with an
        // explicit marker so the member can exclude it and submit a fresh quote.
        foreach ($unpricedItemReasons as $itemName => $reason) {
            $type = $types->get(mb_strtolower($itemName));
            if (!$type) continue;
            $missingPriceRule = $appraisalPayoutRules->get((int) $type->type_id);
            if (!$missingPriceRule) {
                throw ValidationException::withMessages([
                    'inventory' => $type->type_name . ' (type ID ' . $type->type_id . ') has no payout percentage in appraisal_payout_rules.',
                ]);
            }
            $rate = (float) $missingPriceRule->payout_percent;
            $lines[] = [
                'type_id' => (int) $type->type_id,
                'type_name' => $type->type_name,
                'quantity' => (int) (collect($parsedItems)->firstWhere('name', $itemName)['quantity'] ?? 0),
                'unit_price' => 0,
                'line_value' => 0,
                'payout_percent' => $rate,
                'payout_value' => 0,
                'ore_jita_buy_price' => null,
                'effective_rate_percent' => null,
                'category_id' => $type->category_id,
                'category_name' => $type->category_name,
                'rate_source' => 'appraisal_payout_rules',
                'source' => 'missing-market-price',
                'observed_at' => null,
                'valuation_mode' => 'missing_price',
                'output_type_id' => null,
                'output_name' => null,
                'output_quantity' => null,
                'conversion_ratio' => null,
                'output_unit_price' => 0,
                'refined_materials' => [],
                'missing_price' => true,
                'missing_price_reason' => $reason,
            ];
        }

        $priceErrors = [];
        if ($unresolvedTypes) {
            $priceErrors[] = 'These item types are missing from the imported published EVE SDE: ' . implode(', ', array_unique($unresolvedTypes)) . '. Re-import CCP types.jsonl and taxonomy.';
        }
        if ($priceErrors) {
            throw ValidationException::withMessages(['inventory' => $priceErrors]);
        }

        if (!$lines) {
            $message = $ignoreNonMatching
                ? 'No priced ship hulls were found in that paste. Non-ship entries are ignored; paste one or more published ship hull names and quantities.'
                : 'No recognized items were found to appraise.';
            throw ValidationException::withMessages(['inventory' => [$message]]);
        }

        $gross = round(array_sum(array_column($lines, 'line_value')), 2);
        $payout = round(array_sum(array_column($lines, 'payout_value')), 2);

        return [
            'lines' => $lines,
            'gross_value' => $gross,
            'fees' => max(0, round($gross - $payout, 2)),
            'payout_value' => $payout,
            'price_side' => $side,
            'payout_percent' => $gross > 0 ? round(($payout / $gross) * 100, 2) : 0,
            'region_id' => $regionId,
        ];
    }

    /** Read the latest per-unit ore/ice value calculated and published by worker_ore. */
    private function currentWorkerOrePrice(int $typeId, string $regionId): ?array
    {
        $row = DB::table('market_price_current')
            ->where('type_id', $typeId)
            ->where('region_id', $regionId)
            ->where('source', 'worker-ore-refined-value')
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->orderByDesc('buy_observed_at')
            ->first(['buy_price', 'buy_observed_at']);

        if (!$row) {
            return null;
        }

        return [
            'price' => (float) $row->buy_price,
            'observed_at' => $row->buy_observed_at,
        ];
    }

    private function createDefaultPayoutRule(int $typeId, string $typeName): ?object
    {
        $now = now();

        $defaultPayoutPercent = preg_match('/overseer.*personal effects/i', $typeName) ? 93.00 : (stripos($typeName, 'filament') !== false ? 92.00 : 80.00);

        $inserted = DB::table('appraisal_payout_rules')->insertOrIgnore([
            'type_id' => $typeId,
            'type_name' => $typeName,
            'updated_by' => null,
            'payout_percent' => $defaultPayoutPercent,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted > 0) {
            SendDiscordDefaultPayoutRuleNotification::dispatch($typeId, $typeName)->afterCommit();
        }

        return DB::table('appraisal_payout_rules')
            ->where('type_id', $typeId)
            ->first();
    }

    /** Read the current usable buy price published by the daily NPC Price Worker. */
    private function currentNpcPrice(int $typeId, int $depth = 1): ?array
    {
        $regionId = (string) config('buyback.npc_price_region_id', '10000016');
        $source = (string) config('buyback.npc_price_source', 'esi-vellaine-5-2-concord-bureau')
            . '-depth-' . max(1, $depth);

        $snapshot = DB::table('market_price_current')
            ->where('type_id', $typeId)
            ->where('region_id', $regionId)
            ->where('source', $source)
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->where(function ($query) {
                $query->whereNull('buy_depth_null_count')
                    ->orWhere('buy_depth_null_count', 0);
            })
            ->orderByDesc('buy_observed_at')
            ->first(['buy_price', 'buy_observed_at']);

        if (!$snapshot) {
            return null;
        }

        return [
            'price' => (float) $snapshot->buy_price,
            'observed_at' => $snapshot->buy_observed_at,
        ];
    }

    /** Read the current usable Jita buy price for this configured depth from market_price_current. */
    private function currentJitaPrice(int $typeId, string $regionId, int $depth = 1): ?array
    {
        // Buyback valuation must never read Jita Sell columns.
        $column = 'buy_price';
        $observedAtColumn = 'buy_observed_at';
        $snapshot = DB::table('market_price_current')
            ->where('type_id', $typeId)
            ->where('region_id', $regionId)
            ->where('source', 'esi-jita-4-4-depth-' . max(1, $depth))
            ->whereNotNull($column)
            ->where($column, '>', 0)
            ->where(function ($query) {
                $query->whereNull('buy_depth_null_count')
                    ->orWhere('buy_depth_null_count', 0);
            })
            ->orderByDesc($observedAtColumn)
            ->first([$column, $observedAtColumn]);

        if (!$snapshot) {
            return null;
        }

        return [
            'price' => (float) $snapshot->{$column},
            'observed_at' => $snapshot->{$observedAtColumn},
        ];
    }
}
