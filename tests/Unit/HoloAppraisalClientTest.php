<?php

namespace Tests\Unit;

use App\Services\Appraisal\HoloAppraisalClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HoloAppraisalClientTest extends TestCase
{
    public function test_it_submits_inventory_to_holo_using_the_default_bkg_pickup_and_parses_its_quote(): void
    {
        Http::fakeSequence('https://evebb.eu/*')
            ->push('<input name="form[_token]" value="test-token">')
            ->push('<table><tr><th><p>Dense Veldspar</p><p>2</p></th><td>100.00 ISK</td><td>Jita</td></tr></table>');

        $items = app(HoloAppraisalClient::class)->appraise("Dense Veldspar\t2");

        $this->assertSame([
            [
                'name' => 'Dense Veldspar',
                'quantity' => 2,
                'total_payout' => 100.0,
                'unit_payout' => 50.0,
            ],
        ], $items);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || $request->url() !== 'https://evebb.eu/') {
                return false;
            }

            $form = $request->data()['form'] ?? [];
            return ($form['location_id'] ?? null) === '5'
                && ($form['appraisal'] ?? null) === "Dense Veldspar\t2"
                && ($form['_token'] ?? null) === 'test-token';
        });
    }

    public function test_it_rejects_holo_responses_without_readable_appraisal_rows(): void
    {
        Http::fakeSequence('https://evebb.eu/*')
            ->push('<input name="form[_token]" value="test-token">')
            ->push('<html><body>No appraisal rows</body></html>');

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(HoloAppraisalClient::class)->appraise("Dense Veldspar\t2");
    }
}
