<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->unsignedInteger('position')->primary();
            $table->boolean('active')->default(false);
            $table->text('message');
        });

        // Preserve the exact text and visibility currently configured in the
        // existing header_messages table, including any admin edits.
        if (Schema::hasTable('header_messages')) {
            $existing = DB::table('header_messages')
                ->orderBy('id')
                ->get(['id', 'message', 'live']);

            foreach ($existing as $banner) {
                DB::table('banners')->updateOrInsert(
                    ['position' => (int) $banner->id],
                    [
                        'active' => (bool) $banner->live,
                        'message' => $banner->message,
                    ]
                );
            }
        }

        // Fresh or unexpectedly empty installations still receive the three
        // messages that have been used by the site header.
        if (DB::table('banners')->count() === 0) {
            DB::table('banners')->insert([
                [
                    'position' => 1,
                    'active' => true,
                    'message' => 'BUYING PI AND EXPLORATION GEAR IN SLYCE SPACE — ALL SYSTEMS',
                ],
                [
                    'position' => 2,
                    'active' => true,
                    'message' => 'NOW ACCEPTING: Compressed Asteriod Ore / PI / Compressed Ice / Uncompressed Gas from any BRANCH system. Other items are a work in progress.',
                ],
                [
                    'position' => 3,
                    'active' => true,
                    'message' => 'EVALUATION MODE: SOME APPRAISALS MAY BE INCORRECT — WE WILL EMAIL YOU IF YOURS IS INCORRECT. SORRY FOR THE INCONVENIENCE.',
                ],
            ]);
        }

        // The new table is now the sole source of banner content and state.
        Schema::dropIfExists('header_messages');
    }

    public function down(): void
    {
        Schema::create('header_messages', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->boolean('live')->default(false)->index();
            $table->timestamps();
        });

        foreach (DB::table('banners')->orderBy('position')->get() as $banner) {
            DB::table('header_messages')->insert([
                'id' => $banner->position,
                'message' => $banner->message,
                'live' => $banner->active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::dropIfExists('banners');
    }
};
