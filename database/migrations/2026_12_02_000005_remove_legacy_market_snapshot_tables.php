<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('market_order_book_snapshots');
        Schema::dropIfExists('market_price_watchlist');

        if (Schema::hasColumn('market_price_current', 'buy_snapshot_id')) {
            Schema::table('market_price_current', function (Blueprint $table) {
                $table->dropIndex('market_price_current_buy_lookup_idx');
                $table->dropColumn(['buy_snapshot_id', 'sell_snapshot_id']);
            });
        }

        // Historical snapshots are intentionally discarded. The application
        // now retains only the latest buy/sell observations in market_price_current.
        Schema::dropIfExists('market_price_snapshots');
    }

    public function down(): void
    {
        // Recreate empty legacy tables for rollback compatibility. Historical
        // rows removed by up() cannot be reconstructed from current prices.
        Schema::create('market_price_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('type_id')->index();
            $table->string('region_id', 32)->default('10000002');
            $table->string('source', 64);
            $table->decimal('buy_price', 20, 4)->nullable();
            $table->decimal('sell_price', 20, 4)->nullable();
            $table->timestamp('observed_at')->index();
            $table->timestamps();
            $table->index(['type_id', 'region_id', 'observed_at']);
            $table->index(
                ['region_id', 'type_id', 'id', 'buy_price'],
                'market_price_latest_buy_lookup_idx'
            );
        });

        Schema::create('market_order_book_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('type_id')->index();
            $table->string('region_id', 32)->default('10000002');
            $table->unsignedBigInteger('location_id')->index();
            $table->boolean('is_buy_order')->default(true);
            $table->decimal('price', 20, 4);
            $table->unsignedBigInteger('volume_remain');
            $table->timestamp('observed_at')->index();
            $table->timestamps();
            $table->index(['type_id', 'region_id', 'is_buy_order', 'observed_at'], 'market_depth_lookup_idx');
        });

        Schema::create('market_price_watchlist', function (Blueprint $table) {
            $table->id();
            $table->string('region_id', 32);
            $table->unsignedBigInteger('type_id');
            $table->timestamp('added_at');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['region_id', 'type_id'], 'market_price_watchlist_region_type_unique');
            $table->index(['region_id', 'last_checked_at'], 'market_price_watchlist_checked_idx');
        });

        if (Schema::hasTable('market_price_current') && !Schema::hasColumn('market_price_current', 'buy_snapshot_id')) {
            Schema::table('market_price_current', function (Blueprint $table) {
                $table->unsignedBigInteger('buy_snapshot_id')->nullable()->after('sell_observed_at');
                $table->unsignedBigInteger('sell_snapshot_id')->nullable()->after('buy_snapshot_id');
                $table->index(['region_id', 'type_id', 'buy_snapshot_id'], 'market_price_current_buy_lookup_idx');
            });
        }
    }
};
