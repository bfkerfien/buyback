<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class RefreshPiLucrativity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(public int $runId)
    {
        $this->onQueue('worker_4');
    }

    public function handle(): void
    {
        DB::table('pi_lucrativity_runs')->where('id', $this->runId)->update([
            'status' => 'running',
            'started_at' => now(),
            'updated_at' => now(),
        ]);

        $products = DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->orderBy('type.type_name')
            ->get(['type.type_id', 'type.type_name']);

        if ($products->isEmpty()) {
            $this->finish('failed', ['No published P1 commodities were found in the imported item catalog.']);
            return;
        }

        DB::table('pi_lucrativity_runs')->where('id', $this->runId)->update([
            'product_count' => $products->count(),
            'updated_at' => now(),
        ]);

        $errors = [];
        $regionId = (int) config('buyback.region_id', 10000002);

        foreach ($products as $product) {
            $typeId = (int) $product->type_id;
            $book = null;
            $daily = null;

            try {
                $book = $this->fetchJitaOrderBook($regionId, $typeId);
            } catch (Throwable $exception) {
                $errors[] = $product->type_name . ' order book: ' . $exception->getMessage();
            }

            try {
                $daily = $this->fetchLatestDailyVolume($regionId, $typeId);
            } catch (Throwable $exception) {
                $errors[] = $product->type_name . ' market history: ' . $exception->getMessage();
            }

            $now = now();
            DB::table('pi_lucrativity_snapshots')->updateOrInsert(
                ['run_id' => $this->runId, 'type_id' => $typeId],
                [
                    'type_name' => $product->type_name,
                    'buy_price' => $book['buy_price'] ?? null,
                    'buy_volume' => $book['buy_volume'] ?? 0,
                    'sell_price' => $book['sell_price'] ?? null,
                    'sell_volume' => $book['sell_volume'] ?? 0,
                    'daily_volume' => $daily['volume'] ?? null,
                    'daily_volume_date' => $daily['date'] ?? null,
                    'observed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            DB::table('pi_lucrativity_runs')->where('id', $this->runId)->update([
                'processed_count' => DB::raw('processed_count + 1'),
                'error_count' => count($errors),
                'error_message' => $errors
                    ? mb_substr(implode("\n", array_slice($errors, 0, 15)), 0, 4000)
                    : null,
                'updated_at' => now(),
            ]);
        }

        $this->finish($errors ? 'completed_with_errors' : 'completed', $errors);
    }

    public function failed(Throwable $exception): void
    {
        DB::table('pi_lucrativity_runs')->where('id', $this->runId)->update([
            'status' => 'failed',
            'error_message' => mb_substr($exception->getMessage(), 0, 4000),
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function fetchJitaOrderBook(int $regionId, int $typeId): array
    {
        $stationId = (int) config('buyback.jita_station_id', 60003760);
        $client = $this->esiClient();
        $pageCount = 1;
        $orders = [];

        for ($page = 1; $page <= $pageCount; $page++) {
            $response = $client->get("https://esi.evetech.net/latest/markets/{$regionId}/orders/", [
                'order_type' => 'all',
                'type_id' => $typeId,
                'page' => $page,
            ])->throw();
            $pageCount = min(1000, max(1, (int) $response->header('X-Pages', 1)));

            foreach ($response->json() as $order) {
                if ((int) ($order['location_id'] ?? 0) !== $stationId) {
                    continue;
                }

                $price = (float) ($order['price'] ?? 0);
                $volume = max(0, (int) ($order['volume_remain'] ?? 0));
                if ($price <= 0 || $volume === 0) {
                    continue;
                }

                $orders[] = [
                    'is_buy_order' => (bool) ($order['is_buy_order'] ?? false),
                    'price' => $price,
                    'volume_remain' => $volume,
                ];
            }

            usleep(100000);
        }

        $buyOrders = array_values(array_filter($orders, fn (array $order) => $order['is_buy_order']));
        $sellOrders = array_values(array_filter($orders, fn (array $order) => !$order['is_buy_order']));

        return [
            'buy_price' => $buyOrders ? max(array_column($buyOrders, 'price')) : null,
            'buy_volume' => array_sum(array_column($buyOrders, 'volume_remain')),
            'sell_price' => $sellOrders ? min(array_column($sellOrders, 'price')) : null,
            'sell_volume' => array_sum(array_column($sellOrders, 'volume_remain')),
        ];
    }

    private function fetchLatestDailyVolume(int $regionId, int $typeId): ?array
    {
        $response = $this->esiClient()
            ->get("https://esi.evetech.net/latest/markets/{$regionId}/history/", ['type_id' => $typeId])
            ->throw();
        $history = $response->json();
        if (!is_array($history) || !$history) {
            return null;
        }

        $latest = collect($history)->sortByDesc('date')->first();
        if (!$latest || !isset($latest['date'])) {
            return null;
        }

        return [
            'date' => $latest['date'],
            'volume' => max(0, (int) ($latest['volume'] ?? 0)),
        ];
    }

    private function esiClient(): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(15)->retry(2, 300);
    }

    private function finish(string $status, array $errors): void
    {
        DB::table('pi_lucrativity_runs')->where('id', $this->runId)->update([
            'status' => $status,
            'error_count' => count($errors),
            'error_message' => $errors
                ? mb_substr(implode("\n", array_slice($errors, 0, 15)), 0, 4000)
                : null,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
