<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('webhook_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->text('webhook_url')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('webhook_settings')->insert([
            [
                'name' => 'appraisals',
                'webhook_url' => null,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'contracts',
                'webhook_url' => null,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'pi_market',
                'webhook_url' => null,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_settings');
    }
};
