<?php

namespace App\Http\Controllers;

use App\Services\Appraisal\AppraisalCalculator;
use App\Services\Appraisal\HoloAppraisalClient;
use App\Services\Appraisal\InventoryParser;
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
        HoloAppraisalClient $holo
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

        $buybackByName = collect($buyback['lines'])->keyBy(fn ($line) => $this->key($line['type_name']));
        $holoByName = collect($holoItems)->keyBy(fn ($line) => $this->key($line['name']));
        $names = $buybackByName->keys()->merge($holoByName->keys())->unique()->sort()->values();

        $rows = $names->map(function ($key) use ($buybackByName, $holoByName) {
            $buybackLine = $buybackByName->get($key);
            $holoLine = $holoByName->get($key);
            $buybackQuantity = (int) ($buybackLine['quantity'] ?? 0);
            $holoQuantity = (int) ($holoLine['quantity'] ?? 0);
            $missingPriceReason = $buybackLine['missing_price_reason'] ?? null;
            $buybackTotal = isset($buybackLine['payout_value']) && !$missingPriceReason
                ? (float) $buybackLine['payout_value'] : null;
            $holoTotal = isset($holoLine['total_payout']) ? (float) $holoLine['total_payout'] : null;
            $buybackUnit = $buybackTotal !== null && $buybackQuantity > 0 ? $buybackTotal / $buybackQuantity : null;
            $holoUnit = isset($holoLine['unit_payout']) ? (float) $holoLine['unit_payout'] : null;
            $comparable = $buybackUnit !== null && $holoUnit !== null;
            $difference = $comparable ? $buybackUnit - $holoUnit : null;

            return [
                'name' => $buybackLine['type_name'] ?? $holoLine['name'],
                'buyback_quantity' => $buybackQuantity,
                'holo_quantity' => $holoQuantity,
                'buyback_total_payout' => $buybackTotal,
                'holo_total_payout' => $holoTotal,
                'buyback_unit_payout' => $buybackUnit,
                'holo_unit_payout' => $holoUnit,
                'buyback_type_id' => isset($buybackLine['type_id']) ? (int) $buybackLine['type_id'] : null,
                'buyback_current_payout_percent' => isset($buybackLine['payout_percent']) ? (float) $buybackLine['payout_percent'] : null,
                'buyback_base_value' => isset($buybackLine['line_value']) ? (float) $buybackLine['line_value'] : null,
                'buyback_shipping_cost' => isset($buybackLine['payout_shipping_cost']) ? (float) $buybackLine['payout_shipping_cost'] : 0.0,
                'buyback_missing_price_reason' => $missingPriceReason,
                'difference_per_unit' => $difference,
                'status' => $missingPriceReason ? 'buyback_unavailable' : (!$comparable ? 'not_comparable'
                    : (abs($difference) < 0.005 ? 'equal'
                        : ($difference > 0 ? 'buyback_higher' : 'holo_higher'))),
            ];
        })->values();
        $buybackHasMissingPrices = $rows->contains(fn ($row) => $row['buyback_missing_price_reason'] !== null);

        return response()->json([
            'pickup' => 'BKG-Q2',
            'buyback_total_payout' => $buybackHasMissingPrices ? null : (float) $buyback['payout_value'],
            'holo_total_payout' => round($rows->sum(fn ($row) => $row['holo_total_payout'] ?? 0), 2),
            'buyback_higher' => $rows->where('status', 'buyback_higher')->count(),
            'holo_higher' => $rows->where('status', 'holo_higher')->count(),
            'equal' => $rows->where('status', 'equal')->count(),
            'not_comparable' => $rows->where('status', 'not_comparable')->count(),
            'buyback_unavailable' => $rows->where('status', 'buyback_unavailable')->count(),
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
        $targetTotalPayout = $targetUnitPayout * $quantity;
        $shippingCost = (float) ($line['payout_shipping_cost'] ?? 0);
        $nextPercent = round((($targetTotalPayout + $shippingCost) / $baseValue) * 100, 2);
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
            'message' => $item->type_name . ' payout set to ' . number_format($nextPercent, 2) . '%, targeting 0.05% above evebb.eu.',
        ]);
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
