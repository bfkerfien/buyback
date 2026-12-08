<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        $npcItemNames = [
            'Neural Network Analyzer',
            'Sleeper Data Library',
            'Ancient Coordinates Database',
            'Sleeper Drone AI Nexus',
        ];

        if (Schema::hasTable('eve_item_types') && Schema::hasTable('worker_npc_price')) {
            $now = now();
            $items = DB::table('eve_item_types')
                ->where('published', true)
                ->whereIn('type_name', $npcItemNames)
                ->get(['type_id', 'type_name']);

            $rows = $items->map(fn ($item) => [
                'type_id' => (int) $item->type_id,
                'item_name' => $item->type_name,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($rows) {
                DB::table('worker_npc_price')->upsert($rows, ['type_id'], ['item_name', 'enabled', 'updated_at']);
                $typeIds = array_column($rows, 'type_id');

                if (Schema::hasTable('worker_general')) {
                    DB::table('worker_general')->whereIn('type_id', $typeIds)->delete();
                }

                if (Schema::hasTable('market_order_depth')) {
                    DB::table('market_order_depth')->whereIn('type_id', $typeIds)->update([
                        'buy_depth' => 100,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Set every published item containing "filament" to 92%, including
        // items that have not yet appeared in an appraisal.
        if (Schema::hasTable('eve_item_types') && Schema::hasTable('appraisal_payout_rules')) {
            $now = now();
            $filaments = DB::table('eve_item_types')
                ->where('published', true)
                ->where('type_name', 'like', '%filament%')
                ->get(['type_id', 'type_name']);

            $rows = $filaments->map(fn ($item) => [
                'type_id' => (int) $item->type_id,
                'type_name' => $item->type_name,
                'updated_by' => null,
                'payout_percent' => 92.00,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($rows) {
                DB::table('appraisal_payout_rules')->upsert(
                    $rows,
                    ['type_id'],
                    ['type_name', 'updated_by', 'payout_percent', 'updated_at']
                );
            }
        }
    }

    public function down(): void
    {
        // Keep the explicit NPC routing, depth, and payout rules. The prior
        // per-item worker assignments and payout percentages cannot be
        // reconstructed safely during rollback.
    }
};
