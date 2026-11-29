<?php

namespace App\Http\Controllers;

use App\Services\Eve\ExcludedMissionOre;
use App\Services\Appraisal\InventoryParser;
use App\Services\Appraisal\AppraisalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class AppraisalComparisonController extends Controller
{
    public function manifests(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $compressedOres = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)->where('g.category_name', 'Asteroid')
            ->where('t.type_name', 'like', 'Compressed %')
            ->orderBy('t.type_name')->get(['t.type_id', 't.type_name'])
            ->reject(fn ($type) => ExcludedMissionOre::isExcluded($type->type_name, (int) $type->type_id)
                || str_contains(mb_strtolower($type->type_name), 'kangite'));

        $compressedIce = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)->where('t.type_name', 'like', 'Compressed %')
            ->where(function ($query) {
                $query->where('g.group_name', 'like', '%ice%')
                    ->orWhere('g.category_name', 'like', '%ice%');
            })->orderBy('t.type_name')->get(['t.type_id', 't.type_name']);

        $pi = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)->where('g.category_id', 43)
            ->orderBy('t.type_name')->get(['t.type_id', 't.type_name']);

        $exploration = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('t.published', true)
            ->where(function ($query) {
                $query->where('g.group_name', 'like', '%salvage%')
                    ->orWhere('g.group_name', 'like', '%ancient relic%')
                    ->orWhere('g.group_name', 'like', '%data site%')
                    ->orWhere('g.group_name', 'like', '%relic site%');
            })->orderBy('t.type_name')->get(['t.type_id', 't.type_name']);

        $format = fn ($items) => $items->unique('type_id')
            ->map(fn ($item) => $item->type_name . "\t1000")->implode("\n");

        return response()->json([
            'ore' => $format($compressedOres->concat($compressedIce)),
            'pi' => $format($pi),
            'exploration' => $format($exploration),
            'counts' => [
                'ore' => $compressedOres->count() + $compressedIce->count(),
                'pi' => $pi->count(),
                'exploration' => $exploration->count(),
            ],
        ]);
    }

    public function saveItemRate(Request $request, AppraisalCalculator $calculator): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'type_id' => ['required', 'integer', 'min:1'],
            'name' => ['nullable', 'string', 'max:255'],
            'quote_item_id' => ['nullable', 'integer', 'min:1'],
            'buyback_quantity' => ['required', 'integer', 'min:1'],
            'quote_payout_percent' => ['required', 'numeric', 'min:0.01', 'max:999.99'],
            'payout_base_value' => ['required', 'numeric', 'gt:0'],
            'target_unit_payout' => ['required', 'numeric', 'gt:0'],
            'buyback_unit_payout' => ['required', 'numeric', 'gt:0'],
        ]);

        $item = DB::table('eve_item_types')
            ->where('type_id', $data['type_id'])
            ->where('published', true)
            ->first(['type_id', 'type_name']);
        abort_unless($item, 422, 'The compared item no longer matches a published SDE item. Run the comparison again.');

        $quoteItemId = null;
        if (!empty($data['quote_item_id'])) {
            $quoteItem = DB::table('appraisal_quote_items')
                ->where('id', $data['quote_item_id'])
                ->where('type_id', $item->type_id)
                ->where('quantity', $data['buyback_quantity'])
                ->first(['id', 'line_value', 'quantity', 'source_data']);
            abort_unless($quoteItem, 422, 'The comparison quote item no longer matches. Run the comparison again.');

            $sourceData = json_decode($quoteItem->source_data ?? '{}', true) ?: [];
            $actualPayout = (float) ($sourceData['payout_value'] ?? 0);
            $actualRate = (float) ($sourceData['payout_percent'] ?? 0);
            $payoutBase = (float) $quoteItem->line_value;
            $shippingCost = max(0, (float) ($sourceData['shipping_cost'] ?? 0));
            abort_if(abs($actualRate - (float) $data['quote_payout_percent']) > 0.011
                || abs($payoutBase - (float) $data['payout_base_value']) > 0.02
                || abs($actualPayout / max(1, (int) $quoteItem->quantity) - (float) $data['buyback_unit_payout']) > 0.02,
                409,
                'The compared appraisal data changed. Run the comparison again before saving this rate.');
            $quoteItemId = (int) $quoteItem->id;
        } else {
            $current = $calculator->calculate([[
                'name' => $item->type_name,
                'quantity' => (int) $data['buyback_quantity'],
            ]])['lines'][0] ?? null;
            abort_unless($current, 409, 'Could not refresh this item calculation. Run the comparison again.');
            $currentRate = (float) $current['payout_percent'];
            $currentBase = (float) $current['line_value'];
            $currentShipping = (float) $current['shipping_cost'];
            $currentUnit = (int) $current['quantity'] > 0
                ? (float) $current['payout_value'] / (int) $current['quantity'] : 0.0;
            abort_if(abs($currentRate - (float) $data['quote_payout_percent']) > 0.011
                || abs($currentBase - (float) $data['payout_base_value']) > 0.02
                || abs($currentUnit - (float) $data['buyback_unit_payout']) > 0.02,
                409,
                'Your current appraisal data changed. Run the comparison again before saving this rate.');
            $payoutBase = $currentBase;
            $shippingCost = $currentShipping;
        }

        $targetUnitPayout = (float) $data['target_unit_payout'];
        $next = round((($targetUnitPayout * (int) $data['buyback_quantity'] + $shippingCost) / $payoutBase) * 100, 2);
        abort_if(!is_finite($next) || $next < 0.01 || $next > 999.99, 422, 'Calculated item payout percentage is outside the supported range.');

        DB::transaction(function () use ($request, $item, $next, $data, $targetUnitPayout, $shippingCost, $quoteItemId): void {
            DB::table('appraisal_item_payout_rules')->updateOrInsert(
                ['type_id' => (int) $item->type_id],
                [
                    'type_name' => $item->type_name,
                    'payout_percent' => number_format($next, 2, '.', ''),
                    'updated_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id,
                'action' => 'appraisal_item_payout_rule.saved_from_comparison',
                'subject_type' => 'eve_item_type',
                'subject_id' => $item->type_id,
                'details' => json_encode([
                    'item' => $item->type_name,
                    'quote_item_id' => $quoteItemId,
                    'target_unit_payout' => $targetUnitPayout,
                    'buyback_unit_payout_before_save' => (float) $data['buyback_unit_payout'],
                    'previous_payout_percent' => (float) $data['quote_payout_percent'],
                    'payout_base_value' => (float) $data['payout_base_value'],
                    'payout_shipping_cost' => $shippingCost,
                    'saved_payout_percent' => $next,
                    'margin_percent' => 0.05,
                ]),
                'ip_address' => $request->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $savedRule = DB::table('appraisal_item_payout_rules')
            ->where('type_id', (int) $item->type_id)
            ->first(['payout_percent']);
        abort_unless($savedRule && abs((float) $savedRule->payout_percent - $next) < 0.005, 500, 'The item payout rule did not persist. Refresh the comparison and try again.');

        return response()->json([
            'saved' => true,
            'type_id' => (int) $item->type_id,
            'name' => $item->type_name,
            'payout_percent' => $next,
            'target_unit_payout' => round($targetUnitPayout, 2),
            'message' => $item->type_name . ' payout percentage saved at ' . number_format($next, 2) . '%, targeting ' . number_format($targetUnitPayout, 2) . ' ISK per unit. It applies on the next appraisal.',
        ]);
    }

    public function compare(Request $request, InventoryParser $parser, AppraisalCalculator $calculator): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'holo_input' => ['nullable', 'string', 'max:50000'],
            'buyback_input' => ['nullable', 'string', 'max:50000'],
            'marketbaiters_input' => ['nullable', 'string', 'max:50000'],
            'marketbaiters_pickup' => ['required_with:marketbaiters_input', 'in:4-HWWF,3T7-M8,DBT-GB,BKG-Q2,X47L-Q'],
        ]);

        if (collect(['holo_input', 'buyback_input', 'marketbaiters_input'])
            ->every(fn ($field) => trim((string) ($data[$field] ?? '')) === '')) {
            throw ValidationException::withMessages(['marketbaiters_input' => 'Enter an appraisal inventory, Holo result or EveBuyback quote to compare.']);
        }

        $sources = [];
        $ownInventory = trim((string) ($data['marketbaiters_input'] ?? ''));
        $holoInput = trim((string) ($data['holo_input'] ?? ''));
        if ($ownInventory !== '') {
            $sources['Holo'] = array_values(array_filter(
                $this->appraiseHolo($ownInventory, $data['marketbaiters_pickup'], 'marketbaiters_input'),
                fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
                    && !str_contains(mb_strtolower($item['name']), 'kangite')
            ));
        } else {
            $sources['Holo'] = $holoInput === '' ? [] : array_values(array_filter(
                $this->resolveInput($holoInput, 'Holo', 'holo_input', $request, $parser),
                fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
                    && !str_contains(mb_strtolower($item['name']), 'kangite')
            ));
        }
        $sources['EveBuyback'] = [];
        $buybackCalculation = null;
        if ($ownInventory !== '') {
            $parsedOwnInventory = $parser->parse($ownInventory);
            if (!$parsedOwnInventory) {
                throw ValidationException::withMessages(['marketbaiters_input' => 'No inventory lines were recognized for EveBuyback or MarketBaiters.']);
            }
            $buybackCalculation = $calculator->calculate($parsedOwnInventory);
            $sources['EveBuyback'] = collect($buybackCalculation['lines'])
                ->reject(fn ($line) => str_contains(mb_strtolower($line['type_name']), 'kangite'))
                ->map(fn ($line) => [
                    'name' => $line['type_name'],
                    'type_id' => (int) $line['type_id'],
                    'quantity' => (int) $line['quantity'],
                    'payout_percent' => (float) $line['payout_percent'],
                    'rate_source' => $line['rate_source'],
                    'effective_rate_percent' => $line['effective_rate_percent'],
                    'ore_jita_buy_price' => $line['ore_jita_buy_price'],
                    'is_ore_or_ice' => $line['is_ore_or_ice'],
                    'payout_base_value' => (float) $line['line_value'],
                    'payout_shipping_cost' => (float) $line['shipping_cost'],
                    'total_payout' => (float) $line['payout_value'],
                    'auto_calculated' => true,
                    'unit_payout' => (int) $line['quantity'] > 0
                        ? (float) $line['payout_value'] / (int) $line['quantity'] : null,
                ])->all();
        } else {
            $buybackInput = trim((string) ($data['buyback_input'] ?? ''));
            if ($buybackInput !== '') {
                $sources['EveBuyback'] = array_values(array_filter(
                    $this->resolveInput($buybackInput, 'EveBuyback', 'buyback_input', $request, $parser),
                    fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
                        && !str_contains(mb_strtolower($item['name']), 'kangite')
                ));
            }
        }
        $sources['MarketBaiters'] = [];
        $marketbaitersResult = null;
        if (trim((string) ($data['marketbaiters_input'] ?? '')) !== '') {
            $marketbaitersResult = $this->appraiseMarketBaiters(
                $data['marketbaiters_input'],
                $data['marketbaiters_pickup'],
                'marketbaiters_input'
            );
            $sources['MarketBaiters'] = array_values(array_filter(
                $marketbaitersResult['items'],
                fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
                    && !str_contains(mb_strtolower($item['name']), 'kangite')
            ));
        }

        $indexed = [];
        foreach ($sources as $source => $items) {
            $indexed[$source] = collect($items)->keyBy(fn ($item) => $this->key($item['name']));
        }
        $names = collect($indexed)->flatMap(fn ($items) => $items->keys())->unique()->sort()->values();
        $savedItemRules = DB::table('appraisal_item_payout_rules')
            ->whereIn('type_id', collect($indexed['EveBuyback'])->pluck('type_id')->filter()->unique())
            ->pluck('payout_percent', 'type_id');

        $rows = $names->map(function ($key) use ($indexed, $savedItemRules) {
            $holo = $indexed['Holo']->get($key);
            $buyback = $indexed['EveBuyback']->get($key);
            $marketbaiters = $indexed['MarketBaiters']->get($key);
            $quantities = [
                'holo' => (int) ($holo['quantity'] ?? 0),
                'buyback' => (int) ($buyback['quantity'] ?? 0),
            ];
            $holoPayout = isset($holo['unit_payout'])
                ? (float) $holo['unit_payout'] : null;
            $buybackPayout = isset($buyback['unit_payout'])
                ? (float) $buyback['unit_payout'] : null;
            $marketbaitersPayout = isset($marketbaiters['unit_payout'])
                ? (float) $marketbaiters['unit_payout'] : null;
            $comparable = $holoPayout !== null && $buybackPayout !== null;
            $difference = $comparable ? $buybackPayout - $holoPayout : null;
            $differencePercent = $comparable && $holoPayout > 0
                ? ($difference / $holoPayout) * 100 : null;
            $priceStatus = !$comparable ? 'not_comparable'
                : (abs($difference) < 0.005 ? 'equal'
                : ($difference > 0 ? 'buyback_higher' : 'holo_higher'));
            // Rate-match buttons target Holo only. MarketBaiters' later fee
            // makes its payout unsuitable as a payout-rule target.
            $referencePayouts = collect(['Holo' => $holoPayout])
                ->filter(fn ($payout) => $payout !== null && $payout > 0);
            $highestReferenceName = $referencePayouts->isEmpty() ? null : $referencePayouts->sortDesc()->keys()->first();
            $highestReferencePayout = $highestReferenceName === null ? null : (float) $referencePayouts->get($highestReferenceName);
            $buybackRank = 'uncompared';
            if ($buybackPayout !== null && $holoPayout !== null && $marketbaitersPayout !== null) {
                $wins = (int) ($buybackPayout > $holoPayout) + (int) ($buybackPayout > $marketbaitersPayout);
                $buybackRank = $wins === 2 ? 'highest'
                    : ($wins === 1 ? 'between'
                    : ($buybackPayout < $holoPayout && $buybackPayout < $marketbaitersPayout ? 'lowest' : 'tied'));
            }
            return [
                'name' => $holo['name'] ?? $buyback['name'] ?? $marketbaiters['name'] ?? '',
                'holo_quantity' => $quantities['holo'],
                'buyback_quantity' => $quantities['buyback'],
                'marketbaiters_quantity' => (int) ($marketbaiters['quantity'] ?? 0),
                'holo_total_payout' => isset($holo['total_payout']) ? (float) $holo['total_payout'] : null,
                'holo_unit_payout' => $holoPayout,
                'holo_payout_basis' => $holo['payout_basis'] ?? null,
                'buyback_total_payout' => isset($buyback['total_payout']) ? (float) $buyback['total_payout'] : null,
                'buyback_is_auto' => !empty($buyback['auto_calculated']),
                'marketbaiters_total_payout' => isset($marketbaiters['total_payout']) ? (float) $marketbaiters['total_payout'] : null,
                'marketbaiters_unit_payout' => $marketbaitersPayout,
                'marketbaiters_difference_per_unit_vs_holo' => $marketbaitersPayout !== null && $holoPayout !== null
                    ? $marketbaitersPayout - $holoPayout : null,
                'marketbaiters_difference_per_unit_vs_buyback' => $marketbaitersPayout !== null && $buybackPayout !== null
                    ? $marketbaitersPayout - $buybackPayout : null,
                'buyback_rank' => $buybackRank,
                'type_id' => isset($buyback['type_id']) ? (int) $buyback['type_id'] : null,
                'buyback_name' => $buyback['name'] ?? null,
                'quote_item_id' => isset($buyback['quote_item_id']) ? (int) $buyback['quote_item_id'] : null,
                'quote_payout_percent' => isset($buyback['payout_percent']) ? (float) $buyback['payout_percent'] : null,
                'buyback_rate_source' => $buyback['rate_source'] ?? null,
                'buyback_item_rule_saved' => isset($buyback['type_id']) && $savedItemRules->has((int) $buyback['type_id']),
                'buyback_saved_item_rule_percent' => isset($buyback['type_id'])
                    ? (float) ($savedItemRules->get((int) $buyback['type_id']) ?? 0) : null,
                'buyback_effective_rate_percent' => isset($buyback['effective_rate_percent']) ? (float) $buyback['effective_rate_percent'] : null,
                'buyback_rate_reference' => !empty($buyback['is_ore_or_ice']) ? 'compressed Jita buy' : 'Jita buy after shipping',
                'buyback_ore_jita_buy_price' => isset($buyback['ore_jita_buy_price']) ? (float) $buyback['ore_jita_buy_price'] : null,
                'payout_base_value' => isset($buyback['payout_base_value']) ? (float) $buyback['payout_base_value'] : null,
                'payout_shipping_cost' => isset($buyback['payout_shipping_cost']) ? (float) $buyback['payout_shipping_cost'] : null,
                'recommended_payout_percent' => (!empty($buyback['type_id'])
                    && $highestReferencePayout !== null
                    && isset($buyback['payout_base_value']) && (float) $buyback['payout_base_value'] > 0)
                    ? round(($highestReferencePayout * (int) ($buyback['quantity'] ?? 0) * 1.0005
                        + (float) ($buyback['payout_shipping_cost'] ?? 0))
                        / (float) $buyback['payout_base_value'] * 100, 2) : null,
                'highest_reference_name' => $highestReferenceName,
                'target_unit_payout' => $highestReferencePayout !== null ? $highestReferencePayout * 1.0005 : null,
                'buyback_unit_payout' => $buybackPayout,
                'payout_difference_per_unit' => $difference,
                'payout_difference_percent' => $differencePercent,
                'price_status' => $priceStatus,
                'status' => $priceStatus,
            ];
        })->values();

        $holoTotalPayout = round($rows->sum(fn ($row) => $row['holo_total_payout'] ?? 0), 2);
        $buybackTotalPayout = round($rows->sum(fn ($row) => $row['buyback_total_payout'] ?? 0), 2);
        $marketbaitersTotalPayout = round($rows->sum(fn ($row) => $row['marketbaiters_total_payout'] ?? 0), 2);

        return response()->json([
            'holo_items' => count($sources['Holo']),
            'buyback_items' => count($sources['EveBuyback']),
            'marketbaiters_items' => count($sources['MarketBaiters'] ?? []),
            'marketbaiters_token' => $marketbaitersResult['token'] ?? null,
            'holo_auto_appraised' => $ownInventory !== '',
            'buyback_auto_calculated' => $buybackCalculation !== null,
            'comparable_items' => $rows->whereIn('price_status', ['equal', 'buyback_higher', 'holo_higher'])->count(),
            'holo_higher' => $rows->where('price_status', 'holo_higher')->count(),
            'buyback_higher' => $rows->where('price_status', 'buyback_higher')->count(),
            'marketbaiters_higher' => $rows->filter(fn ($row) =>
                $row['marketbaiters_unit_payout'] !== null
                && $row['buyback_unit_payout'] !== null
                && $row['marketbaiters_unit_payout'] > $row['buyback_unit_payout']
            )->count(),
            'equal_payout' => $rows->where('price_status', 'equal')->count(),
            'not_comparable' => $rows->where('price_status', 'not_comparable')->count(),
            'holo_total_payout' => $holoTotalPayout,
            'buyback_total_payout' => $buybackTotalPayout,
            'marketbaiters_total_payout' => $marketbaitersResult === null ? null : $marketbaitersTotalPayout,
            'marketbaiters_total_difference_vs_holo' => $marketbaitersResult === null || !$sources['Holo'] ? null : round($marketbaitersTotalPayout - $holoTotalPayout, 2),
            'marketbaiters_total_difference_vs_buyback' => $marketbaitersResult === null || !$sources['EveBuyback'] ? null : round($marketbaitersTotalPayout - $buybackTotalPayout, 2),
            'total_payout_difference' => round($buybackTotalPayout - $holoTotalPayout, 2),
            'rows' => $rows,
        ]);
    }

    /** Submit the shared inventory to Holo's public appraisal form and parse its result table. */
    private function appraiseHolo(string $inventory, string $pickup, string $field): array
    {
        $locationIds = [
            '4-HWWF' => 1,
            '3T7-M8' => 2,
            'DBT-GB' => 3,
            'X47L-Q' => 4,
            'BKG-Q2' => 5,
        ];
        if (!isset($locationIds[$pickup])) {
            throw ValidationException::withMessages([$field => 'Choose a Holo-supported pickup location.']);
        }

        $cookies = new \GuzzleHttp\Cookie\CookieJar;
        $client = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
            ->withHeaders(['User-Agent' => 'EveBuyback Appraisal Comparator'])
            ->accept('text/html')
            ->timeout(35);

        try {
            $page = $client->get('https://evebb.eu/');
            if (!$page->successful()
                || !preg_match('/name="form\[_token\]"\s+value="([^"]+)"/i', $page->body(), $tokenMatch)) {
                throw new \RuntimeException('Holo appraisal form did not provide its session token.');
            }
            $response = $client->asForm()->post('https://evebb.eu/', [
                'form' => [
                    'location_id' => (string) $locationIds[$pickup],
                    'appraisal' => $inventory,
                    '_token' => html_entity_decode($tokenMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'save' => '',
                ],
            ]);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([$field => 'Could not submit this inventory to Holo. Try again or paste Holo’s result manually.']);
        }

        if (!$response->successful()) {
            throw ValidationException::withMessages([$field => 'Holo did not return an appraisal. Try again or paste Holo’s result manually.']);
        }

        $items = $this->parseHoloFormResult($response->body());
        if (!$items) {
            throw ValidationException::withMessages([$field => 'Holo returned no readable appraisal rows. Check the inventory and pickup, then try again.']);
        }

        return $items;
    }

    private function parseHoloFormResult(string $html): array
    {
        $items = [];
        if (!preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $rows)) return [];

        foreach ($rows[1] as $row) {
            if (!preg_match('/<th\b[^>]*>(.*?)<\/th>/is', $row, $heading)
                || !preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $row, $cells)
                || count($cells[1]) < 2) continue;

            $headingHtml = $heading[1];
            if (!preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $headingHtml, $paragraphs)) continue;
            $name = trim(html_entity_decode(strip_tags($paragraphs[1][0] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $quantityText = trim(html_entity_decode(strip_tags($paragraphs[1][1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($name === '' || !preg_match('/^[0-9][0-9,]*$/', $quantityText)) continue;
            $quantity = (int) str_replace(',', '', $quantityText);
            if ($quantity < 1) continue;

            // Holo's Buyback Price cell is the stack total. Normalize it the
            // same way as pasted Holo results before comparing per-unit rates.
            $priceText = trim(html_entity_decode(strip_tags($cells[1][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $valuation = $this->parseHoloValuation($priceText, $quantity);
            if (!$valuation) continue;
            $basis = trim(html_entity_decode(strip_tags($cells[1][1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $items[] = [
                'name' => $name,
                'quantity' => $quantity,
                'unit_payout' => $valuation['unit_payout'],
                'total_payout' => $valuation['total_payout'],
                'payout_basis' => $basis !== '' ? $basis : null,
            ];
        }

        return $this->mergeHoloItems($items);
    }

    private function appraiseMarketBaiters(string $inventory, string $pickup, string $field): array
    {
        try {
            $response = Http::acceptJson()->timeout(35)->post('https://marketbaiters.com/api/v1/appraise', [
                'raw_input' => $inventory,
                'price_type' => 'buy',
                'pickup_system' => $pickup,
                'language' => 'en',
            ]);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([$field => 'Could not reach MarketBaiters. Try again or paste its appraisal result manually.']);
        }

        if (!$response->successful() || !is_array($response->json('items'))) {
            $detail = $response->json('detail');
            $message = is_string($detail) ? $detail : 'MarketBaiters did not return a readable appraisal.';
            throw ValidationException::withMessages([$field => $message]);
        }

        $items = collect($response->json('items'))->map(function ($item) {
            $quantity = max(0, (int) ($item['quantity'] ?? 0));
            $payout = isset($item['payout']) ? (float) $item['payout'] : 0.0;
            return [
                'name' => (string) ($item['name'] ?? ''),
                'type_id' => isset($item['type_id']) ? (int) $item['type_id'] : null,
                'quantity' => $quantity,
                'total_payout' => $payout,
                'unit_payout' => $quantity > 0 ? $payout / $quantity : null,
            ];
        })->filter(fn ($item) => $item['name'] !== '' && $item['quantity'] > 0)
            ->groupBy(fn ($item) => $this->key($item['name']))
            ->map(function ($group) {
                $item = $group->first();
                $item['quantity'] = $group->sum('quantity');
                $item['total_payout'] = $group->sum('total_payout');
                $item['unit_payout'] = $item['quantity'] > 0 ? $item['total_payout'] / $item['quantity'] : null;
                return $item;
            })->values()->all();

        if (!$items) {
            throw ValidationException::withMessages([$field => 'MarketBaiters returned no recognized appraisal items.']);
        }

        return ['items' => $items, 'token' => $response->json('token')];
    }

    private function resolveInput(string $input, string $source, string $field, Request $request, InventoryParser $parser): array
    {
        $input = trim($input);
        if (filter_var($input, FILTER_VALIDATE_URL)) {
            $parts = parse_url($input);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $path = (string) ($parts['path'] ?? '');

            if ($source === 'EveBuyback') {
                $allowedHost = strtolower((string) (parse_url(config('app.url'), PHP_URL_HOST) ?: $request->getHost()));
                abort_unless($host === $allowedHost && !isset($parts['user']) && !isset($parts['pass']) && (!isset($parts['port']) || (int) $parts['port'] === 443), 422, 'The EveBuyback link must point to this EveBuyback site.');
                if (!preg_match('~/q/([A-Za-z0-9]+)~', $path, $match)) {
                    throw ValidationException::withMessages([$field => 'Use an EveBuyback appraisal link in the form /q/{quote-token}.']);
                }
                $quote = DB::table('appraisal_quotes')->where('public_token', $match[1])->first();
                if (!$quote) throw ValidationException::withMessages([$field => 'That EveBuyback appraisal link was not found.']);
                return DB::table('appraisal_quote_items')->where('appraisal_quote_id', $quote->id)
                    ->orderBy('type_name')->get(['id', 'type_id', 'type_name', 'quantity', 'unit_price', 'line_value', 'source_data'])
                    ->map(function ($row) {
                        $source = json_decode($row->source_data ?? '{}', true) ?: [];
                        $payout = isset($source['payout_value']) ? (float) $source['payout_value'] : null;
                        return [
                            'name' => $row->type_name,
                            'type_id' => (int) $row->type_id,
                            'quote_item_id' => (int) $row->id,
                            'payout_percent' => isset($source['payout_percent']) ? (float) $source['payout_percent'] : null,
                            'rate_source' => $source['rate_source'] ?? null,
                            'item_price_multiplier' => isset($source['item_price_multiplier']) ? (float) $source['item_price_multiplier'] : 1.0,
                            'price_multiplier_base_value' => isset($source['price_multiplier_base_value']) ? (float) $source['price_multiplier_base_value'] : null,
                            'price_multiplier_fixed_cost' => isset($source['price_multiplier_fixed_cost']) ? (float) $source['price_multiplier_fixed_cost'] : 0.0,
                            'quantity' => (int) $row->quantity,
                            'unit_price' => (float) $row->unit_price,
                            'payout_base_value' => (float) $row->line_value,
                            'payout_shipping_cost' => max(0, (float) ($source['shipping_cost'] ?? 0)),
                            'total_payout' => $payout,
                            'unit_payout' => $payout !== null && (int) $row->quantity > 0 ? $payout / (int) $row->quantity : null,
                        ];
                    })->all();
            }

            abort_unless($source === 'Holo', 422, 'Only Holo share links and EveBuyback appraisal links are supported.');
            $allowedHosts = ['evebb.eu', 'www.evebb.eu'];
            abort_unless(in_array($host, $allowedHosts, true) && !isset($parts['user']) && !isset($parts['pass']) && (!isset($parts['port']) || (int) $parts['port'] === 443), 422, $source.' appraisal links must use the official '.$source.' host.');
            abort_unless(($parts['scheme'] ?? '') === 'https', 422, $source.' appraisal links must use HTTPS.');

            if (!preg_match('~^/~', $path)) {
                throw ValidationException::withMessages([$field => 'That does not look like a supported '.$source.' appraisal share link.']);
            }

            try {
                $response = Http::withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'EveBuyback Appraisal Comparator'])
                    ->accept('text/html')
                    ->timeout(20)
                    ->get($input);
            } catch (\Throwable $e) {
                throw ValidationException::withMessages([$field => 'Could not load that '.$source.' link. Paste its copied item list instead.']);
            }

            if (!$response->successful()) {
                throw ValidationException::withMessages([$field => $source.' did not return that appraisal link. Paste its copied item list instead.']);
            }

            $items = $this->parseHtml($response->body(), $source, $parser);
            if (!$items) {
                throw ValidationException::withMessages([$field => 'That '.$source.' page did not expose a readable item list. Paste the copied item list into this block instead.']);
            }
            return $items;
        }

        if ($source === 'Holo') {
            $holoItems = $this->parseHoloText($input);
            if ($holoItems) return $holoItems;
        }

        $items = $parser->parse($input);
        if (!$items) {
            throw ValidationException::withMessages([$field => 'No item names and quantities could be parsed. Paste the copied item list or a supported appraisal link.']);
        }
        return $items;
    }

    private function parseHtml(string $html, string $source, InventoryParser $parser): array
    {
        $items = [];
        if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $matches)) {
            foreach ($matches[1] as $row) {
                if (!preg_match_all('/<t[dh]\b[^>]*>(.*?)<\/t[dh]>/is', $row, $cells) || count($cells[1]) < 3) continue;
                $values = array_map(fn ($cell) => trim(html_entity_decode(strip_tags($cell), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $cells[1]);
                $name = $values[0] ?? '';
                $quantityText = $values[1] ?? '';
                if ($name === '' || !preg_match('/^[0-9][0-9,]*$/', $quantityText)) continue;
                if (preg_match('/^(item|type|name|quantity|total|subtotal)$/i', $name)) continue;
                $quantity = (int) str_replace(',', '', $quantityText);
                if ($quantity < 1) continue;
                $valuation = implode(' ', array_slice($values, 2));
                $parsed = $this->parseHoloValuation($valuation, $quantity);
                if (!$parsed) continue;
                $items[] = array_merge(['name' => $name, 'quantity' => $quantity], $parsed);
            }
        }

        if (!$items) {
            $plain = html_entity_decode(strip_tags(preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return $this->parseHoloText($plain);
        }

        return $this->mergeHoloItems($items);
    }

    /**
     * Parse Holo's copied appraisal result:
     * item name, quantity, then total ISK and the pricing basis.
     * Some special items also expose a separate per-unit ISK amount.
     */
    private function parseHoloText(string $text): array
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\n|\r/', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: []),
            fn ($line) => $line !== ''
        ));
        $items = [];

        for ($i = 0; $i < count($lines) - 2; $i++) {
            $name = $lines[$i];
            $quantityText = $lines[$i + 1];
            if (!preg_match('/^[0-9][0-9,]*$/', $quantityText)) continue;
            if (preg_match('/^(item|type|name|quantity|total|subtotal)$/i', $name)) continue;

            $quantity = (int) str_replace(',', '', $quantityText);
            if ($quantity < 1) continue;
            $valuation = $this->parseHoloValuation($lines[$i + 2], $quantity);
            if (!$valuation) continue;

            $items[] = array_merge(['name' => $name, 'quantity' => $quantity], $valuation);
            $i += 2;
        }

        return $this->mergeHoloItems($items);
    }

    private function parseHoloValuation(string $text, int $quantity): ?array
    {
        if (!preg_match_all('/([0-9][0-9,]*(?:\.[0-9]+)?)\s*ISK/i', $text, $matches) || empty($matches[1])) {
            return null;
        }

        $amounts = array_map(fn ($amount) => (float) str_replace(',', '', $amount), $matches[1]);
        $total = $amounts[0];
        $unit = isset($amounts[1]) ? $amounts[1] : ($quantity > 0 ? $total / $quantity : null);
        if ($unit === null || $unit < 0) return null;

        $basis = trim(preg_replace('/[0-9][0-9,]*(?:\.[0-9]+)?\s*ISK/i', '', $text));
        return [
            'total_payout' => $total,
            'unit_payout' => $unit,
            'payout_basis' => $basis !== '' ? $basis : null,
        ];
    }

    private function mergeHoloItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $quantity = (int) ($item['quantity'] ?? 0);
            if ($quantity < 1) continue;
            $key = $this->key($item['name']);
            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'name' => $item['name'],
                    'quantity' => 0,
                    'total_payout' => 0.0,
                    'unit_payout_total' => 0.0,
                    'unit_payout' => null,
                    'payout_basis' => $item['payout_basis'] ?? null,
                ];
            }
            $merged[$key]['quantity'] += $quantity;
            $merged[$key]['total_payout'] += (float) ($item['total_payout'] ?? 0);
            $merged[$key]['unit_payout_total'] += (float) ($item['unit_payout'] ?? 0) * $quantity;
            if (!empty($item['payout_basis'])) $merged[$key]['payout_basis'] = $item['payout_basis'];
        }

        foreach ($merged as &$item) {
            $item['unit_payout'] = $item['quantity'] > 0
                ? $item['unit_payout_total'] / $item['quantity'] : null;
            unset($item['unit_payout_total']);
        }
        unset($item);

        return array_values($merged);
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\\s+/', ' ', trim($name)));
    }
}
