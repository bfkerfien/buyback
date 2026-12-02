<?php

namespace App\\Services;

use Illuminate\\Support\\Collection;
use Illuminate\\Support\\Facades\\DB;

final class LatestMarketPrices
{
    /**
     * Return the newest usable buy and sell prices for each requested type.
     * Prices are served directly from market_price_current.
     *
     * @param array<int, int|string> $typeIds
     * @return Collection<int, object>
     */
    public function forTypes(array $typeIds, string $regionId, ?string $source = null): Collection
    {
        $typeIds = array_values(array_unique(array_filter(array_map('intval', $typeIds), fn (int $id) => $id > 0)));
        if (!$typeIds) {
            return collect();
        }

        $rows = DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->whereIn('type_id', $typeIds)
            ->when($source !== null, fn ($query) => $query->where('source', $source))
            ->get([
                'type_id', 'source', 'buy_price', 'sell_price',
                'buy_observed_at', 'sell_observed_at',
            ]);

        return $this->mergeSides($rows);
    }

    /** @param Collection<int, object> $rows */
    private function mergeSides(Collection $rows): Collection
    {
        $prices = [];
        foreach ($rows as $row) {
            $typeId = (int) $row->type_id;
            $prices[$typeId] ??= (object) [
                'type_id' => $typeId,
                'buy_price' => null,
                'sell_price' => null,
                'buy_observed_at' => null,
                'sell_observed_at' => null,
                'observed_at' => null,
            ];
            $price = $prices[$typeId];

            if ($row->buy_price !== null && (
                $price->buy_observed_at === null
                || strcmp((string) $row->buy_observed_at, (string) $price->buy_observed_at) > 0
            )) {
                $price->buy_price = (float) $row->buy_price;
                $price->buy_observed_at = $row->buy_observed_at;
            }

            if ($row->sell_price !== null && (
                $price->sell_observed_at === null
                || strcmp((string) $row->sell_observed_at, (string) $price->sell_observed_at) > 0
            )) {
                $price->sell_price = (float) $row->sell_price;
                $price->sell_observed_at = $row->sell_observed_at;
            }

            $buyAt = (string) ($price->buy_observed_at ?? '');
            $sellAt = (string) ($price->sell_observed_at ?? '');
            $price->observed_at = strcmp($buyAt, $sellAt) >= 0
                ? ($price->buy_observed_at ?? null)
                : ($price->sell_observed_at ?? null);
        }

        return collect($prices);
    }
}
