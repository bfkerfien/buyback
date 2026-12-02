<?php

namespace App\Http\Controllers;

use App\Console\Commands\ApplyHoloPiIskTargets;
use App\Services\Eve\ExcludedMissionOre;
use App\Services\Appraisal\InventoryParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class AppraisalComparisonController extends Controller
{
    public function compare(Request $request, InventoryParser $parser): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'holo_input' => ['required', 'string', 'max:50000'],
            'buyback_input' => ['required', 'string', 'max:50000'],
        ]);

        $holo = array_values(array_filter(
            $this->resolveInput($data['holo_input'], 'Holo', $request, $parser),
            fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));
        $buyback = array_values(array_filter(
            $this->resolveInput($data['buyback_input'], 'EveBuyback', $request, $parser),
            fn ($item) => !ExcludedMissionOre::isExcluded($item['name'])
        ));

        $left = collect($holo)->keyBy(fn ($item) => $this->key($item['name']));
        $right = collect($buyback)->keyBy(fn ($item) => $this->key($item['name']));
        $names = $left->keys()->merge($right->keys())->unique()->sort()->values();

        $comparisonNames = $names->map(fn ($key) => $left->get($key)['name'] ?? $right->get($key)['name'])->all();
        $itemTypes = DB::table('eve_item_types as item')
            ->join('eve_item_groups as groups', 'groups.group_id', '=', 'item.group_id')
            ->whereIn('item.type_name', $comparisonNames)
            ->get(['item.type_id', 'item.type_name'])
            ->keyBy(fn ($item) => $this->key($item->type_name));
        $typeIds = $itemTypes->pluck('type_id')->map(fn ($id) => (int) $id)->all();
        $payoutRules = DB::table('appraisal_payout_rules')
            ->whereIn('type_id', $typeIds)
            ->get(['type_id', 'payout_percent'])
            ->keyBy('type_id');

        $regionId = (string) config('buyback.region_id', '10000002');
        $marketPrices = DB::table('market_price_current')
            ->where('region_id', $regionId)
            ->where('source', 'esi-jita-4-4-depth-1')
            ->whereIn('type_id', $typeIds)
            ->whereNotNull('buy_snapshot_id')
            ->whereNotNull('buy_price')
            ->where('buy_price', '>', 0)
            ->orderByDesc('buy_snapshot_id')
            ->get(['type_id', 'buy_price', 'buy_observed_at'])
            ->unique('type_id')
            ->keyBy('type_id');

        $holoBenchmarks = collect(ApplyHoloPiIskTargets::TARGETS)
            ->mapWithKeys(fn ($payout, $name) => [$this->key($name) => (float) $payout]);

        $rows = $names->map(function ($key) use ($left, $right, $itemTypes, $payoutRules, $marketPrices, $holoBenchmarks) {
            $a = $left->get($key);
            $b = $right->get($key);
            $aq = (int) ($a['quantity'] ?? 0);
            $bq = (int) ($b['quantity'] ?? 0);
            $type = $itemTypes->get($key);
            $typeId = $type ? (int) $type->type_id : null;
            $rule = $typeId !== null ? $payoutRules->get($typeId) : null;
            $market = $typeId !== null ? $marketPrices->get($typeId) : null;
            $currentRate = $rule ? (float) $rule->payout_percent : null;
            $buyPrice = $market ? (float) $market->buy_price : null;
            $comparisonQuantity = $aq > 0 ? $aq : $bq;
            $grossAtHoloQuantity = $buyPrice !== null
                ? round($buyPrice * $comparisonQuantity, 2)
                : null;
            $currentPayout = $grossAtHoloQuantity !== null && $currentRate !== null
                ? round($grossAtHoloQuantity * $currentRate / 100, 2)
                : null;
            $holoPerThousand = $holoBenchmarks->get($key);
            $holoPayout = $holoPerThousand !== null && $aq > 0
                ? (float) $holoPerThousand * $aq / 1000
                : null;
            $targetPayout = $holoPayout !== null
                ? $holoPayout * 1.0005
                : null;
            $rawRequiredRate = $targetPayout !== null && $grossAtHoloQuantity !== null && $grossAtHoloQuantity > 0
                ? ($targetPayout / $grossAtHoloQuantity) * 100
                : null;
            // payout_percent is stored to two decimals; round upward so the offer
            // is never below the requested 0.05% premium over Holo.
            $requiredRate = $rawRequiredRate !== null
                ? ceil($rawRequiredRate * 100 - 1.0e-9) / 100
                : null;
            $projectedAtRequiredRate = $requiredRate !== null && $grossAtHoloQuantity !== null
                ? round($grossAtHoloQuantity * $requiredRate / 100, 2)
                : null;

            return [
                'name' => $a['name'] ?? $b['name'],
                'holo_quantity' => $aq,
                'buyback_quantity' => $bq,
                'difference' => $bq - $aq,
                'status' => !$a ? 'missing_holo' : (!$b ? 'missing_buyback' : ($aq === $bq ? 'match' : 'quantity_mismatch')),
                'current_payout_percent' => $currentRate,
                'jita_buy_price' => $buyPrice,
                'current_payout_isk' => $currentPayout,
                'holo_payout_isk' => $holoPayout !== null ? round($holoPayout, 2) : null,
                'target_payout_isk' => $targetPayout !== null ? round($targetPayout, 2) : null,
                'required_payout_percent' => $requiredRate,
                'projected_payout_isk' => $projectedAtRequiredRate,
                'payout_quantity' => $comparisonQuantity,
                'price_observed_at' => $market->buy_observed_at ?? null,
                'payout_comparison_note' => $holoPerThousand === null
                    ? 'No stored Holo payout benchmark for this item.'
                    : ($rule === null
                        ? 'No current payout rule exists in appraisal_payout_rules.'
                        : ($market === null
                            ? 'No current Jita buy snapshot is available for this item.'
                            : null)),
            ];
        })->values();

        return response()->json([
            'holo_items' => count($holo),
            'buyback_items' => count($buyback),
            'matched' => $rows->where('status', 'match')->count(),
            'differences' => $rows->where('status', '!=', 'match')->count(),
            'rows' => $rows,
        ]);
    }

    private function resolveInput(string $input, string $source, Request $request, InventoryParser $parser): array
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
                    throw ValidationException::withMessages(['buyback_input' => 'Use an EveBuyback appraisal link in the form /q/{quote-token}.']);
                }
                $quote = DB::table('appraisal_quotes')->where('public_token', $match[1])->first();
                if (!$quote) throw ValidationException::withMessages(['buyback_input' => 'That EveBuyback appraisal link was not found.']);
                return DB::table('appraisal_quote_items')->where('appraisal_quote_id', $quote->id)
                    ->orderBy('type_name')->get(['type_name', 'quantity'])
                    ->map(fn ($row) => ['name' => $row->type_name, 'quantity' => (int) $row->quantity])->all();
            }

            abort_unless(in_array($host, ['evebb.eu', 'www.evebb.eu'], true) && !isset($parts['user']) && !isset($parts['pass']) && (!isset($parts['port']) || (int) $parts['port'] === 443), 422, 'Holo appraisal links must use evebb.eu.');
            abort_unless(($parts['scheme'] ?? '') === 'https', 422, 'Holo appraisal links must use HTTPS.');

            try {
                $response = Http::withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'EveBuyback Appraisal Comparator'])
                    ->accept('text/html')
                    ->timeout(15)
                    ->get($input);
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['holo_input' => 'Could not load that Holo link. Paste its copied item list instead.']);
            }

            if (!$response->successful()) {
                throw ValidationException::withMessages(['holo_input' => 'Holo did not return that appraisal link. Paste its copied item list instead.']);
            }

            $items = $this->parseHtml($response->body(), $parser);
            if (!$items) {
                throw ValidationException::withMessages(['holo_input' => 'That Holo page did not expose a readable item list. Paste the copied Holo item list into this block instead.']);
            }
            return $items;
        }

        $items = $parser->parse($input);
        if (!$items) {
            $field = $source === 'Holo' ? 'holo_input' : 'buyback_input';
            throw ValidationException::withMessages([$field => 'No item names and quantities could be parsed. Paste the copied item list or a supported appraisal link.']);
        }

        return $items;
    }

    private function parseHtml(string $html, InventoryParser $parser): array
    {
        $items = [];
        if (preg_match_all('/<tr\\b[^>]*>(.*?)<\\/tr>/is', $html, $matches)) {
            foreach ($matches[1] as $row) {
                if (!preg_match_all('/<t[dh]\\b[^>]*>(.*?)<\\/t[dh]>/is', $row, $cells) || count($cells[1]) < 2) continue;
                $name = trim(html_entity_decode(strip_tags($cells[1][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $quantityText = trim(html_entity_decode(strip_tags($cells[1][1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($name === '' || !preg_match('/^[0-9][0-9,]*$/', $quantityText)) continue;
                if (preg_match('/^(item|type|name|quantity|total|subtotal)$/i', $name)) continue;
                $items[] = ['name' => $name, 'quantity' => (int) str_replace(',', '', $quantityText)];
            }
        }

        if ($items) return $this->mergeItems($items);
        // Only parse explicit name/quantity lines from page text. Passing an entire
        // generic app page to InventoryParser would treat navigation labels as qty=1.
        $plain = html_entity_decode(strip_tags(preg_replace('/<(script|style)\\b[^>]*>.*?<\\/\\1>/is', " ", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = preg_split('/\\r\\n|\\n|\\r/', $plain) ?: [];
        $structured = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \\t]+/', ' ', $line));
            if ($line === '') continue;
            if (str_contains($line, "\t") || str_contains($line, ',' ) || preg_match('/^(?:[0-9][0-9,]*\\s*(?:[x×]\\s*)?.+|.+\\s+[x×]?\\s*[0-9][0-9,]*)$/i', $line)) {
                $structured[] = $line;
            }
        }
        return $structured ? $parser->parse(implode("\n", $structured)) : [];
    }

    private function mergeItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $key = $this->key($item['name']);
            if (!isset($merged[$key])) $merged[$key] = ['name' => $item['name'], 'quantity' => 0];
            $merged[$key]['quantity'] += (int) $item['quantity'];
        }
        return array_values($merged);
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\\s+/', ' ', trim($name)));
    }
}
