<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('eve_item_types') || !Schema::hasTable('appraisal_payout_rules')) {
            return;
        }

        $now = now();
        $items = DB::table('eve_item_types')
            ->where('published', true)
            ->where('type_name', 'like', "%Overseer's Personal Effects%")
            ->get(['type_id', 'type_name']);

        foreach ($items as $item) {
            $updated = DB::table('appraisal_payout_rules')
                ->where('type_id', (int) $item->type_id)
                ->update([
                    'type_name' => $item->type_name,
                    'payout_percent' => 93.00,
                    'updated_by' => null,
                    'updated_at' => $now,
                ]);

            if ($updated === 0 && !DB::table('appraisal_payout_rules')->where('type_id', (int) $item->type_id)->exists()) {
                DB::table('appraisal_payout_rules')->insert([
                    'type_id' => (int) $item->type_id,
                    'type_name' => $item->type_name,
                    'payout_percent' => 93.00,
                    'updated_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep the explicit 93% rules; previous per-item rates cannot be
        // reconstructed safely during rollback.
    }
};
