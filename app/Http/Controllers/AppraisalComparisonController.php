<?php

namespace App\Http\Controllers;

use App\Services\Appraisal\AppraisalCalculator;
use App\Services\Appraisal\HoloAppraisalClient;
use App\Services\Appraisal\InventoryParser;
use App\Services\Eve\ExcludedMissionOre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            $buybackTotal = isset($buybackLine['payout_value']) ? (float) $buybackLine['payout_value'] : null;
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
                'difference_per_unit' => $difference,
                'status' => !$comparable ? 'not_comparable'
                    : (abs($difference) < 0.005 ? 'equal'
                        : ($difference > 0 ? 'buyback_higher' : 'holo_higher')),
            ];
        })->values();

        return response()->json([
            'pickup' => 'BKG-Q2',
            'buyback_total_payout' => (float) $buyback['payout_value'],
            'holo_total_payout' => round($rows->sum(fn ($row) => $row['holo_total_payout'] ?? 0), 2),
            'buyback_higher' => $rows->where('status', 'buyback_higher')->count(),
            'holo_higher' => $rows->where('status', 'holo_higher')->count(),
            'equal' => $rows->where('status', 'equal')->count(),
            'not_comparable' => $rows->where('status', 'not_comparable')->count(),
            'rows' => $rows,
        ]);
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
