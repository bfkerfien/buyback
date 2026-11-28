<?php

namespace App\Services;

use App\Services\MarketPriceSnapshotWriter;
use Illuminate\Support\Facades\DB;

final class JitaRefinedOrePriceUpdater
{
    private const MAX_REPROCESSING_YIELD = 0.90628;
    private const DEFAULT_REFINED_MATERIAL_DEPTH = 150000;
    private const REFINED_MATERIAL_DEPTH_OVERRIDES = [
        34 => 60000000, // Tritanium
        35 => 7000000, // Pyerite
        36 => 3500000, // Mexallon
        37 => 1000000, // Isogen
    ];

    /**
     * Store a derived one-item price for each ore and ice type from its full
     * SDE batch output, using the current Jita buy depth of each refined item.
     *
     * @return array{saved:int,skipped:int}
     */
    public function refresh(): array
    {
        $types = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where('t.type_name', 'not like', '%Kangite%')
            ->where(function ($query): void {
                $query->where('g.category_name', 'Asteroid')
                    ->orWhereIn('g.group_name', ['Ice', 'Compressed Ice'])
                    ->orWhere('g.group_name', 'like', '%Ore%');
            })
            ->get([
                't.type_id',
                't.type_name',
                't.portion_size',
                'g.group_name',
            ]);

        $compressedNames = $types->filter(fn ($type) =>
            str_starts_with(mb_strtolower($type->type_name), 'compressed ')
        )->map(fn ($type) => trim(mb_substr($type->type_name, mb_strlen('Compressed '))))
            ->unique()->values();

        $baseTypes = $compressedNames->isEmpty() ? collect() : DB::table('eve_item_types')
            ->where('published', true)
            ->whereIn('type_name', $compressedNames)
            ->get(['type_id', 'type_name'])
            ->keyBy(fn ($type) => mb_strtolower($type->type_name));

        $recipeIds = $types->mapWithKeys(function ($type) use ($baseTypes): array {
            $isCompressed = str_starts_with(mb_strtolower($type->type_name), 'compressed ');
            $baseName = $isCompressed
                ? trim(mb_substr($type->type_name, mb_strlen('Compressed ')))
                : null;
            $base = $baseName !== null ? $baseTypes->get(mb_strtolower($baseName)) : null;

            return [(int) $type->type_id => $isCompressed ? (int) ($base?->type_id ?? 0) : (int) $type->type_id];
        });

        $recipes = DB::table('eve_type_materials')
            ->whereIn('type_id', $recipeIds->values()->filter(fn ($id) => (int) $id > 0)->unique())
            ->get(['type_id', 'material_type_id', 'quantity'])
            ->groupBy('type_id');

        $records = [];
        $createdAt = now();
        $skipped = 0;
        $regionId = (string) config('buyback.region_id', '10000002');

        foreach ($types as $type) {
            $recipeTypeId = (int) $recipeIds->get((int) $type->type_id, 0);
            $recipe = $recipeTypeId > 0 ? $recipes->get($recipeTypeId, collect()) : collect();
            $portionSize = max(1, (int) ($type->portion_size ?? 1));

            if ($recipe->isEmpty()) {
                $skipped++;
                continue;
            }

            $batchValue = 0.0;
            $observedAt = null;
            $complete = true;

            foreach ($recipe as $material) {
                $yieldedQuantity = (int) floor((int) $material->quantity * self::MAX_REPROCESSING_YIELD);
                if ($yieldedQuantity < 1) {
                    continue;
                }

                $materialTypeId = (int) $material->material_type_id;
                $marketDepth = self::REFINED_MATERIAL_DEPTH_OVERRIDES[$materialTypeId]
                    ?? self::DEFAULT_REFINED_MATERIAL_DEPTH;
                $market = $this->marginalJitaBuyPrice($materialTypeId, $marketDepth);
                if ($market === null) {
                    $complete = false;
                    break;
                }

                $batchValue += $yieldedQuantity * $market['price'];
                $observedAt = max((string) $observedAt, (string) $market['observed_at']);
            }

            if (!$complete || $batchValue <= 0) {
                $skipped++;
                continue;
            }

            $records[] = [
                'type_id' => (int) $type->type_id,
                'region_id' => $regionId,
                'source' => 'derived-jita-refined-value',
                'buy_price' => round($batchValue / $portionSize, 4),
                'sell_price' => null,
                'observed_at' => $observedAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        app(MarketPriceSnapshotWriter::class)->store($records);

        return ['saved' => count($records), 'skipped' => $skipped];
    }

    private function marginalJitaBuyPrice(int $typeId, int $quantity): ?array
    {
        $regionId = (string) config('buyback.region_id', '10000002');
        $locationId = (int) config('buyback.jita_station_id', 60003760);

        $latest = DB::table('market_order_book_snapshots')
            ->where('type_id', $typeId)
            ->where('region_id', $regionId)
            ->where('location_id', $locationId)
            ->where('is_buy_order', true)
            ->max('observed_at');

        if (!$latest) {
            return null;
        }

        $orders = DB::table('market_order_book_snapshots')
            ->where('type_id', $typeId)
            ->where('region_id', $regionId)
            ->where('location_id', $locationId)
            ->where('is_buy_order', true)
            ->where('observed_at', $latest)
            ->orderByDesc('price')
            ->get(['price', 'volume_remain']);

        $remaining = max(1, $quantity);
        foreach ($orders as $order) {
            $volume = (int) $order->volume_remain;
            if ($volume >= $remaining) {
                return ['price' => (float) $order->price, 'observed_at' => (string) $latest];
            }
            $remaining -= $volume;
        }

        return null;
    }
}
