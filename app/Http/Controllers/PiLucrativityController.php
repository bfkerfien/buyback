<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshPiLucrativity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PiLucrativityController extends Controller
{
    public function index(): View
    {
        $latestRun = DB::table('pi_lucrativity_runs')->orderByDesc('id')->first();
        $latestCompletedRunId = DB::table('pi_lucrativity_runs')
            ->whereIn('status', ['completed', 'completed_with_errors'])
            ->orderByDesc('id')
            ->value('id');

        return view('admin.pi-lucrativity', [
            'rows' => $this->rows($latestCompletedRunId ? (int) $latestCompletedRunId : null),
            'latestRun' => $latestRun,
            'latestCompletedRun' => $latestCompletedRunId
                ? DB::table('pi_lucrativity_runs')->where('id', $latestCompletedRunId)->first()
                : null,
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $productCount = $this->p1Types()->count();
        if ($productCount === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'No published P1 commodities are available. Import the EVE item catalog first.',
            ], 422);
        }

        $now = now();
        $runId = (int) DB::table('pi_lucrativity_runs')->insertGetId([
            'requested_by' => $request->user()->id,
            'status' => 'queued',
            'product_count' => $productCount,
            'requested_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            RefreshPiLucrativity::dispatch($runId)->onQueue('worker_4');
        } catch (\Throwable $exception) {
            DB::table('pi_lucrativity_runs')->where('id', $runId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 4000),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Worker 4 could not accept the refresh. Check that the worker is running, then retry.',
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $runId,
            'status' => 'queued',
            'message' => "Worker 4 queued market lookups for {$productCount} P1 commodities.",
        ], 202);
    }

    public function status(int $runId): JsonResponse
    {
        $run = DB::table('pi_lucrativity_runs')->where('id', $runId)->first();
        abort_unless($run, 404);

        return response()->json([
            'ok' => true,
            'run' => [
                'id' => (int) $run->id,
                'status' => $run->status,
                'product_count' => (int) $run->product_count,
                'processed_count' => (int) $run->processed_count,
                'error_count' => (int) $run->error_count,
                'error_message' => $run->error_message,
                'requested_at' => $run->requested_at,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
            ],
            'rows' => $this->rows($runId),
        ]);
    }

    private function p1Types()
    {
        return DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->orderBy('type.type_name')
            ->get(['type.type_id', 'type.type_name']);
    }

    private function rows(?int $runId): array
    {
        $rows = DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->leftJoin('pi_lucrativity_snapshots as snapshot', function ($join) use ($runId) {
                $join->on('snapshot.type_id', '=', 'type.type_id');
                if ($runId !== null) {
                    $join->where('snapshot.run_id', '=', $runId);
                } else {
                    $join->whereRaw('1 = 0');
                }
            })
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->orderByRaw('CASE WHEN snapshot.buy_price IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('snapshot.buy_price')
            ->orderBy('type.type_name')
            ->get([
                'type.type_id',
                'type.type_name',
                'snapshot.buy_price',
                'snapshot.buy_volume',
                'snapshot.sell_price',
                'snapshot.sell_volume',
                'snapshot.daily_volume',
                'snapshot.daily_volume_date',
                'snapshot.observed_at',
            ]);

        return $rows->map(fn ($row) => [
            'type_id' => (int) $row->type_id,
            'name' => $row->type_name,
            'buy_price' => $row->buy_price !== null ? (float) $row->buy_price : null,
            'buy_volume' => $row->buy_volume !== null ? (int) $row->buy_volume : null,
            'sell_price' => $row->sell_price !== null ? (float) $row->sell_price : null,
            'sell_volume' => $row->sell_volume !== null ? (int) $row->sell_volume : null,
            'daily_volume' => $row->daily_volume !== null ? (int) $row->daily_volume : null,
            'daily_volume_date' => $row->daily_volume_date,
            'observed_at' => $row->observed_at,
        ])->all();
    }
}
