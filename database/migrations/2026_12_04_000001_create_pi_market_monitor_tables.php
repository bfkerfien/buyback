<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pi_market_system_scans', function (Blueprint $table) {
            $table->id();
            $table->string('system_name', 32)->unique();
            $table->unsignedBigInteger('system_id')->nullable()->index();
            $table->unsignedBigInteger('region_id')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->boolean('structure_coverage_complete')->default(false);
            $table->unsignedInteger('order_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pi_market_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->primary();
            $table->unsignedBigInteger('type_id')->index();
            $table->string('item_name', 255);
            $table->unsignedBigInteger('system_id')->index();
            $table->string('system_name', 32)->index();
            $table->unsignedBigInteger('location_id')->index();
            $table->string('location_name', 255)->nullable();
            $table->string('location_type', 24)->default('npc_station');
            $table->boolean('is_buy_order')->index();
            $table->decimal('price', 20, 4);
            $table->unsignedBigInteger('volume_remain');
            $table->timestamp('issued_at')->nullable();
            $table->unsignedSmallInteger('duration')->nullable();
            $table->string('order_range', 32)->nullable();
            $table->unsignedInteger('min_volume')->nullable();
            $table->unsignedBigInteger('character_id')->nullable()->index();
            $table->boolean('is_own_order')->default(false);
            $table->timestamp('observed_at')->index();
            $table->timestamps();
            $table->index(['system_id', 'type_id', 'is_buy_order'], 'pi_market_system_type_side_idx');
        });

        Schema::create('pi_market_alert_states', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->primary();
            $table->unsignedBigInteger('character_id')->index();
            $table->unsignedBigInteger('type_id')->index();
            $table->unsignedBigInteger('system_id')->index();
            $table->decimal('own_price', 20, 4);
            $table->decimal('competing_price', 20, 4)->nullable();
            $table->timestamp('last_notified_at')->nullable();
            $table->boolean('is_outbid')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('pi_market_daily_reports', function (Blueprint $table) {
            $table->date('report_date')->primary();
            $table->timestamp('sent_at');
            $table->unsignedInteger('missing_pair_count')->default(0);
            $table->timestamps();
        });

        foreach (['BKG-Q2', 'AH-B84', '3T7-M8'] as $system) {
            DB::table('pi_market_system_scans')->insertOrIgnore([
                'system_name' => $system,
                'status' => 'pending',
                'structure_coverage_complete' => false,
                'order_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pi_market_daily_reports');
        Schema::dropIfExists('pi_market_alert_states');
        Schema::dropIfExists('pi_market_orders');
        Schema::dropIfExists('pi_market_system_scans');
    }
};
