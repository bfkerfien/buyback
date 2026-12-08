<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('worker_npc_price', function (Blueprint $table) {
            $table->unsignedBigInteger('type_id')->primary();
            $table->string('item_name', 255);
            $table->boolean('enabled')->default(true)->index();
            $table->timestamps();
        });

        // Remove any previously cached Jita price rows for these items. Their
        // only valid appraisal source is the dedicated NPC Price Worker.
        if (Schema::hasTable('market_price_current')) {
            \Illuminate\Support\Facades\DB::table('market_price_current')
                ->where('region_id', '10000002')
                ->whereBetween('type_id', [19400, 19422])
                ->where('source', 'like', 'esi-jita-4-4-depth-%')
                ->delete();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_npc_price');
    }
};
