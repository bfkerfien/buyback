<?php

namespace App\Services\Appraisal;

use App\Services\Eve\ExcludedMissionOre;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AppraisalCalculator
{
    /**
     * Appraisals read the worker-maintained current-price table only. Ore and ice
     * values already include their full refining calculation from Worker 3.
     */
    public function calculate(array $parsedItems, ?string $requiredCategoryName = null, ?float $fixedPayoutPercent = null, bool $ignoreNonMatching = false): array
    {
        $parsedItems = array_values(array_filter(
            $parsedItems,
            fn (array $item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));
        if (!$parsedItems) {
            throw ValidationException::withMessages([
                'inventory' => 'Mission-only ores and excluded special ore variants are not accepted for buyback.',
            ]);
        }

        $names = array_values(array_unique(array_column($parsedItems, 'name')));
        $types = DB::table('eve_item_types as t')
            ->leftJoin('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->whereIn('t.type_name', $names)
            ->get([
                't.type_id', 't.type_name', 't.group_id', 't.meta_group_id', 't.volume',
                'g.category_id', 'g.category_name', 'g.group_name',
            ])
            ->keyBy(fn ($type) => mb_strtolower($type->type_name));

        if ($requiredCategoryName !== null) {
            $types = $types->filter(fn ($type) =>
                mb_strtolower((string) $type->category_name) === mb_strtolower($requiredCategoryName)
            );
        }

        $typeIds = $types->pluck('type_id')->map(fn ($id) => (int) $id)->unique()->values();
        $regionId = (string) config('buyback.region_id', '10000002');

        // For transparent ore/ice payout percentages, compare the offer with
        // the Jita buy price of the matching compressed item. This reference
        // is separate from the refined-material price used to calculate payout.
        $compressedNames = $types->map(fn ($type) => str_starts_with(mb_strtolower($type->type_name), 'compressed ')
            ? $type->type_name : 'Compressed ' . $type->type_name)
            ->unique()->values();
        $compressedTypeIds = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->whereIn('t.type_name', $compressedNames)
            ->where(function ($query): void {
                $query->where('g.category_name', 'Asteroid')
                    ->orWhere('g.group_name', 'like', '%ice%')
                    ->orWhere('g.category_name', 'like', '%ice%');
            })
            ->get(['t.type_id', 't.type_name', 't.portion_size', 'g.category_name', 'g.group_name'])
            ->keyBy(fn ($type) => mb_strtolower($type->type_name));
        $compressedPrices = $compressedTypeIds->isEmpty() ? collect() : DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->where('source', 'esi-jita-4-4')
            ->whereIn('type_id', $compressedTypeIds->pluck('type_id'))
            ->whereNotNull('buy_snapshot_id')
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->orderByDesc('buy_snapshot_id')
            ->get(['type_id', 'buy_price', 'buy_observed_at'])
            ->unique('type_id')->keyBy('type_id');

        // Fetch all current buy prices in one query. Worker 3's derived row takes
        // precedence for ore and ice; all other items use the newest worker row.
        $priceRows = $typeIds->isEmpty() ? collect() : DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->whereIn('type_id', $typeIds)
            ->whereNotNull('buy_snapshot_id')
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->orderByDesc('buy_snapshot_id')
            ->get(['type_id', 'source', 'buy_price', 'buy_observed_at', 'buy_snapshot_id'])
            ->groupBy('type_id');

        $currentPrices = [];
        foreach ($types as $type) {
            $rows = $priceRows->get($type->type_id, collect());
            $derived = $rows->first(fn ($row) => $row->source === 'derived-jita-refined-value');
            $currentPrices[(int) $type->type_id] = $derived ?? $rows->first();
        }

        $itemPayoutRules = DB::table('appraisal_payout_rules')
            ->whereNotNull('type_id')->get()->keyBy('type_id');
        $payoutRules = DB::table('appraisal_payout_rules')
            ->whereNotNull('category_id')->get()->keyBy('category_id');
        $piBuyRules = DB::table('appraisal_pi_buy_rules')->get()->keyBy('type_id');
        $systemSettings = DB::table('buyback_system_status')->pluck('status_value', 'status_key');
        $gasNames = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where('g.group_name', 'Compressed Gas')
            ->pluck('t.type_name')
            ->flatMap(fn (string $name) => [
                mb_strtolower($name),
                mb_strtolower(preg_replace('/^Compressed /i', '', $name)),
            ])->unique()->all();
        $shippingCostPerM3 = max(0.0, (float) ($systemSettings->get('ore_shipping_cost_per_m3') ?? 350));
        $defaultRate = (float) config('buyback.payout_percent', 87);

        $lines = [];
        $unresolvedTypes = [];
        foreach ($parsedItems as $item) {
            $normalizedName = mb_strtolower($item['name']);
            $type = $types->get($normalizedName);
            if (!$type) {
                if (!$ignoreNonMatching) {
                    $unresolvedTypes[] = $item['name'];
                }
                continue;
            }

            $quantity = max(1, (int) $item['quantity']);
            $typeId = (int) $type->type_id;
            $categoryId = (int) ($type->category_id ?? 0);
            $categoryName = (string) ($type->category_name ?? '');
            $market = $currentPrices[$typeId] ?? null;
            $unitPrice = $market ? (float) $market->buy_price : null;
            $isOreOrIce = mb_strtolower($categoryName) === 'asteroid'
                || str_contains(mb_strtolower((string) $type->group_name), 'ice');
            $compressedName = str_starts_with(mb_strtolower($type->type_name), 'compressed ')
                ? $type->type_name : 'Compressed ' . $type->type_name;
            $compressedType = $compressedTypeIds->get(mb_strtolower($compressedName));
            $compressedMarket = $compressedType ? $compressedPrices->get((int) $compressedType->type_id) : null;
            $orePortionSize = max(1, (int) ($type->portion_size ?? 1));
            $compressedReference = $compressedMarket ? (float) $compressedMarket->buy_price : null;
            $volumeM3 = max(0.0, (float) ($type->volume ?? 0));
            $grossValue = $unitPrice !== null ? round($unitPrice * $quantity, 2) : 0.0;

            $rateSource = 'default';
            $payoutPercent = $fixedPayoutPercent;
            if ($payoutPercent === null && isset($itemPayoutRules[$typeId])) {
                $payoutPercent = (float) $itemPayoutRules[$typeId]->payout_percent;
                $rateSource = 'appraisal_payout_rules:item';
            }
            if ($payoutPercent === null && isset($payoutRules[$categoryId])) {
                $payoutPercent = (float) $payoutRules[$categoryId]->payout_percent;
                $rateSource = 'appraisal_payout_rules';
            }

            $isPi = $categoryId === 43 && in_array((int) $type->group_id, [1042, 1034, 1040, 1041], true);
            $piShippingWaivedThrough = '2026-12-23';
            $piShippingWaived = $isPi && now('America/New_York')->toDateString() <= $piShippingWaivedThrough;
            $appliedShippingCostPerM3 = $piShippingWaived ? 0.0 : $shippingCostPerM3;
            $shippingCost = round($volumeM3 * $quantity * $appliedShippingCostPerM3, 2);
            $isMineral = mb_strtolower($categoryName) === 'material'
                && in_array(mb_strtolower((string) $type->group_name), ['mineral', 'moon materials'], true);
            $isIceProduct = in_array(mb_strtolower((string) $type->type_name), [
                'nitrogen isotopes', 'oxygen isotopes', 'hydrogen isotopes', 'helium isotopes',
                'heavy water', 'liquid ozone', 'strontium clathrates',
            ], true);
            $isGas = in_array($normalizedName, $gasNames, true);

            if ($payoutPercent === null && $isMineral) {
                $key = 'mineral_buy_percent_' . $typeId;
                if ($systemSettings->has($key)) {
                    $payoutPercent = (float) $systemSettings->get($key);
                    $rateSource = 'mineral_buy_percent';
                }
            }
            if ($payoutPercent === null && $isIceProduct) {
                $key = 'ice_buy_percent_' . $typeId;
                if ($systemSettings->has($key)) {
                    $payoutPercent = (float) $systemSettings->get($key);
                    $rateSource = 'ice_buy_percent';
                }
            }
            if ($payoutPercent === null && $isGas) {
                $compressed = str_starts_with(mb_strtolower($type->type_name), 'compressed ');
                $key = ($compressed ? 'gas_compressed_percent_' : 'gas_uncompressed_percent_') . $typeId;
                $globalKey = $compressed ? 'gas_compressed_percent' : 'gas_uncompressed_percent';
                if ($systemSettings->has($key) || $systemSettings->has($globalKey)) {
                    $payoutPercent = (float) $systemSettings->get($key, $systemSettings->get($globalKey));
                    $rateSource = $systemSettings->has($key) ? 'gas_item_percent' : 'gas_percent';
                }
            }
            if ($payoutPercent === null && $isPi && isset($piBuyRules[$typeId])) {
                $payoutPercent = (float) $piBuyRules[$typeId]->buy_percent;
                $rateSource = 'appraisal_pi_buy_rules';
            }
            $payoutPercent ??= $defaultRate;

            // Apply the configured rate to the full current market value, then
            // deduct the fixed shipping charge as a separate cost.
            $percentagePayout = round($grossValue * $payoutPercent / 100, 2);
            $payoutValue = $unitPrice !== null ? max(0.0, round($percentagePayout - $shippingCost, 2)) : 0.0;
            $missingPrice = $unitPrice === null;
            $lines[] = [
                'type_id' => $typeId,
                'type_name' => $type->type_name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice ?? 0.0,
                'line_value' => $grossValue,
                'payout_percent' => $payoutPercent,
                'item_price_multiplier' => 1.0,
                'price_multiplier_base_value' => round($grossValue * $payoutPercent / 100, 2),
                'price_multiplier_fixed_cost' => $shippingCost,
                'payout_value' => $payoutValue,
                'shipping_cost' => $shippingCost,
                'shipping_cost_per_m3' => $appliedShippingCostPerM3,
                'shipping_charge_waived' => $piShippingWaived,
                'shipping_waived_through' => $piShippingWaived ? $piShippingWaivedThrough : null,
                'ore_jita_buy_price' => $isOreOrIce ? $compressedReference : null,
                'is_ore_or_ice' => $isOreOrIce,
                'effective_rate_percent' => $isOreOrIce && $compressedReference !== null && $compressedReference > 0
                    ? round($payoutValue / ($compressedReference * $quantity / $orePortionSize) * 100, 4)
                    : ($isOreOrIce ? null : ($grossValue > 0 ? round($payoutValue / $grossValue * 100, 4) : null)),
                'category_id' => $categoryId,
                'category_name' => $categoryName,
                'rate_source' => $rateSource,
                'source' => $market->source ?? 'missing-market-price',
                'observed_at' => $market->buy_observed_at ?? null,
                'valuation_mode' => $missingPrice ? 'missing_price' : 'current_market_price',
                'output_type_id' => null,
                'output_name' => null,
                'output_quantity' => null,
                'conversion_ratio' => null,
                'output_unit_price' => $unitPrice ?? 0.0,
                'refined_materials' => [],
                'missing_price' => $missingPrice,
                'missing_price_reason' => $missingPrice ? 'No worker-maintained Jita buy price is available in market_price_current.' : null,
            ];
        }

        if ($unresolvedTypes) {
            throw ValidationException::withMessages([
                'inventory' => ['These item types are missing from the imported published EVE SDE: ' . implode(', ', array_unique($unresolvedTypes)) . '.'],
            ]);
        }
        if (!$lines) {
            $message = $ignoreNonMatching
                ? 'No priced ship hulls were found in that paste. Non-ship entries are ignored.'
                : 'No recognized items were found to appraise.';
            throw ValidationException::withMessages(['inventory' => [$message]]);
        }

        $gross = round(array_sum(array_column($lines, 'line_value')), 2);
        $payout = round(array_sum(array_column($lines, 'payout_value')), 2);

        return [
            'lines' => $lines,
            'gross_value' => $gross,
            'fees' => round($gross - $payout, 2),
            'payout_value' => $payout,
            'price_side' => 'buy',
            'payout_percent' => $fixedPayoutPercent ?? $defaultRate,
            'region_id' => $regionId,
        ];
    }
}
