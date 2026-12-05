<?php

namespace App\Services;

use App\Models\EveCharacter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class PiMarketMonitor
{
    private const SYSTEM_NAMES = ['BKG-Q2', 'AH-B84', '3T7-M8'];
    private const STRUCTURE_REQUIRED_SCOPES = [
        'esi-markets.structure_markets.v1',
        'esi-universe.read_structures.v1',
    ];
    private const CHARACTER_ORDERS_SCOPE = 'esi-markets.read_character_orders.v1';

    public function scan(): void
    {
        $items = DB::table('worker_pi as watch')
            ->join('eve_item_types as type', 'type.type_id', '=', 'watch.type_id')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('watch.enabled', true)
            ->where('type.published', true)
            ->orderBy('type.type_id')
            ->get(['watch.type_id', 'type.type_name as item_name']);

        if ($items->isEmpty()) {
            throw new RuntimeException('worker_pi is empty. Run buyback:sync-worker-type-lists after importing PI schematics.');
        }

        $characters = EveCharacter::query()
            ->whereIn('name', ['My Eve Online', 'Turaneau'])
            ->get()
            ->keyBy('name');

        $characterContexts = [];
        foreach (['My Eve Online', 'Turaneau'] as $name) {
            $character = $characters->get($name);
            if (!$character) {
                $characterContexts[$name] = ['character' => null, 'token' => null, 'structure_scopes_ok' => false, 'character_orders_scope_ok' => false, 'structure_error' => 'Character is not linked to Buyback.'];
                continue;
            }

            $scopes = $character->scopes ?? [];
            if (is_string($scopes)) {
                $scopes = preg_split('/\s+/', $scopes, -1, PREG_SPLIT_NO_EMPTY);
            }
            $grantedScopes = is_array($scopes) ? $scopes : [];
            $missingStructureScopes = array_values(array_diff(self::STRUCTURE_REQUIRED_SCOPES, $grantedScopes));
            $hasCharacterOrdersScope = in_array(self::CHARACTER_ORDERS_SCOPE, $grantedScopes, true);

            // Structure market access is governed only by the two structure
            // scopes above. Personal character-order permission cannot substitute
            // for either structure permission.
            if ($missingStructureScopes) {
                $characterContexts[$name] = [
                    'character' => $character,
                    'token' => null,
                    'structure_scopes_ok' => false,
                    'character_orders_scope_ok' => $hasCharacterOrdersScope,
                    'structure_error' => 'Existing structure access is missing: ' . implode(', ', $missingStructureScopes),
                ];
                continue;
            }

            try {
                $characterContexts[$name] = [
                    'character' => $character,
                    'token' => $this->validAccessToken($character),
                    'structure_scopes_ok' => !$missingStructureScopes,
                    'character_orders_scope_ok' => $hasCharacterOrdersScope,
                    'structure_error' => $missingStructureScopes
                        ? 'Existing structure access is missing: ' . implode(', ', $missingStructureScopes)
                        : null,
                ];
            } catch (Throwable $exception) {
                $characterContexts[$name] = [
                    'character' => $character,
                    'token' => null,
                    'structure_scopes_ok' => false,
                    'character_orders_scope_ok' => false,
                    'structure_error' => $name . ' token refresh failed: ' . $exception->getMessage(),
                ];
            }
        }

        $systems = $this->resolveSystems();
        $knownStructures = [];
        $structureCoverageErrors = [];
        $structureCoverageErrorsBySystem = [];
        $structureTokens = [];

        foreach ($systems as $system) {
            $structureCoverageErrorsBySystem[$system['system_id']] = [];
        }

        $structureTokenErrors = [];
        foreach ($characterContexts as $name => $context) {
            if (!empty($context['structure_scopes_ok']) && !empty($context['token'])) {
                $structureTokens[] = $context['token'];
            } elseif (!empty($context['structure_error'])) {
                $structureTokenErrors[] = $name . ': ' . $context['structure_error'];
            }
        }
        $structureTokens = array_values(array_unique($structureTokens));

        if (!$structureTokens) {
            $structureCoverageErrors = $structureTokenErrors ?: ['Neither linked character has a usable token with the existing structure scopes.'];
        } else {
            try {
                // ESI's /universe/structures/ endpoint lists only fully public
                // structures. Use EVE Ref's maintained structure index to discover
                // candidate market structures in the monitored systems, then verify
                // each candidate using the user's own existing ESI tokens.
                $candidateStructures = $this->fetchKnownMarketStructures(
                    array_column($systems, 'system_id')
                );
                if (!$candidateStructures) {
                    $structureCoverageErrors[] = 'The EVE Ref index returned no market-structure candidates for the monitored systems.';
                }

                foreach ($candidateStructures as $structureId => $candidate) {
                    $knownStructures[(int) $structureId] = [
                        'details' => null,
                        'tokens' => $structureTokens,
                        'system_id' => (int) $candidate['solar_system_id'],
                    ];
                }

                // Explicitly supplied market structures. EVE Ref's public index
                // can omit private structures, so verify these known IDs directly
                // with the linked characters' existing structure scopes.
                $explicitStructures = [
                    'BKG-Q2' => 1032721770598,
                    'AH-B84' => 1051394115897,
                    '3T7-M8' => 1051567430261,
                ];
                foreach ($explicitStructures as $systemName => $structureId) {
                    $systemId = (int) (collect($systems)->firstWhere('name', $systemName)['system_id'] ?? 0);
                    if ($systemId > 0) {
                        $knownStructures[$structureId] = [
                            'details' => null,
                            'tokens' => $structureTokens,
                            'system_id' => $systemId,
                        ];
                    }
                }
            } catch (Throwable $exception) {
                $structureCoverageErrors[] = 'Could not load the EVE Ref structure index: ' . $exception->getMessage();
                report($exception);
            }
        }

        // Verify candidate IDs against both linked characters. A candidate that
        // neither character can resolve is not treated as an accessible structure;
        // genuine ESI/server errors are retained against that structure's system.
        foreach (array_keys($knownStructures) as $structureId) {
            $lastStructureError = null;
            $hadTransientError = false;
            $resolved = false;

            foreach ($structureTokens as $structureToken) {
                try {
                    $knownStructures[$structureId]['details'] = $this->fetchStructureDetails($structureToken, (int) $structureId);
                    $resolved = true;
                    break;
                } catch (Throwable $exception) {
                    $lastStructureError = $exception->getMessage();
                    $status = method_exists($exception, 'response') && $exception->response()
                        ? $exception->response()->status()
                        : null;

                    // 403/404 means this candidate is not visible to these
                    // characters (or is stale in the third-party index), not that
                    // every monitored system has incomplete coverage.
                    if (!in_array($status, [403, 404], true)) {
                        $hadTransientError = true;
                        report($exception);
                    }
                }
            }

            if (!$resolved && $hadTransientError) {
                $systemId = (int) ($knownStructures[$structureId]['system_id'] ?? 0);
                if (isset($structureCoverageErrorsBySystem[$systemId])) {
                    $structureCoverageErrorsBySystem[$systemId][] =
                        'Structure ' . $structureId . ' could not be resolved: ' . $lastStructureError;
                }
            }
        }

        $knownStructures = array_filter(
            $knownStructures,
            fn ($structure) => is_array($structure['details'] ?? null)
                && (int) ($structure['details']['solar_system_id'] ?? 0) > 0
        );
        $ownOrders = [];
        foreach ($characterContexts as $name => $context) {
            if (empty($context['character_orders_scope_ok']) || empty($context['token'])) continue;
            try {
                $orders = $this->fetchCharacterOrders($context['token'], $context['character']);
                foreach ($orders as $order) {
                    $typeId = (int) ($order['type_id'] ?? 0);
                    if ($typeId < 1 || !$items->contains(fn ($item) => (int) $item->type_id === $typeId)) continue;

                    // ESI character-order responses do not include system_id.
                    // Resolve it from the order's location before filtering to
                    // monitored systems; otherwise every active character order
                    // is silently discarded.
                    $systemId = (int) ($order['system_id'] ?? 0);
                    $locationId = (int) ($order['location_id'] ?? 0);
                    if ($systemId < 1 && $locationId > 1000000000000) {
                        if (!is_array($knownStructures[$locationId]['details'] ?? null)) {
                            foreach ($structureTokens as $structureToken) {
                                try {
                                    $details = $this->fetchStructureDetails($structureToken, $locationId);
                                    $knownStructures[$locationId] = [
                                        'details' => $details,
                                        'tokens' => $structureTokens,
                                        'system_id' => (int) ($details['solar_system_id'] ?? 0),
                                    ];
                                    break;
                                } catch (Throwable $exception) {
                                    // Try the other linked character's existing structure access.
                                }
                            }
                        }
                        $systemId = (int) ($knownStructures[$locationId]['details']['solar_system_id'] ?? 0);
                    } elseif ($systemId < 1 && $locationId > 0) {
                        try {
                            $station = $this->publicClient()
                                ->get("https://esi.evetech.net/latest/universe/stations/{$locationId}/")
                                ->throw()->json();
                            $systemId = (int) ($station['system_id'] ?? 0);
                        } catch (Throwable $exception) {
                            report($exception);
                        }
                    }

                    if ($systemId < 1) continue;
                    $order['system_id'] = $systemId;
                    $order['_character_id'] = (int) $context['character']->eve_character_id;
                    $ownOrders[] = $order;
                }
            } catch (Throwable $exception) {
                // Personal order visibility is separate from structure-market coverage.
                report($exception);
            }
        }

        // Character market orders are a direct source of structure IDs.
        // EVE Ref's index is useful for discovery, but it cannot guarantee every
        // private structure a linked character can access. Seed any structures
        // hosting the two characters' active PI orders before scanning their books.
        foreach ($ownOrders as $ownOrder) {
            $locationId = (int) ($ownOrder['location_id'] ?? 0);
            if ($locationId <= 1000000000000 || isset($knownStructures[$locationId])) {
                continue;
            }

            $lastStructureError = null;
            foreach ($structureTokens as $structureToken) {
                try {
                    $details = $this->fetchStructureDetails($structureToken, $locationId);
                    $knownStructures[$locationId] = [
                        'details' => $details,
                        'tokens' => $structureTokens,
                        'system_id' => (int) ($details['solar_system_id'] ?? $ownOrder['system_id'] ?? 0),
                    ];
                    break;
                } catch (Throwable $exception) {
                    $lastStructureError = $exception->getMessage();
                }
            }

            if (!isset($knownStructures[$locationId])) {
                $systemId = (int) ($ownOrder['system_id'] ?? 0);
                if (isset($structureCoverageErrorsBySystem[$systemId])) {
                    $structureCoverageErrorsBySystem[$systemId][] =
                        'Own PI order is in structure ' . $locationId . ', but neither linked character could resolve it: '
                        . ($lastStructureError ?: 'no usable structure token');
                }
            }
        }

        foreach ($systems as $system) {
            $systemCoverageErrors = array_merge(
                $structureCoverageErrors,
                $structureCoverageErrorsBySystem[$system['system_id']] ?? []
            );
            $this->scanSystem($system, $items, $characterContexts, $knownStructures, $ownOrders, $systemCoverageErrors);
        }
    }

    private function scanSystem(array $system, $items, array $characterContexts, array $structures, array $ownOrders, array $coverageErrors): void
    {
        DB::table('pi_market_system_scans')->updateOrInsert(
            ['system_name' => $system['name']],
            [
                'system_id' => $system['system_id'],
                'region_id' => $system['region_id'],
                'status' => 'running',
                'structure_coverage_complete' => false,
                'order_count' => 0,
                'error_message' => null,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $scanId = DB::table('pi_market_system_scans')->where('system_name', $system['name'])->value('id');

        try {
            $rows = [];
            $regionalStructureIds = [];
            foreach ($items as $item) {
                $orders = $this->fetchRegionalOrders($system['region_id'], (int) $item->type_id);
                foreach ($orders as $order) {
                    if ((int) ($order['system_id'] ?? 0) !== $system['system_id']) continue;

                    // Regional ESI can expose public orders hosted in player
                    // structures. Use those returned location IDs as a direct
                    // discovery source; do not depend solely on EVE Ref's index.
                    $locationId = (int) ($order['location_id'] ?? 0);
                    $isStructure = $locationId > 1000000000000;
                    if ($isStructure) $regionalStructureIds[$locationId] = true;
                    $structureName = $isStructure
                        ? (string) ($structures[$locationId]['details']['name'] ?? ('Player structure #' . $locationId))
                        : null;

                    $rows[(int) $order['order_id']] = $this->normalizeOrder(
                        $order,
                        $item->item_name,
                        $system,
                        $isStructure ? 'structure' : 'npc_station',
                        $structureName,
                        false
                    );
                }
            }

            // Discover structures directly from live regional PI orders, then
            // verify each ID with the linked characters' existing structure
            // permissions. This recovers structures omitted by third-party indexes.
            $structureTokens = collect($characterContexts)
                ->filter(fn ($context) => !empty($context['structure_scopes_ok']) && !empty($context['token']))
                ->pluck('token')->unique()->values()->all();
            $structureDiscoveryErrors = [];
            foreach (array_keys($regionalStructureIds) as $structureId) {
                if (is_array($structures[$structureId]['details'] ?? null)) continue;
                $lastStructureError = null;
                foreach ($structureTokens as $structureToken) {
                    try {
                        $details = $this->fetchStructureDetails($structureToken, (int) $structureId);
                        $structures[$structureId] = [
                            'details' => $details,
                            'tokens' => $structureTokens,
                            'system_id' => (int) ($details['solar_system_id'] ?? $system['system_id']),
                        ];
                        break;
                    } catch (Throwable $exception) {
                        $lastStructureError = $exception->getMessage();
                    }
                }
                if (!is_array($structures[$structureId]['details'] ?? null)) {
                    $structureDiscoveryErrors[] = 'Regional PI order references structure ' . $structureId
                        . ', but neither linked character could resolve it: '
                        . ($lastStructureError ?: 'no usable existing structure token');
                }
            }

            $systemStructures = array_filter($structures, fn ($structure) => is_array($structure['details'] ?? null)
                && (int) ($structure['details']['solar_system_id'] ?? 0) === $system['system_id']);

            $structureErrors = $structureDiscoveryErrors;
            $structureOrderDiagnostics = [];
            $itemsByTypeId = $items->keyBy(fn ($item) => (int) $item->type_id);
            $checkedStructureIds = array_fill_keys(array_keys($regionalStructureIds), true);
            foreach (array_keys($systemStructures) as $structureId) $checkedStructureIds[$structureId] = true;
            foreach ($systemStructures as $structureId => $details) {
                $structureTokens = array_values(array_unique($details['tokens'] ?? []));
                $details = $details['details'];
                $structureOrdersLoaded = false;
                $lastStructureError = null;
                foreach ($structureTokens as $structureToken) {
                    try {
                        $structureOrders = $this->fetchStructureOrders($structureToken, (int) $structureId);
                        $matchedPiOrders = 0;
                        $unmatchedTypeCounts = [];
                        foreach ($structureOrders as $order) {
                            $typeId = (int) ($order['type_id'] ?? 0);
                            $item = $itemsByTypeId->get($typeId);
                            if (!$item) {
                                $unmatchedTypeCounts[$typeId] = ($unmatchedTypeCounts[$typeId] ?? 0) + 1;
                                continue;
                            }
                            $matchedPiOrders++;
                            $rows[(int) $order['order_id']] = $this->normalizeOrder(
                                $order,
                                $item->item_name,
                                $system,
                                'structure',
                                (string) ($details['name'] ?? ('Structure ' . $structureId)),
                                false
                            );
                        }
                        arsort($unmatchedTypeCounts);
                        $topUnmatchedTypes = array_slice($unmatchedTypeCounts, 0, 8, true);
                        $structureOrderDiagnostics[] = sprintf(
                            '%s [%d]: ESI returned %d orders; %d matched enabled worker_pi types; %d did not match. Top unmatched type IDs: %s.',
                            (string) ($details['name'] ?? ('Structure ' . $structureId)),
                            (int) $structureId,
                            count($structureOrders),
                            $matchedPiOrders,
                            count($structureOrders) - $matchedPiOrders,
                            $topUnmatchedTypes
                                ? implode(', ', array_map(fn ($typeId, $count) => $typeId . ' (' . $count . ')', array_keys($topUnmatchedTypes), array_values($topUnmatchedTypes)))
                                : 'none'
                        );
                        $structureOrdersLoaded = true;
                        break;
                    } catch (Throwable $exception) {
                        $lastStructureError = $exception->getMessage();
                        // The second linked account may have access even if the first token fails.
                    }
                }
                if (!$structureOrdersLoaded) {
                    $structureErrors[] = 'Structure ' . $structureId . ': ' . ($lastStructureError ?: 'no linked character token could read its market.');
                }
            }

            $accessibleStructureErrors = array_merge($coverageErrors, $structureErrors);

            // When the linked character's existing grant cannot expose private orders,
            // retain recently observed owned orders so the price ownership indicator
            // does not silently turn into a competitor/market colour.
            $unavailableCharacterIds = collect($characterContexts)
                ->filter(fn ($context) => empty($context['character_orders_scope_ok']))
                ->map(fn ($context) => (int) ($context['character']->eve_character_id ?? 0))
                ->filter()
                ->all();
            if ($unavailableCharacterIds) {
                $cachedOwnOrders = DB::table('pi_market_orders')
                    ->where('system_id', $system['system_id'])
                    ->whereIn('type_id', $items->pluck('type_id')->all() ?: [0])
                    ->where('is_own_order', true)
                    ->whereIn('character_id', $unavailableCharacterIds)
                    ->where('observed_at', '>=', now()->subDays(7))
                    ->get();
                foreach ($cachedOwnOrders as $cachedOrder) {
                    $rows[(int) $cachedOrder->order_id] = (array) $cachedOrder;
                }
            }

            foreach ($ownOrders as $order) {
                if ((int) ($order['system_id'] ?? 0) !== $system['system_id']) continue;
                $typeId = (int) $order['type_id'];
                $item = $items->first(fn ($candidate) => (int) $candidate->type_id === $typeId);
                if (!$item) continue;
                $locationId = (int) ($order['location_id'] ?? 0);
                $isStructure = $locationId > 1000000000000 || isset($structures[$locationId]);
                if ($isStructure && !isset($systemStructures[$locationId])) {
                    $accessibleStructureErrors[] = 'An active PI order is in a structure that neither linked character can currently read.';
                    continue;
                }
                $rows[(int) $order['order_id']] = $this->normalizeOrder(
                    $order,
                    $item->item_name,
                    $system,
                    $isStructure ? 'structure' : 'npc_station',
                    $isStructure ? (string) ($structures[$locationId]['details']['name'] ?? ('Structure ' . $locationId)) : null,
                    true,
                    (int) $order['_character_id']
                );
            }

            // Resolve NPC station names in one batch so the clickable order book is readable.
            $locationNames = $this->resolveLocationNames(array_values(array_unique(array_filter(array_map(
                fn (array $row) => $row['location_type'] === 'npc_station' ? (int) $row['location_id'] : 0,
                array_values($rows)
            )))));
            foreach ($rows as &$row) {
                if (!$row['location_name']) {
                    $row['location_name'] = $locationNames[(int) $row['location_id']] ?? ('NPC station #' . $row['location_id']);
                }
            }
            unset($row);

            // Replace the live system book only after the regional endpoint completed.
            DB::table('pi_market_orders')->where('system_id', $system['system_id'])->delete();
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('pi_market_orders')->insert($chunk);
            }

            // The regional NPC market request completed successfully. Private structure
            // visibility is tracked separately and must not mark NPC station coverage partial.
            $structureComplete = count($accessibleStructureErrors) === 0;
            $savedRows = array_values($rows);
            $buyCount = count(array_filter($savedRows, fn ($row) => (bool) $row['is_buy_order']));
            $sellCount = count($savedRows) - $buyCount;
            $structureOrderCount = count(array_filter($savedRows, fn ($row) => $row['location_type'] === 'structure'));
            $ownOrderCount = count(array_filter($savedRows, fn ($row) => (bool) $row['is_own_order']));
            $systemOwnOrders = array_filter($ownOrders, fn ($order) => (int) ($order['system_id'] ?? 0) === $system['system_id']);
            $characterOrderAccess = collect($characterContexts)->map(
                fn ($context, $name) => $name . '=' . (!empty($context['character_orders_scope_ok']) && !empty($context['token']) ? 'available' : 'unavailable')
            )->implode(', ');
            $diagnostic = sprintf(
                'Scan counts: %d total saved PI orders (%d buy / %d sell); %d structure PI orders; %d owned orders; %d candidate structures checked; %d active PI character orders returned; %d enabled worker_pi item types; character-order access: %s.',
                count($savedRows),
                $buyCount,
                $sellCount,
                $structureOrderCount,
                $ownOrderCount,
                count($checkedStructureIds),
                count($systemOwnOrders),
                $items->count(),
                $characterOrderAccess
            );
            if ($structureOrderDiagnostics) {
                $diagnostic .= ' Structure fetch details: ' . implode(' | ', $structureOrderDiagnostics);
            }
            $errorMessage = mb_substr(implode("\n", array_filter([
                $diagnostic,
                $accessibleStructureErrors ? implode("\n", array_unique($accessibleStructureErrors)) : null,
            ])), 0, 4000);

            DB::table('pi_market_system_scans')->where('id', $scanId)->update([
                'status' => 'complete',
                'structure_coverage_complete' => $structureComplete,
                'order_count' => count($rows),
                'error_message' => $errorMessage,
                'last_success_at' => now(),
                'updated_at' => now(),
            ]);

            // Do not send an outbid claim when any monitored structure/character data is incomplete.
            if ($structureComplete && $ownOrders) {
                $this->sendOutbidAlerts($system, $rows, $ownOrders, $items);
            }
        } catch (Throwable $exception) {
            DB::table('pi_market_system_scans')->where('id', $scanId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 4000),
                'updated_at' => now(),
            ]);
            report($exception);
        }
    }

    private function sendOutbidAlerts(array $system, array $rows, array $ownOrders, $items): void
    {
        $webhook = (string) (config('services.discord.pi_market_webhook') ?: config('services.discord.contract_webhook', ''));
        $book = collect($rows);
        foreach ($ownOrders as $own) {
            if ((int) ($own['system_id'] ?? 0) !== $system['system_id'] || !($own['is_buy_order'] ?? false)) continue;
            $typeId = (int) $own['type_id'];
            $item = $items->first(fn ($candidate) => (int) $candidate->type_id === $typeId);
            if (!$item) continue;
            $ownId = (int) $own['order_id'];
            $best = $book->filter(fn ($row) => (int) $row['type_id'] === $typeId
                    && (bool) $row['is_buy_order']
                    && !(bool) $row['is_own_order'])
                ->max('price');
            $isOutbid = $best !== null && (float) $best > (float) $own['price'];
            $previous = DB::table('pi_market_alert_states')->where('order_id', $ownId)->first();

            if (!$isOutbid) {
                DB::table('pi_market_alert_states')->updateOrInsert(
                    ['order_id' => $ownId],
                    [
                        'character_id' => (int) $own['_character_id'],
                        'type_id' => $typeId,
                        'system_id' => $system['system_id'],
                        'own_price' => (float) $own['price'],
                        'competing_price' => $best,
                        'is_outbid' => false,
                        'updated_at' => now(),
                        'created_at' => $previous?->created_at ?? now(),
                    ]
                );
                continue;
            }

            $newOutbid = !$previous || !$previous->is_outbid
                || (float) ($previous->competing_price ?? 0) < (float) $best
                || (float) ($previous->own_price ?? 0) !== (float) $own['price'];
            if (!$newOutbid || $webhook === '') continue;

            $response = Http::asJson()->withoutRedirecting()->timeout(10)->post($webhook, [
                'allowed_mentions' => ['parse' => []],
                'embeds' => [[
                    'title' => 'PI buy order outbid',
                    'description' => $item->item_name . ' in ' . $system['name'],
                    'color' => 15158332,
                    'fields' => [
                        ['name' => 'Character', 'value' => $this->characterName((int) $own['_character_id']), 'inline' => true],
                        ['name' => 'Your buy price', 'value' => number_format((float) $own['price'], 2) . ' ISK', 'inline' => true],
                        ['name' => 'Best competing buy', 'value' => number_format((float) $best, 2) . ' ISK', 'inline' => true],
                        ['name' => 'Difference', 'value' => number_format((float) $best - (float) $own['price'], 2) . ' ISK', 'inline' => true],
                    ],
                    'timestamp' => now()->toIso8601String(),
                ]],
            ]);

            if ($response->successful()) {
                DB::table('pi_market_alert_states')->updateOrInsert(
                    ['order_id' => $ownId],
                    [
                        'character_id' => (int) $own['_character_id'],
                        'type_id' => $typeId,
                        'system_id' => $system['system_id'],
                        'own_price' => (float) $own['price'],
                        'competing_price' => (float) $best,
                        'last_notified_at' => now(),
                        'is_outbid' => true,
                        'created_at' => $previous?->created_at ?? now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }

    private function characterName(int $characterId): string
    {
        return (string) (EveCharacter::where('eve_character_id', $characterId)->value('name') ?? ('Character ' . $characterId));
    }

    private function resolveSystems(): array
    {
        $response = $this->publicClient()->post('https://esi.evetech.net/latest/universe/ids/', self::SYSTEM_NAMES)->throw()->json();
        $ids = [];
        foreach ($response['systems'] ?? [] as $system) {
            $ids[mb_strtoupper((string) $system['name'])] = (int) $system['id'];
        }

        $resolved = [];
        foreach (self::SYSTEM_NAMES as $name) {
            $id = $ids[$name] ?? null;
            if (!$id) throw new RuntimeException('EVE could not resolve solar system ' . $name . '.');
            $system = $this->publicClient()->get("https://esi.evetech.net/latest/universe/systems/{$id}/")->throw()->json();
            $constellationId = (int) ($system['constellation_id'] ?? 0);
            $constellation = $this->publicClient()->get("https://esi.evetech.net/latest/universe/constellations/{$constellationId}/")->throw()->json();
            $regionId = (int) ($constellation['region_id'] ?? 0);
            if (!$regionId) throw new RuntimeException('EVE did not return a region for ' . $name . '.');
            $resolved[] = ['name' => $name, 'system_id' => $id, 'region_id' => $regionId];
            DB::table('pi_market_system_scans')->where('system_name', $name)->update([
                'system_id' => $id,
                'region_id' => $regionId,
                'updated_at' => now(),
            ]);
        }

        return $resolved;
    }

    private function fetchKnownMarketStructures(array $systemIds): array
    {
        $systemIds = array_fill_keys(array_map('intval', $systemIds), true);

        $index = Cache::remember('eve-ref-structure-market-index-v2', now()->addHours(6), function (): array {
            $response = Http::withHeaders([
                'User-Agent' => config('buyback.eve_user_agent'),
            ])->acceptJson()->timeout(90)->retry(2, 500)
                ->get('https://data.everef.net/structures/structures-latest.v2.json')
                ->throw()
                ->json();

            if (!is_array($response)) {
                throw new RuntimeException('EVE Ref returned an invalid structure index.');
            }

            $structures = [];
            foreach ($response as $id => $structure) {
                if (!is_array($structure) || empty($structure['is_market_structure'])) {
                    continue;
                }

                $structureId = (int) ($structure['structure_id'] ?? $id);
                $systemId = (int) ($structure['solar_system_id'] ?? 0);
                if ($structureId > 0 && $systemId > 0) {
                    $structures[$structureId] = ['solar_system_id' => $systemId];
                }
            }

            return $structures;
        });

        return array_filter(
            $index,
            fn ($structure) => isset($systemIds[(int) ($structure['solar_system_id'] ?? 0)])
        );
    }

    private function fetchStructureDetails(string $token, int $structureId): array
    {
        return $this->characterClient($token)->get("https://esi.evetech.net/latest/universe/structures/{$structureId}/")->throw()->json();
    }

    private function fetchStructureOrders(string $token, int $structureId): array
    {
        $client = $this->characterClient($token);
        $pages = 1;
        $orders = [];
        for ($page = 1; $page <= $pages; $page++) {
            $response = $client->get("https://esi.evetech.net/latest/markets/structures/{$structureId}/", ['page' => $page])->throw();
            $pages = min(1000, max(1, (int) $response->header('X-Pages', 1)));
            foreach ($response->json() ?? [] as $order) {
                $orders[] = $order;
            }
            usleep(100000);
        }
        return $orders;
    }

    private function fetchRegionalOrders(int $regionId, int $typeId): array
    {
        $client = $this->publicClient();
        $pages = 1;
        $orders = [];
        for ($page = 1; $page <= $pages; $page++) {
            $response = $client->get("https://esi.evetech.net/latest/markets/{$regionId}/orders/", [
                'order_type' => 'all',
                'type_id' => $typeId,
                'page' => $page,
            ])->throw();
            $pages = min(1000, max(1, (int) $response->header('X-Pages', 1)));
            foreach ($response->json() ?? [] as $order) $orders[] = $order;
            usleep(100000);
        }
        return $orders;
    }

    private function resolveLocationNames(array $locationIds): array
    {
        $names = [];
        foreach (array_chunk($locationIds, 1000) as $chunk) {
            try {
                $response = $this->publicClient()->post('https://esi.evetech.net/latest/universe/names/', $chunk)->throw()->json();
                foreach ($response ?? [] as $row) {
                    if (isset($row['id'], $row['name'])) $names[(int) $row['id']] = (string) $row['name'];
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        return $names;
    }

    private function fetchCharacterOrders(string $token, EveCharacter $character): array
    {
        $response = $this->characterClient($token)
            ->get('https://esi.evetech.net/latest/characters/' . (int) $character->eve_character_id . '/orders/')
            ->throw();
        return $response->json() ?? [];
    }

    private function normalizeOrder(array $order, string $itemName, array $system, string $locationType, ?string $locationName, bool $isOwn, ?int $characterId = null): array
    {
        $issued = null;
        if (!empty($order['issued'])) {
            try {
                $issued = Carbon::parse($order['issued'])->utc()->toDateTimeString();
            } catch (Throwable) {
                $issued = null;
            }
        }
        return [
            'order_id' => (int) $order['order_id'],
            'type_id' => (int) $order['type_id'],
            'item_name' => $itemName,
            'system_id' => $system['system_id'],
            'system_name' => $system['name'],
            'location_id' => (int) ($order['location_id'] ?? 0),
            'location_name' => $locationName,
            'location_type' => $locationType,
            'is_buy_order' => (bool) ($order['is_buy_order'] ?? false),
            'price' => (float) ($order['price'] ?? 0),
            'volume_remain' => max(0, (int) ($order['volume_remain'] ?? 0)),
            'issued_at' => $issued,
            'duration' => isset($order['duration']) ? (int) $order['duration'] : null,
            'order_range' => isset($order['range']) ? (string) $order['range'] : null,
            'min_volume' => isset($order['min_volume']) ? (int) $order['min_volume'] : null,
            'character_id' => $characterId,
            'is_own_order' => $isOwn,
            'observed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function validAccessToken(EveCharacter $character): string
    {
        if ($character->access_token && $character->token_expires_at && $character->token_expires_at->isFuture()) {
            return $character->access_token;
        }
        if (!$character->refresh_token) throw new RuntimeException($character->name . ' must be re-authorized with EVE SSO.');

        $tokens = Http::asForm()->withBasicAuth(
            (string) config('services.eve.client_id'),
            (string) config('services.eve.client_secret')
        )->post('https://login.eveonline.com/v2/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $character->refresh_token,
        ])->throw()->json();

        $character->forceFill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $character->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 1200)),
        ])->save();

        return (string) $tokens['access_token'];
    }

    private function publicClient()
    {
        return Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(25)->retry(2, 400);
    }

    private function characterClient(string $token)
    {
        return $this->publicClient()->withToken($token);
    }
}
