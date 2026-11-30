<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('appraisal_payout_rules')) {
            throw new RuntimeException('The appraisal_payout_rules table must exist before item payout rules can be merged.');
        }

        Schema::table('appraisal_payout_rules', function (Blueprint $table): void {
            $table->dropUnique('appraisal_payout_rules_category_id_unique');
            $table->unsignedBigInteger('category_id')->nullable()->change();
            $table->string('category_name', 120)->nullable()->change();
            $table->unsignedBigInteger('type_id')->nullable()->unique();
            $table->string('type_name', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unique('category_id');
        });

        if (Schema::hasTable('appraisal_item_payout_rules')) {
            $sourceCount = DB::table('appraisal_item_payout_rules')->count();

            DB::table('appraisal_payout_rules')->insertUsing(
                ['type_id', 'type_name', 'payout_percent', 'updated_by', 'created_at', 'updated_at'],
                DB::table('appraisal_item_payout_rules')->select(
                    'type_id', 'type_name', 'payout_percent', 'updated_by', 'created_at', 'updated_at'
                )
            );

            $mergedCount = DB::table('appraisal_payout_rules')->whereNotNull('type_id')->count();
            if ($mergedCount !== $sourceCount) {
                throw new RuntimeException("Expected {$sourceCount} item payout rules after migration; found {$mergedCount}.");
            }

            Schema::drop('appraisal_item_payout_rules');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('appraisal_payout_rules')) {
            return;
        }

        if (!Schema::hasTable('appraisal_item_payout_rules')) {
            Schema::create('appraisal_item_payout_rules', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('type_id')->unique();
                $table->string('type_name', 255);
                $table->decimal('payout_percent', 5, 2);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->index('type_name');
            });
        }

        DB::table('appraisal_item_payout_rules')->insertUsing(
            ['id', 'type_id', 'type_name', 'payout_percent', 'updated_by', 'created_at', 'updated_at'],
            DB::table('appraisal_payout_rules')->whereNotNull('type_id')->select(
                'id', 'type_id', 'type_name', 'payout_percent', 'updated_by', 'created_at', 'updated_at'
            )
        );
        DB::table('appraisal_payout_rules')->whereNotNull('type_id')->delete();

        Schema::table('appraisal_payout_rules', function (Blueprint $table): void {
            $table->dropUnique('appraisal_payout_rules_type_id_unique');
            $table->dropUnique('appraisal_payout_rules_category_id_unique');
            $table->dropColumn(['type_id', 'type_name', 'updated_by']);
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
            $table->string('category_name', 120)->nullable(false)->change();
            $table->unique('category_id');
        });
    }
};
