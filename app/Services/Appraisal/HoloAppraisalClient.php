<?php

namespace App\Services\Appraisal;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class HoloAppraisalClient
{
    private const PICKUP_LOCATION_IDS = [
        '4-HWWF' => 1,
        '3T7-M8' => 2,
        'DBT-GB' => 3,
        'X47L-Q' => 4,
        'BKG-Q2' => 5,
    ];

    public function appraise(string $inventory, string $pickup = 'BKG-Q2'): array
    {
        if (!isset(self::PICKUP_LOCATION_IDS[$pickup])) {
            throw ValidationException::withMessages(['inventory' => 'The configured Holo pickup location is invalid.']);
        }

        $client = Http::withOptions([
            'cookies' => new CookieJar(),
            'allow_redirects' => true,
        ])->withHeaders([
            'User-Agent' => 'EveBuyback Appraisal Comparator',
        ])->accept('text/html')->timeout(35);

        try {
            $page = $client->get('https://evebb.eu/');
            if (!$page->successful()
                || !preg_match('/name="form\[_token\]"\s+value="([^"]+)"/i', $page->body(), $matches)) {
                throw new \RuntimeException('Holo appraisal form did not provide its session token.');
            }

            $response = $client->asForm()->post('https://evebb.eu/', [
                'form' => [
                    'location_id' => (string) self::PICKUP_LOCATION_IDS[$pickup],
                    'appraisal' => $inventory,
                    '_token' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'save' => '',
                ],
            ]);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'inventory' => 'Could not submit this inventory to evebb.eu. Try again later.',
            ]);
        }

        if (!$response->successful()) {
            throw ValidationException::withMessages([
                'inventory' => 'evebb.eu did not return an appraisal. Try again later.',
            ]);
        }

        $items = $this->parseResult($response->body());
        if (!$items) {
            throw ValidationException::withMessages([
                'inventory' => 'evebb.eu returned no readable appraisal rows for this inventory.',
            ]);
        }

        return $items;
    }

    private function parseResult(string $html): array
    {
        $items = [];
        if (!preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $rows)) {
            return [];
        }

        foreach ($rows[1] as $row) {
            if (!preg_match('/<th\b[^>]*>(.*?)<\/th>/is', $row, $heading)
                || !preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $row, $cells)
                || count($cells[1]) < 1) {
                continue;
            }

            if (!preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $heading[1], $paragraphs)) {
                continue;
            }

            $name = $this->plainText($paragraphs[1][0] ?? '');
            $quantityText = $this->plainText($paragraphs[1][1] ?? '');
            if ($name === '' || !preg_match('/^[0-9][0-9,]*$/', $quantityText)) {
                continue;
            }

            $quantity = (int) str_replace(',', '', $quantityText);
            if ($quantity < 1) {
                continue;
            }

            $priceText = $this->plainText($cells[1][0]);
            if (!preg_match('/([0-9][0-9,]*(?:\.[0-9]+)?)\s*ISK/i', $priceText, $match)) {
                continue;
            }
            $total = (float) str_replace(',', '', $match[1]);
            $items[] = [
                'name' => $name,
                'quantity' => $quantity,
                'total_payout' => $total,
                'unit_payout' => $total / $quantity,
            ];
        }

        return $this->mergeItems($items);
    }

    private function mergeItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $key = mb_strtolower(preg_replace('/\s+/', ' ', trim($item['name'])));
            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'name' => $item['name'],
                    'quantity' => 0,
                    'total_payout' => 0.0,
                ];
            }
            $merged[$key]['quantity'] += (int) $item['quantity'];
            $merged[$key]['total_payout'] += (float) $item['total_payout'];
        }

        foreach ($merged as &$item) {
            $item['unit_payout'] = $item['quantity'] > 0
                ? $item['total_payout'] / $item['quantity'] : null;
        }
        unset($item);

        return array_values($merged);
    }

    private function plainText(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
