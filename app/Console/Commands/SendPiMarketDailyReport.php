<?php

namespace App\Console\Commands;

use App\Services\DiscordWebhookSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendPiMarketDailyReport extends Command
{
    protected $signature = 'buyback:send-pi-market-daily-report';
    protected $description = 'Send the daily Discord report for PI item/system pairs without active buy orders.';

    public function handle(): int
    {
        $date = now('UTC')->toDateString();
        if (DB::table('pi_market_daily_reports')->where('report_date', $date)->exists()) {
            $this->info('The PI market daily report has already been sent for today (UTC).');
            return self::SUCCESS;
        }

        $systems = DB::table('pi_market_system_scans')->orderBy('system_name')->get();
        if ($systems->isEmpty()) {
            $this->error('No PI market systems are configured. Run the PI market migration first.');
            return self::FAILURE;
        }
        $staleBefore = now('UTC')->subMinutes(20);
        $missing = [];
        $unavailable = [];

        foreach ($systems as $system) {
            $fresh = $system->status === 'complete'
                && $system->last_success_at
                && \Illuminate\Support\Carbon::parse($system->last_success_at)->greaterThanOrEqualTo($staleBefore);
            if (!$fresh || !$system->structure_coverage_complete) {
                $unavailable[] = $system->system_name . ': ' . ($system->error_message ?: 'scan stale or incomplete');
                continue;
            }

            $items = DB::table('worker_pi as watch')
                ->join('eve_item_types as type', 'type.type_id', '=', 'watch.type_id')
                ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
                ->where('watch.enabled', true)
                ->where('type.published', true)
                ->where('item_group.category_id', 43)
                ->where(function ($query) {
                    $query->where('item_group.group_name', 'like', '%Basic Commodit%')
                        ->orWhere('item_group.group_name', 'like', '%Refined Commodit%')
                        ->orWhere('item_group.group_name', 'like', '%Specialized Commodit%')
                        ->orWhere('item_group.group_name', 'like', '%Advanced Commodit%');
                })
                ->orderBy('type.type_name')
                ->get(['watch.type_id', 'type.type_name as item_name']);
            if ($items->isEmpty()) {
                $unavailable[] = $system->system_name . ': worker_pi contains no P1-P4 commodities';
                continue;
            }
            foreach ($items as $item) {
                $hasBuy = DB::table('pi_market_orders')
                    ->where('system_id', $system->system_id)
                    ->where('type_id', $item->type_id)
                    ->where('is_buy_order', true)
                    ->where('volume_remain', '>', 0)
                    ->exists();
                if (!$hasBuy) {
                    $missing[] = $item->item_name . ' — ' . $system->system_name;
                }
            }
        }

        $webhook = (string) (app(DiscordWebhookSettings::class)->url('pi_market'));
        if ($webhook === '') {
            $this->error('The pi_market webhook is not enabled in webhook_settings; no daily report was sent.');
            return self::FAILURE;
        }

        $lines = $missing
            ? array_map(fn (string $line) => '• ' . $line, $missing)
            : ($unavailable
                ? ['No missing-order determination was made for systems with incomplete or stale market coverage.']
                : ['All monitored PI item/system pairs have at least one active buy order in NPC markets or structures visible to the linked characters.']);
        $chunks = array_chunk($lines, 45);
        $embeds = [];
        foreach ($chunks as $index => $chunk) {
            $embeds[] = [
                'title' => $index === 0 ? 'Daily PI buy-order coverage' : 'Daily PI buy-order coverage (continued)',
                'description' => mb_substr(implode("\n", $chunk), 0, 4000),
                'color' => $missing ? 16098851 : 5763719,
            ];
        }
        if ($unavailable) {
            $embeds[] = [
                'title' => 'Market coverage unavailable',
                'description' => 'No missing-order claims were made for these systems because a fresh complete NPC/structure scan was unavailable: ' . implode(', ', $unavailable),
                'color' => 15158332,
            ];
        }

        $response = Http::asJson()->withoutRedirecting()->timeout(15)->post($webhook, [
            'content' => 'Daily PI market report — ' . $date . ' UTC',
            'allowed_mentions' => ['parse' => []],
            'embeds' => $embeds,
        ]);
        if (!$response->successful()) {
            throw new RuntimeException('Discord rejected the PI market daily report with HTTP ' . $response->status() . '.');
        }

        DB::table('pi_market_daily_reports')->insert([
            'report_date' => $date,
            'sent_at' => now('UTC'),
            'missing_pair_count' => count($missing),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->info('Sent daily PI market report: ' . count($missing) . ' missing buy-order pairs; ' . count($unavailable) . ' systems unavailable.');

        return self::SUCCESS;
    }
}
