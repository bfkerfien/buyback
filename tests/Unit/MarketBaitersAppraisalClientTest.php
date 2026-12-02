<?php

namespace Tests\Unit;

use App\Services\Appraisal\MarketBaitersAppraisalClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketBaitersAppraisalClientTest extends TestCase
{
    public function test_it_submits_the_inventory_at_bkg_and_parses_per_unit_payouts(): void
    {
        Http::fake([
            'https://marketbaiters.com/api/v1/appraise' => Http::response([
                'items' => [
                    ['name' => 'Dense Veldspar', 'type_id' => 1230, 'quantity' => 2, 'payout' => 100.0],
                ],
            ]),
        ]);

        $items = app(MarketBaitersAppraisalClient::class)->appraise("Dense Veldspar\t2");

        $this->assertSame([
            [
                'name' => 'Dense Veldspar',
                'type_id' => 1230,
                'quantity' => 2,
                'total_payout' => 100.0,
                'unit_payout' => 50.0,
            ],
        ], $items);

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://marketbaiters.com/api/v1/appraise'
                && $request->data() === [
                    'raw_input' => "Dense Veldspar\t2",
                    'price_type' => 'buy',
                    'pickup_system' => 'BKG-Q2',
                    'language' => 'en',
                ];
        });
    }

    public function test_it_combines_duplicate_rows_by_item_name(): void
    {
        Http::fake([
            'https://marketbaiters.com/api/v1/appraise' => Http::response([
                'items' => [
                    ['name' => 'Dense Veldspar', 'type_id' => 1230, 'quantity' => 2, 'payout' => 100.0],
                    ['name' => ' dense   veldspar ', 'type_id' => 1230, 'quantity' => 3, 'payout' => 180.0],
                ],
            ]),
        ]);

        $items = app(MarketBaitersAppraisalClient::class)->appraise("Dense Veldspar\t5");

        $this->assertCount(1, $items);
        $this->assertSame(5, $items[0]['quantity']);
        $this->assertSame(280.0, $items[0]['total_payout']);
        $this->assertSame(56.0, $items[0]['unit_payout']);
    }
}
