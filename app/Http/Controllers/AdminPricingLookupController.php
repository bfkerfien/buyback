<?php

namespace App\Http\Controllers;

use App\Services\JitaMarketPriceRefresher;
use App\Services\OreRefinedValueCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminPricingLookupController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $query = trim($data['q']);

        $items = DB::table('eve_item_types')
            ->where('published', true)
            ->where('type_name', 'like', '%' . addcslashes($query, '%_\\') . '%')
            ->orderBy('type_name')
            ->limit(20)
            ->get(['type_id', 'type_name']);

        return response()->json(['items' => $items]);
    }

    public function show(Request $request, int $typeId): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $item = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.type_id', $typeId)
            ->where('t.published', true)
            ->first(['t.type_id', 't.type_name', 'g.category_id', 'g.category_name', 'g.group_name']);
        abort_unless($item, 404, 'Published item not found.');

        return response()->json($this->itemPayload($item));
    }

    public function saveDepth(
        Request $request,
        int $typeId,
        JitaMarketPriceRefresher $refresher,
        OreRefinedValueCalculator $oreValues
    ): JsonResponse {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['buy_depth' => ['required', 'integer', 'min:1', 'max:2000000000']]);
        $item = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.type_id', $typeId)
            ->where('t.published', true)
            ->first(['t.type_id', 't.type_name', 'g.category_id', 'g.category_name', 'g.group_name']);
        abort_unless($item, 404, 'Published item not found.');

        $depth = (int) $data['buy_depth'];
        $regionId = (string) config('buyback.region_id', '10000002');
        $source = 'esi-jita-4-4-depth-' . $depth;
        DB::transaction(function () use ($typeId, $depth, $regionId, $source, $item): void {
            DB::table('market_order_depth')->updateOrInsert(
                ['type_id' => $typeId],
                ['buy_depth' => $depth, 'created_at' => now(), 'updated_at' => now()]
            );

            $prices = DB::table('market_price_current')
                ->where('region_id', $regionId)
                ->where('type_id', $typeId);
            if ((int) $item->category_id === 25) {
                $prices->where('source', '!=', $source)
                    ->where('source', '!=', 'worker-ore-refined-value');
            } else {
                $prices->where('source', '!=', $source);
            }
            $prices->delete();
        });

        $worker = $this->workerFor($typeId, (int) $item->category_id);
        if ((int) $item->category_id === 25) {
            $baseName = preg_replace('/^Compressed\s+/i', '', $item->type_name);
            $baseTypeId = DB::table('eve_item_types')
                ->where('published', true)
                ->where('type_name', $baseName)
                ->value('type_id');
            $inputTypeIds = $baseTypeId
                ? DB::table('eve_type_materials')->where('type_id', (int) $baseTypeId)
                    ->pluck('material_type_id')->map(fn ($id) => (int) $id)->unique()->values()->all()
                : [];

            if ($inputTypeIds) {
                $refresher->refreshTypes($inputTypeIds);
            }
            $result = $oreValues->calculateAndStore([$typeId]);
            $refreshMessage = ($result['calculated'] ?? 0) > 0
                ? 'Worker 3 refreshed this ore and saved its refined value.'
                : 'Depth saved. Worker 3 could not publish a refined value; a refining input price or recipe is missing.';
        } else {
            $result = $refresher->refreshTypes([$typeId]);
            $refreshMessage = ($result['saved'] ?? 0) > 0
                ? $this->workerLabel($worker) . ' refreshed this item.'
                : 'Depth saved, but no usable Jita buy price was available at this depth.';
        }

        return response()->json([
            ...$this->itemPayload($item),
            'saved' => true,
            'worker' => $worker,
            'refresh_message' => $refreshMessage,
        ]);
    }

    public function savePayout(Request $request, int $typeId): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['payout_percent' => ['required', 'numeric', 'min:0.01', 'max:999.99']]);
        $item = DB::table('eve_item_types')
            ->where('type_id', $typeId)
            ->where('published', true)
            ->first(['type_id', 'type_name']);
        abort_unless($item, 404, 'Published item not found.');

        DB::table('appraisal_payout_rules')->updateOrInsert(
            ['type_id' => $typeId],
            [
                'type_name' => $item->type_name,
                'payout_percent' => round((float) $data['payout_percent'], 2),
                'updated_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return response()->json([
            'saved' => true,
            'type_id' => $typeId,
            'type_name' => $item->type_name,
            'payout_percent' => round((float) $data['payout_percent'], 2),
        ]);
    }

    private function itemPayload(object $item): array
    {
        return [
            'type_id' => (int) $item->type_id,
            'type_name' => $item->type_name,
            'category_id' => (int) $item->category_id,
            'category_name' => $item->category_name,
            'group_name' => $item->group_name,
            'buy_depth' => (int) (DB::table('market_order_depth')->where('type_id', $item->type_id)->value('buy_depth') ?: 2000),
            'payout_percent' => DB::table('appraisal_payout_rules')->where('type_id', $item->type_id)->value('payout_percent'),
        ];
    }

    private function workerFor(int $typeId, int $categoryId): string
    {
        if ($categoryId === 25) {
            return 'worker_ore';
        }
        if (DB::table('worker_pi')->where('type_id', $typeId)->exists()) {
            return 'worker_pi';
        }
        if (DB::table('worker_ore')->where('type_id', $typeId)->exists()) {
            return 'worker_ore';
        }
        if (DB::table('worker_general')->where('type_id', $typeId)->exists()) {
            return 'worker_general';
        }

        return 'jita_price_refresher';
    }

    private function workerLabel(string $worker): string
    {
        return match ($worker) {
            'worker_ore' => 'Worker 3',
            'worker_pi' => 'Worker 2',
            'worker_general' => 'Worker 1',
            default => 'Jita price refresh',
        };
    }
}
