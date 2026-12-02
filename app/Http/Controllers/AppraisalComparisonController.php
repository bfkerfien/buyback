<?php

namespace App\Http\Controllers;

use App\Services\Appraisal\AppraisalCalculator;
use App\Services\Appraisal\HoloAppraisalClient;
use App\Services\Appraisal\InventoryParser;
use App\Services\Appraisal\MarketBaitersAppraisalClient;
use App\Services\Eve\ExcludedMissionOre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppraisalComparisonController extends Controller
{
    public function compare(
        Request $request,
        InventoryParser $parser,
        AppraisalCalculator $calculator,
        HoloAppraisalClient $holo,
        MarketBaitersAppraisalClient $marketBaiters
    ): JsonResponse {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'inventory' => ['required', 'string', 'max:50000'],
        ]);

        $items = array_values(array_filter(
            $parser->parse($data['inventory']),
            fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));
        if (!$items) {
            throw ValidationException::withMessages([
                'inventory' => 'No supported item names and quantities were found.',
            ]);
        }

        $buyback = $calculator->calculate($items);
        $sharedInventory = implode("\n", array_map(
            fn ($item) => $item['name'] . "\t" . (int) $item['quantity'],
            $items
        ));
        $holoItems = $holo->appraise($sharedInventory);
        $marketBaitersItems = $marketBaiters->appraise($sharedInventory, 'BKG-Q2');

        $buybackByName = collect($buyback['lines'])->keyBy(fn ($line) => $this->key($line['type_name']));
        $holoByName = collect($holoItems)->keyBy(fn ($line) => $this->key($line['name']));
        $marketBaitersByName = collect($marketBaitersItems)->keyBy(fn ($line) => $this->key($line['name']));
        $inputByName = collect($items)->keyBy(fn ($line) => $this->key($line['name']));
        $names = $inputByName->keys()->merge($buybackByName->keys())->merge($holoByName->keys())
            ->merge($marketBaitersByName->keys())->unique()->sort()->values();

        $rows = $names->map(function ($key) use ($buybackByName, $holoByName, $marketBaitersByName, $inputByName) {
            $buybackLine = $buybackByName->get($key);
            $holoLine = $holoByName->get($key);
            $marketBaitersLine = $marketBaitersByName->get($key);
            $inputLine = $inputByName->get($key);
            $quantity = (int) ($inputLine['quantity'] ?? $buybackLine['quantity'] ?? 0);
            $missingPriceReason = $buybackLine['missing_price_reason'] ?? null;
            // Recognized items without a local price remain comparable at zero ISK.
            $buybackTotal = isset($buybackLine['payout_value']) ? (float) $buybackLine['payout_value'] : null;
            $holoTotal = isset($holoLine['total_payout']) ? (float) $holoLine['total_payout'] : null;
            $marketBaitersTotal = isset($marketBaitersLine['total_payout']) ? (float) $marketBaitersLine['total_payout'] : null;
            $buybackUnit = $buybackTotal !== null && $quantity > 0 ? $buybackTotal / $quantity : null;
            $holoUnit = isset($holoLine['unit_payout']) ? (float) $holoLine['unit_payout'] : null;
            $marketBaitersUnit = isset($marketBaitersLine['unit_payout']) ? (float) $marketBaitersLine['unit_payout'] : null;
            $differenceVsHolo = $buybackUnit !== null && $holoUnit !== null ? $buybackUnit - $holoUnit : null;
            $differencePercentVsHolo = $differenceVsHolo !== null && $holoUnit > 0
                ? ($differenceVsHolo / $holoUnit) * 100 : null;
            $differenceVsMarketBaiters = $buybackUnit !== null && $marketBaitersUnit !== null
                ? $buybackUnit - $marketBaitersUnit : null;
            $differencePercentVsMarketBaiters = $differenceVsMarketBaiters !== null && $marketBaitersUnit > 0
                ? ($differenceVsMarketBaiters / $marketBaitersUnit) * 100 : null;
            $recommendedPayoutPercent = $holoUnit !== null && $holoUnit > 0 && $buybackLine
                ? $this->targetPayoutPercent($holoUnit, $buybackLine) : null;

            return [
                'name' => $buybackLine['type_name'] ?? $holoLine['name'] ?? $marketBaitersLine['name'] ?? $inputLine['name'] ?? $key,
                'quantity' => $quantity,
                'buyback_total_payout' => $buybackTotal,
                'holo_total_payout' => $holoTotal,
                'marketbaiters_total_payout' => $marketBaitersTotal,
                'buyback_unit_payout' => $buybackUnit,
                'holo_unit_payout' => $holoUnit,
                'marketbaiters_unit_payout' => $marketBaitersUnit,
                'buyback_type_id' => isset($buybackLine['type_id']) ? (int) $buybackLine['type_id'] : null,
                'buyback_current_payout_percent' => isset($buybackLine['payout_percent']) ? (float) $buybackLine['payout_percent'] : null,
                'buyback_base_value' => isset($buybackLine['line_value']) ? (float) $buybackLine['line_value'] : null,
                'buyback_shipping_cost' => isset($buybackLine['payout_shipping_cost']) ? (float) $buybackLine['payout_shipping_cost'] : 0.0,
                'recommended_payout_percent' => $recommendedPayoutPercent,
                'buyback_missing_price_reason' => $missingPriceReason,
                'difference_percent_vs_holo' => $differencePercentVsHolo,
                'difference_percent_vs_marketbaiters' => $differencePercentVsMarketBaiters,
                'status_vs_holo' => $this->comparisonStatus($differenceVsHolo),
                'status_vs_marketbaiters' => $this->comparisonStatus($differenceVsMarketBaiters),
            ];
        })->values();

        return response()->json([
            'pickup' => 'BKG-Q2',
            'buyback_higher_than_holo' => $rows->where('status_vs_holo', 'buyback_higher')->count(),
            'buyback_higher_than_marketbaiters' => $rows->where('status_vs_marketbaiters', 'buyback_higher')->count(),
            'rows' => $rows,
        ]);
    }

    public function saveItemPayout(
        Request $request,
        InventoryParser $parser,
        AppraisalCalculator $calculator
    ): JsonResponse {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'inventory' => ['required', 'string', 'max:50000'],
            'type_id' => ['required', 'integer', 'min:1'],
            'holo_unit_payout' => ['required', 'numeric', 'gt:0'],
            'expected_payout_percent' => ['required', 'numeric', 'min:0.01', 'max:999.99'],
        ]);

        $items = array_values(array_filter(
            $parser->parse($data['inventory']),
            fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));
        if (!$items) {
            throw ValidationException::withMessages(['inventory' => 'No supported item names and quantities were found.']);
        }

        $buyback = $calculator->calculate($items);
        $line = collect($buyback['lines'])->firstWhere('type_id', (int) $data['type_id']);
        abort_unless($line, 422, 'That item is no longer present in the appraisal. Run the comparison again.');
        abort_if(!empty($line['missing_price']), 422, $line['missing_price_reason'] ?? 'EveBuyback has no current price for this item.');
        abort_if(
            abs((float) $line['payout_percent'] - (float) $data['expected_payout_percent']) > 0.005,
            409,
            'This item payout rate changed after the comparison. Run the comparison again before saving.'
        );

        $baseValue = (float) ($line['line_value'] ?? 0);
        $quantity = (int) ($line['quantity'] ?? 0);
        abort_if($baseValue <= 0 || $quantity <= 0, 422, 'EveBuyback could not calculate a usable payout base for this item.');

        $holoUnitPayout = (float) $data['holo_unit_payout'];
        $targetUnitPayout = $holoUnitPayout * 1.0005;
        $nextPercent = $this->targetPayoutPercent($holoUnitPayout, $line);
        abort_if($nextPercent === null, 422, 'EveBuyback could not calculate a usable payout percentage.');
        abort_if($nextPercent < 0.01 || $nextPercent > 999.99, 422, 'The target payout percentage is outside the supported range.');

        $item = DB::table('eve_item_types')
            ->where('type_id', (int) $data['type_id'])
            ->where('type_name', $line['type_name'])
            ->where('published', true)
            ->first(['type_id', 'type_name']);
        abort_unless($item, 422, 'That item is no longer a published EVE item. Run the comparison again.');

        DB::transaction(function () use ($request, $item, $nextPercent, $holoUnitPayout, $targetUnitPayout): void {
            DB::table('appraisal_payout_rules')->updateOrInsert(
                ['type_id' => (int) $item->type_id],
                [
                    'type_name' => $item->type_name,
                    'payout_percent' => $nextPercent,
                    'updated_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'appraisal_payout_rule.adjusted_from_comparison',
                'subject_type' => 'eve_item_type',
                'subject_id' => $item->type_id,
                'details' => json_encode([
                    'item' => $item->type_name,
                    'holo_unit_payout' => $holoUnitPayout,
                    'target_unit_payout' => $targetUnitPayout,
                    'saved_payout_percent' => $nextPercent,
                    'margin_percent' => 0.05,
                ]),
                'ip_address' => $request->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json([
            'saved' => true,
            'type_id' => (int) $item->type_id,
            'name' => $item->type_name,
            'payout_percent' => $nextPercent,
            'target_unit_payout' => round($targetUnitPayout, 2),
            'message' => $item->type_name . ' payout set to ' . number_format($nextPercent, 2) . '%, targeting 0.05% above Holo.',
        ]);
    }

    private function targetPayoutPercent(float $holoUnitPayout, array $line): ?float
    {
        $baseValue = (float) ($line['line_value'] ?? 0);
        $quantity = (int) ($line['quantity'] ?? 0);
        if ($baseValue <= 0 || $quantity <= 0) {
            return null;
        }

        $targetTotalPayout = $holoUnitPayout * 1.0005 * $quantity;
        $shippingCost = (float) ($line['payout_shipping_cost'] ?? 0);
        $rawPercent = (($targetTotalPayout + $shippingCost) / $baseValue) * 100;

        // Payout rules support two decimal places; round upward so the saved rate
        // never falls below the requested 0.05% advantage over Holo.
        return ceil($rawPercent * 100 - 1.0e-8) / 100;
    }

    private function comparisonStatus(?float $difference): string
    {
        if ($difference === null) {
            return 'not_comparable';
        }

        if (abs($difference) < 0.005) {
            return 'equal';
        }

        return $difference > 0 ? 'buyback_higher' : 'competitor_higher';
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
