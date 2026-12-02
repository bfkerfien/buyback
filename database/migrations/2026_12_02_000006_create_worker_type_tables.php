<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['worker_general', 'worker_pi', 'worker_ore'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('type_id')->primary();
                $table->string('item_name', 255);
                $table->boolean('enabled')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_ore');
        Schema::dropIfExists('worker_pi');
        Schema::dropIfExists('worker_general');
    }
};
