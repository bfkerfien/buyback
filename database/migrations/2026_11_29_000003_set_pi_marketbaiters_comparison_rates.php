<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $rates = [
            88 => [
                'Industrial Fibers', 'Oxidizing Compound', 'Oxygen', 'Plasmoids',
                'Precious Metals', 'Proteins', 'Reactive Metals', 'Silicon',
                'Toxic Metals', 'Water',
            ],
            92 => [
                'Neocoms', 'Nuclear Reactors', 'Planetary Vehicles', 'Robotics',
                'Smartfab Units', 'Supercomputers', 'Synthetic Synapses',
                'Transcranial Microcontrollers', 'Ukomi Superconductors', 'Vaccines',
            ],
            93 => [
                'Livestock', 'Mechanical Parts', 'Microfiber Shielding', 'Miniature Electronics',
                'Nanites', 'Oxides', 'Polyaramids', 'Polytextiles', 'Rocket Fuel',
                'Silicate Glass', 'Superconductors', 'Supertensile Plastics', 'Synthetic Oil',
                'Test Cultures', 'Transmitter', 'Viral Agent', 'Water-Cooled CPU',
            ],
            94 => [
                'Integrity Response Drones', 'Nano-Factory', 'Organic Mortar Applicators',
                'Recursive Computing Module', 'Self-Harmonizing Power Core', 'Sterile Conduits',
                'Wetware Mainframe',
            ],
        ];
        $names = collect($rates)->flatten()->all();
        $present = DB::table('appraisal_pi_buy_rules')->whereIn('type_name', $names)->count();
        if ($present !== count($names)) {
            throw new RuntimeException('Could not find every requested PI item in appraisal_pi_buy_rules; no PI rates were changed.');
        }

        foreach ($rates as $percent => $items) {
            DB::table('appraisal_pi_buy_rules')->whereIn('type_name', $items)->update([
                'buy_percent' => number_format((float) $percent, 2, '.', ''),
                'updated_at' => now(),
            ]);

            DB::table('appraisal_payout_rules')->whereNotNull('type_id')->whereIn('type_name', $items)->update([
                'payout_percent' => number_format((float) $percent, 2, '.', ''),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // These are live buyback settings; rolling back application code should not
        // silently restore older rates after administrators may have edited them.
    }
};
