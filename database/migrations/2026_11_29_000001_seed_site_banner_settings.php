<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();
        $defaults = [
            'site_banner_serving_enabled' => '1',
            'site_banner_serving_message' => 'NOW SERVING: Branch - Tenal - Northern Deklein Any Station || Join our Discord for help or comments.',
            'site_banner_accepting_enabled' => '1',
            'site_banner_accepting_message' => 'ACCEPTING: Compressed Ore - Compressed Ice - Uncompressed Gas - PI Materials - Exploration Loot || NO UNCOMPRESSED ORE OR RAW MINERALS',
            'site_banner_evaluation_enabled' => '1',
            'site_banner_evaluation_message' => 'EVALUATION MODE: IF I CANCEL YOUR CONTRACT, WATCH FOR EVE MAIL. I VERIFY TO ENSURE THE EVALUATION IS FAIR TO YOU AND ACCURATE FOR ME.',
        ];

        foreach ($defaults as $key => $value) {
            DB::table('buyback_system_status')->insertOrIgnore([
                'status_key' => $key,
                'status_value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('buyback_system_status')->whereIn('status_key', [
            'site_banner_serving_enabled',
            'site_banner_serving_message',
            'site_banner_accepting_enabled',
            'site_banner_accepting_message',
            'site_banner_evaluation_enabled',
            'site_banner_evaluation_message',
        ])->delete();
    }
};
