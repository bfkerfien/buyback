<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pi_lucrativity_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedSmallInteger('product_count')->default(0);
            $table->unsignedSmallInteger('processed_count')->default(0);
            $table->unsignedSmallInteger('error_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pi_lucrativity_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('pi_lucrativity_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('type_id');
            $table->string('type_name', 255);
            $table->decimal('buy_price', 20, 4)->nullable();
            $table->unsignedBigInteger('buy_volume')->default(0);
            $table->decimal('sell_price', 20, 4)->nullable();
            $table->unsignedBigInteger('sell_volume')->default(0);
            $table->unsignedBigInteger('daily_volume')->nullable();
            $table->date('daily_volume_date')->nullable();
            $table->timestamp('observed_at');
            $table->timestamps();

            $table->unique(['run_id', 'type_id'], 'pi_lucrativity_run_type_unique');
            $table->index(['type_id', 'run_id'], 'pi_lucrativity_type_run_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pi_lucrativity_snapshots');
        Schema::dropIfExists('pi_lucrativity_runs');
    }
};
