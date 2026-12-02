<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Retire the courier runner feature and its internal reward ledger.
        // runner_jobs is dropped first because it references appraisal_quotes
        // and eve_characters. ledger_entries is independent of those tables.
        Schema::dropIfExists('runner_jobs');
        Schema::dropIfExists('ledger_entries');
    }

    public function down(): void
    {
        // Irreversible: the retired operational and reward records are deleted.
    }
};
