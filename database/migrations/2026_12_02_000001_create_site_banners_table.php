<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('site_banners', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->boolean('live')->default(false)->index();
            $table->timestamps();
        });

        $now = now();
        DB::table('site_banners')->insert([
            ['id' => 1, 'message' => 'BUYING PI AND EXPLORATION GEAR IN SLYCE SPACE — ALL SYSTEMS', 'live' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'message' => 'NOW ACCEPTING: Compressed Asteriod Ore / PI / Compressed Ice / Uncompressed Gas from any BRANCH system. Other items are a work in progress.', 'live' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'message' => 'EVALUATION MODE: SOME APPRAISALS MAY BE INCORRECT — WE WILL EMAIL YOU IF YOURS IS INCORRECT. SORRY FOR THE INCONVENIENCE.', 'live' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_banners');
    }
};
