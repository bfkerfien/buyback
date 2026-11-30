<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $piRulesExist = Schema::hasTable('appraisal_pi_buy_rules');
        if ($piRulesExist) {
            $piRules = DB::table('appraisal_pi_buy_rules')->get();
            foreach ($piRules as $rule) {
                DB::table('appraisal_payout_rules')->insertOrIgnore([
                    'type_id' => (int) $rule->type_id,
                    'type_name' => $rule->type_name,
                    'payout_percent' => $rule->buy_percent,
                    'updated_by' => null,
                    'created_at' => $rule->created_at,
                    'updated_at' => $rule->updated_at,
                ]);
            }

            $piTypeIds = $piRules->pluck('type_id');
            $covered = DB::table('appraisal_payout_rules')->whereIn('type_id', $piTypeIds)->count();
            if ($covered !== $piTypeIds->unique()->count()) {
                throw new RuntimeException('Some PI buy rules could not be represented by individual appraisal payout rules.');
            }
        }

        $categoryRules = DB::table('appraisal_payout_rules')->whereNull('type_id')->get();
        foreach ($categoryRules as $categoryRule) {
            $items = DB::table('eve_item_types as item')
                ->join('eve_item_groups as groups', 'groups.group_id', '=', 'item.group_id')
                ->where('item.published', true)
                ->where('groups.category_id', $categoryRule->category_id)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('appraisal_payout_rules as existing')
                        ->whereColumn('existing.type_id', 'item.type_id');
                })
                ->get(['item.type_id', 'item.type_name']);

            foreach ($items as $item) {
                DB::table('appraisal_payout_rules')->insertOrIgnore([
                    'type_id' => (int) $item->type_id,
                    'type_name' => $item->type_name,
                    'payout_percent' => $categoryRule->payout_percent,
                    'updated_by' => $categoryRule->updated_by,
                    'created_at' => $categoryRule->created_at,
                    'updated_at' => $categoryRule->updated_at,
                ]);
            }

            $missingItems = DB::table('eve_item_types as item')
                ->join('eve_item_groups as groups', 'groups.group_id', '=', 'item.group_id')
                ->where('item.published', true)
                ->where('groups.category_id', $categoryRule->category_id)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('appraisal_payout_rules as existing')
                        ->whereColumn('existing.type_id', 'item.type_id');
                })->count();
            if ($missingItems > 0) {
                throw new RuntimeException("{$missingItems} published items in category {$categoryRule->category_id} still lack an individual payout rule.");
            }
        }

        DB::table('appraisal_payout_rules')->whereNull('type_id')->delete();
        if ($piRulesExist) {
            Schema::drop('appraisal_pi_buy_rules');
        }

        Schema::table('appraisal_payout_rules', function (Blueprint $table): void {
            $table->dropUnique('appraisal_payout_rules_category_id_unique');
            $table->dropUnique('appraisal_payout_rules_type_id_unique');
            $table->dropColumn(['category_id', 'category_name']);
            $table->unsignedBigInteger('type_id')->nullable(false)->change();
            $table->string('type_name', 255)->nullable(false)->change();
            $table->unique('type_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('appraisal_pi_buy_rules')) {
            Schema::create('appraisal_pi_buy_rules', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('type_id')->unique();
                $table->string('type_name', 255);
                $table->decimal('buy_percent', 5, 2);
                $table->timestamps();
                $table->index('type_name');
            });

            DB::table('appraisal_pi_buy_rules')->insertUsing(
                ['type_id', 'type_name', 'buy_percent', 'created_at', 'updated_at'],
                DB::table('appraisal_payout_rules as rules')
                    ->join('eve_item_types as item', 'item.type_id', '=', 'rules.type_id')
                    ->join('eve_item_groups as groups', 'groups.group_id', '=', 'item.group_id')
                    ->where('groups.category_id', 43)
                    ->whereIn('groups.group_id', [1042, 1034, 1040, 1041])
                    ->select('rules.type_id', 'rules.type_name', 'rules.payout_percent', 'rules.created_at', 'rules.updated_at')
            );
        }

        Schema::table('appraisal_payout_rules', function (Blueprint $table): void {
            $table->unsignedBigInteger('category_id')->nullable()->unique();
            $table->string('category_name', 120)->nullable();
            $table->unsignedBigInteger('type_id')->nullable()->change();
            $table->string('type_name', 255)->nullable()->change();
        });
    }
};
