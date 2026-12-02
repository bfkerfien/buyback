<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('market_order_depth', function (Blueprint $table) {
            $table->unsignedBigInteger('type_id')->primary();
            $table->unsignedBigInteger('buy_depth')->default(2000);
            $table->timestamps();
        });

        $now = now();
        DB::table('eve_item_types')
            ->where('published', true)
            ->orderBy('type_id')
            ->select('type_id')
            ->chunk(1000, function ($types) use ($now) {
                $rows = $types->map(fn ($type) => [
                    'type_id' => (int) $type->type_id,
                    'buy_depth' => 2000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                if ($rows) {
                    DB::table('market_order_depth')->insert($rows);
                }
            });

        // Preserve explicit per-item mineral and ice depths from the legacy
        // key/value table. Items without a prior setting keep the new 2,000 default.
        $legacyItemDepths = DB::table('buyback_system_status')
            ->where(function ($query) {
                $query->where('status_key', 'like', 'mineral_buy_depth_%')
                    ->orWhere('status_key', 'like', 'ice_buy_depth_%');
            })
            ->get(['status_key', 'status_value']);

        foreach ($legacyItemDepths as $setting) {
            if (!preg_match('/^(?:mineral|ice)_buy_depth_(\d+)$/', $setting->status_key, $matches)) {
                continue;
            }

            $typeId = (int) $matches[1];
            $depth = max(1, (int) $setting->status_value);
            DB::table('market_order_depth')
                ->where('type_id', $typeId)
                ->update(['buy_depth' => $depth, 'updated_at' => $now]);
        }

        // gas_buy_depth was a single shared value. Copy it to every published
        // compressed gas item so each item now has its own independent row.
        $legacyGasDepth = DB::table('buyback_system_status')
            ->where('status_key', 'gas_buy_depth')
            ->value('status_value');

        if ($legacyGasDepth !== null) {
            $gasDepth = max(1, (int) $legacyGasDepth);
            $compressedGasTypeIds = DB::table('eve_item_types as t')
                ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
                ->where('t.published', true)
                ->where('g.group_name', 'Compressed Gas')
                ->pluck('t.type_id');

            if ($compressedGasTypeIds->isNotEmpty()) {
                DB::table('market_order_depth')
                    ->whereIn('type_id', $compressedGasTypeIds)
                    ->update(['buy_depth' => $gasDepth, 'updated_at' => $now]);
            }
        }

        // Remove only legacy depth settings. Full-refresh status and any
        // unrelated application status records remain untouched.
        $legacyDepthKeys = $legacyItemDepths
            ->pluck('status_key')
            ->filter(fn ($key) => preg_match('/^(?:mineral|ice)_buy_depth_\d+$/', $key))
            ->values()
            ->all();

        if ($legacyDepthKeys) {
            DB::table('buyback_system_status')->whereIn('status_key', $legacyDepthKeys)->delete();
        }

        DB::table('buyback_system_status')
            ->where('status_key', 'gas_buy_depth')
            ->delete();
    }

    public function down(): void
    {
        // Restore per-item legacy keys for mineral and ice types, and restore
        // the shared gas setting from the first compressed gas item available.
        $mineralAndIceTypes = DB::table('eve_item_types as t')
            ->leftJoin('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where(function ($query) {
                $query->where('g.group_name', 'Mineral')
                    ->orWhere('g.group_name', 'Moon Materials')
                    ->orWhere('g.group_name', 'Ice')
                    ->orWhere('g.group_name', 'Compressed Ice')
                    ->orWhereIn('t.type_name', [
                        'Nitrogen Isotopes', 'Heavy Water',
                        'Strontium Clathrates', 'Liquid Ozone',
                    ]);
            })
            ->get(['t.type_id', 'g.group_name', 't.type_name']);

        foreach ($mineralAndIceTypes as $type) {
            $prefix = in_array($type->group_name, ['Ice', 'Compressed Ice'], true)
                || in_array($type->type_name, ['Nitrogen Isotopes', 'Heavy Water', 'Strontium Clathrates', 'Liquid Ozone'], true)
                ? 'ice_buy_depth_'
                : 'mineral_buy_depth_';

            $depth = DB::table('market_order_depth')
                ->where('type_id', $type->type_id)
                ->value('buy_depth');

            if ($depth !== null) {
                DB::table('buyback_system_status')->updateOrInsert(
                    ['status_key' => $prefix . $type->type_id],
                    ['status_value' => (string) $depth, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        $gasDepth = DB::table('market_order_depth as d')
            ->join('eve_item_types as t', 't.type_id', '=', 'd.type_id')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where('g.group_name', 'Compressed Gas')
            ->orderBy('t.type_id')
            ->value('d.buy_depth');

        if ($gasDepth !== null) {
            DB::table('buyback_system_status')->updateOrInsert(
                ['status_key' => 'gas_buy_depth'],
                ['status_value' => (string) $gasDepth, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        Schema::dropIfExists('market_order_depth');
    }
};
