<?php

namespace Tests\Unit\Services;

use App\Services\JitaMarketPriceRefresher;
use PHPUnit\Framework\TestCase;

final class JitaMarketPriceRefresherTest extends TestCase
{
    public function test_only_orders_over_90_days_are_classified_as_npc_orders(): void
    {
        self::assertFalse(JitaMarketPriceRefresher::isNpcMarketOrder(90));
        self::assertTrue(JitaMarketPriceRefresher::isNpcMarketOrder(91));
        self::assertTrue(JitaMarketPriceRefresher::isNpcMarketOrder(365));
    }

    public function test_uses_the_order_price_at_the_requested_cumulative_depth_not_an_average(): void
    {
        $orders = [
            ['price' => 300.0, 'volume_remain' => 10000],
            ['price' => 50000.0, 'volume_remain' => 100],
            ['price' => 350.0, 'volume_remain' => 9900],
        ];

        self::assertSame(300.0, JitaMarketPriceRefresher::buyPriceAtDepth($orders, 20000));
    }

    public function test_uses_the_order_that_exactly_completes_the_requested_depth(): void
    {
        $orders = [
            ['price' => 300.0, 'volume_remain' => 10000],
            ['price' => 350.0, 'volume_remain' => 9900],
            ['price' => 50000.0, 'volume_remain' => 100],
        ];

        self::assertSame(350.0, JitaMarketPriceRefresher::buyPriceAtDepth($orders, 10000));
    }

    public function test_returns_null_when_live_buy_volume_does_not_reach_the_configured_depth(): void
    {
        $orders = [
            ['price' => 50000.0, 'volume_remain' => 100],
            ['price' => 350.0, 'volume_remain' => 9900],
        ];

        self::assertNull(JitaMarketPriceRefresher::buyPriceAtDepth($orders, 20000));
    }

    public function test_ignores_invalid_orders_when_counting_depth(): void
    {
        $orders = [
            ['price' => 0.0, 'volume_remain' => 100000],
            ['price' => 500.0, 'volume_remain' => 0],
            ['price' => 420.0, 'volume_remain' => 5],
            ['price' => 410.0, 'volume_remain' => 5],
        ];

        self::assertSame(410.0, JitaMarketPriceRefresher::buyPriceAtDepth($orders, 10));
    }
}
