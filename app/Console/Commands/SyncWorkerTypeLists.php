<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SyncWorkerTypeLists extends Command
{
    protected $signature = 'buyback:sync-worker-type-lists';
    protected $description = 'Synchronize the dedicated general, PI, and ore market-price worker type lists from Buyback data and the CCP SDE.';

    public function handle(): int
    {
        foreach (['worker_general', 'worker_pi', 'worker_ore', 'worker_npc_price'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->error("Missing {$table} table. Run database migrations first.");
                return self::FAILURE;
            }
        }

        $now = now();
        $oreItems = DB::table('eve_item_types as t')
            ->leftJoin('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('g.category_name', 'Asteroid')
                        ->whereNotIn('t.type_name', [
                            'Arisite', 'Augumene', 'Banidine', 'Flawed Gneiss', 'Geodite',
                            'Green Arisite', 'Lyavite', 'Mercium', 'Oeryl', 'Pithix', 'Polygypsum', 'Zuthrine',
                        ]);
                })->orWhere(function ($q) {
                    $q->where(function ($moon) {
                        $moon->where('g.category_name', 'like', '%Moon%')
                            ->orWhere('g.group_name', 'like', '%Moon%');
                    });
                })->orWhere(function ($q) {
                    $q->where('g.group_name', 'Compressed Ice')
                        ->where('t.type_name', 'like', 'Compressed %');
                })->orWhereIn('t.type_name', [
                    'Tritanium', 'Pyerite', 'Mexallon', 'Isogen',
                    'Nocxium', 'Zydrine', 'Megacyte', 'Morphite',
                    'Nitrogen Isotopes', 'Oxygen Isotopes',
                    'Hydrogen Isotopes', 'Helium Isotopes',
                    'Liquid Ozone', 'Heavy Water', 'Strontium Clathrates',
                ]);
            })
            ->orderBy('t.type_id')
            ->get(['t.type_id', 't.type_name'])
            ->unique('type_id')
            ->values();

        // Add every SDE reprocessing output required to value the selected ores.
        // This includes standard minerals, ice products, and moon materials.
        if (Schema::hasTable('eve_type_materials') && $oreItems->isNotEmpty()) {
            $oreRecipeTypeIds = $oreItems->pluck('type_id')->map(fn ($id) => (int) $id)->all();
            $refinedOutputIds = DB::table('eve_type_materials')
                ->whereIn('type_id', $oreRecipeTypeIds)
                ->pluck('material_type_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($refinedOutputIds->isNotEmpty()) {
                $refinedOutputItems = DB::table('eve_item_types')
                    ->whereIn('type_id', $refinedOutputIds)
                    ->where('published', true)
                    ->get(['type_id', 'type_name']);
                $oreItems = $oreItems->concat($refinedOutputItems)->unique('type_id')->values();
            }
        }

        $oreRows = $oreItems->map(fn ($item) => [
            'type_id' => (int) $item->type_id,
            'item_name' => $item->type_name,
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if ($oreRows) {
            DB::table('worker_ore')->upsert($oreRows, ['type_id'], ['item_name', 'updated_at']);
            $oreIds = array_column($oreRows, 'type_id');
            DB::table('worker_ore')->whereNotIn('type_id', $oreIds)->delete();
        } else {
            $oreIds = [];
            $this->warn('No Worker 2 item types matched the imported EVE catalog; existing worker_ore rows were left untouched.');
        }

        $piIds = [];
        if (Schema::hasTable('eve_planet_schematics') && Schema::hasTable('eve_planet_schematic_inputs')) {
            $piIds = array_values(array_unique(array_filter(array_map('intval', array_merge(
                DB::table('eve_planet_schematics')->pluck('product_type_id')->all(),
                DB::table('eve_planet_schematic_inputs')->pluck('type_id')->all()
            )), fn (int $id) => $id > 0)));
        }

        if ($piIds) {
            $piItems = DB::table('eve_item_types')
                ->whereIn('type_id', $piIds)
                ->orderBy('type_id')
                ->get(['type_id', 'type_name']);

            $piRows = $piItems->map(fn ($item) => [
                'type_id' => (int) $item->type_id,
                'item_name' => $item->type_name,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($piRows) {
                DB::table('worker_pi')->upsert($piRows, ['type_id'], ['item_name', 'updated_at']);
                DB::table('worker_pi')->whereNotIn('type_id', array_column($piRows, 'type_id'))->delete();
                $piIds = array_column($piRows, 'type_id');
            }
        } else {
            $this->warn('No PI schematic types are imported; existing worker_pi rows were left untouched.');
        }

        $generalItems = DB::table('appraisal_quote_items')
            ->select('type_id', 'type_name')
            ->distinct()
            ->orderBy('type_id')
            ->get();

        // Overseer's Personal Effects and the five selected Sleeper/Neural items belong exclusively to the NPC Price Worker.
        $npcSpecialNames = [
            'Neural Network Analyzer',
            'Sleeper Data Library',
            'Ancient Coordinates Database',
            'Sleeper Drone AI Nexus',
        ];
        $npcPriceItems = DB::table('eve_item_types')
            ->where('published', true)
            ->where(function ($query) use ($npcSpecialNames) {
                $query->whereBetween('type_id', [19400, 19422])
                    ->orWhereIn('type_name', $npcSpecialNames);
            })
            ->orderBy('type_id')
            ->get(['type_id', 'type_name']);
        $npcPriceTypeIds = $npcPriceItems->pluck('type_id')->map(fn ($id) => (int) $id)->all();
        $npcPriceRows = $npcPriceItems->map(fn ($item) => [
            'type_id' => (int) $item->type_id,
            'item_name' => $item->type_name,
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();
        if ($npcPriceRows) {
            DB::table('worker_npc_price')->upsert($npcPriceRows, ['type_id'], ['item_name', 'updated_at']);
        }
        if ($npcPriceTypeIds) {
            DB::table('worker_npc_price')->whereNotIn('type_id', $npcPriceTypeIds)->delete();
        }
        if (count($npcPriceTypeIds) !== 27) {
            $this->warn('NPC Price Worker list contains ' . count($npcPriceTypeIds) . ' items; expected 23 Overseer effects plus 4 selected NPC-priced items. Verify the imported published EVE SDE.');
        }

        $excludedIds = array_fill_keys(array_merge($oreIds, $piIds, $npcPriceTypeIds), true);
        $generalRows = $generalItems
            ->filter(fn ($item) => !isset($excludedIds[(int) $item->type_id]))
            // Overseer's Personal Effects are not part of the general worker.
            ->filter(fn ($item) => !preg_match('/overseer.*personal effect/i', (string) $item->type_name))
            ->map(fn ($item) => [
                'type_id' => (int) $item->type_id,
                'item_name' => $item->type_name,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all();

        if ($generalRows) {
            DB::table('worker_general')->upsert($generalRows, ['type_id'], ['item_name', 'updated_at']);
        }

        if ($excludedIds) {
            DB::table('worker_general')->whereIn('type_id', array_keys($excludedIds))->delete();
        }

        $this->info('Worker type lists synchronized: '
            . DB::table('worker_general')->count() . ' general, '
            . DB::table('worker_pi')->count() . ' PI, '
            . DB::table('worker_ore')->count() . ' ore/ice/material items, '
            . DB::table('worker_npc_price')->count() . ' NPC-priced items.');

        return self::SUCCESS;
    }
}
