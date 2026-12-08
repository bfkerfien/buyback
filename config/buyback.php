<?php

return [
    // The Jita market region.
    'region_id' => env('BUYBACK_REGION_ID', '10000002'),
    'jita_station_id' => (int) env('BUYBACK_JITA_STATION_ID', 60003760),
    // NPC Price Worker: Vellaine V - Moon 2 - CONCORD Bureau, Lonetrek.
    'npc_price_region_id' => (string) env('BUYBACK_NPC_PRICE_REGION_ID', '10000016'),
    'npc_price_station_id' => (int) env('BUYBACK_NPC_PRICE_STATION_ID', 60012328),
    'npc_price_source' => env('BUYBACK_NPC_PRICE_SOURCE', 'esi-vellaine-5-2-concord-bureau'),
    'esi_compatibility_date' => env('EVE_ESI_COMPATIBILITY_DATE', '2026-11-12'),
    'payout_percent' => (float) env('BUYBACK_PAYOUT_PERCENT', 87),
    'eve_user_agent' => env('EVE_USER_AGENT', ''),
];
