<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('appraisal_pi_buy_rules');
    }

    public function down(): void
    {
        // The legacy PI-only table is intentionally not recreated. All item
        // payout percentages now live in appraisal_payout_rules.
    }
};
