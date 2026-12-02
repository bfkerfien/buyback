<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneMarketPriceDepths extends Command
{
    protected $signature = 'buyback:prune-market-price-depths {--apply : Delete obsolete un-depthed and non-configured depth rows}';

    protected $description = 'Remove obsolete Jita price rows while keeping the configured depth for each item.';

    public function handle(): int
    {
        $regionId = (string) config('buyback.region_id', '10000002');
        $depths = DB::table('market_order_depth')->pluck('buy_depth', 'type_id');
        $oreTypeIds = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('g.category_id', 25)
            ->pluck('t.type_id')->map(fn ($id) => (int) $id)->flip();
        $rows = DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->where(function ($query): void {
                $query->where('source', 'esi-jita-4-4')
                    ->orWhere('source', 'like', 'esi-jita-4-4-depth-%')
                    ->orWhereIn('type_id', function ($subquery): void {
                        $subquery->select('t.type_id')
                            ->from('eve_item_types as t')
                            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
                            ->where('g.category_id', 25);
                    });
            })
            ->get(['id', 'type_id', 'source']);

        $obsoleteIds = [];
        foreach ($rows as $row) {
            if ($oreTypeIds->has((int) $row->type_id) && $row->source !== 'worker-ore-refined-value') {
                $obsoleteIds[] = (int) $row->id;
                continue;
            }
            if ($row->source === 'worker-ore-refined-value') {
                continue;
            }
            $configuredDepth = max(1, (int) $depths->get((int) $row->type_id, 2000));
            $currentSource = 'esi-jita-4-4-depth-' . $configuredDepth;
            if ($row->source !== $currentSource) {
                $obsoleteIds[] = (int) $row->id;
            }
        }

        if (!$obsoleteIds) {
            $this->info('No obsolete Jita price rows found for region ' . $regionId . '.');
            return self::SUCCESS;
        }

        if (!$this->option('apply')) {
            $this->warn(count($obsoleteIds) . ' obsolete Jita price rows found for region ' . $regionId . '.');
            $this->line('Dry run only. Rerun with --apply to delete these rows.');
            return self::SUCCESS;
        }

        $deleted = 0;
        foreach (array_chunk($obsoleteIds, 500) as $chunk) {
            $deleted += DB::table('market_price_current')->whereIn('id', $chunk)->delete();
        }

        $this->info('Deleted ' . $deleted . ' obsolete Jita price rows for region ' . $regionId . '.');
        return self::SUCCESS;
    }
}
