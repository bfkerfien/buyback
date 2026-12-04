<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>PI Market · EveBuyback</title>
    <style>
        :root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#071018;color:#eaf7f8}
        *{box-sizing:border-box}
        body{margin:0;padding:20px;background:radial-gradient(ellipse at 12% 8%,rgba(29,185,205,.16),transparent 34%),linear-gradient(135deg,#071018,#0a1821 54%,#080f16);min-height:100vh}
        main{max-width:1500px;margin:auto}
        .panel{background:rgba(16,30,39,.94);border:1px solid #294a56;border-radius:12px;padding:18px;margin:16px 0}
        h1,h2{margin:0 0 8px;color:#f1fbfc}
        .muted{color:#9bb5bf;font-size:13px;line-height:1.6}
        .character-row,.system-row,.tier-tabs{display:flex;gap:9px;flex-wrap:wrap;align-items:center}
        .status-pill{padding:6px 9px;border-radius:7px;border:1px solid #49616b;font-size:12px}
        .status-good{color:#9fe7b0;border-color:#477b59}.status-bad{color:#ffb5a5;border-color:#92504b}.status-warn{color:#ffd28a;border-color:#896d3e}
        .tier-tabs{margin:16px 0}
        button{background:#ff9b45;color:#111820;border:0;border-radius:8px;padding:9px 13px;font-weight:800;cursor:pointer}
        button:hover{background:#ffb36d}
        .tier-tab{background:#102630;color:#dffaff;border:1px solid #315665}
        .tier-tab[aria-selected=true]{background:linear-gradient(110deg,#62d9e9,#ffad58);color:#071018;border-color:#ffad58}
        .table-wrap{overflow:auto}
        table{width:100%;min-width:1000px;border-collapse:collapse;font-size:13px}
        th,td{padding:10px 11px;border-bottom:1px solid #294a56;text-align:left}
        th{background:#0b1820;color:#a9c8d1;font-size:11px;text-transform:uppercase;letter-spacing:.05em}
        .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
        .price-link{background:none;color:#8de4a8;padding:0;border:0;text-decoration:underline;font:inherit;font-weight:800}
        .price-link.buy-own-best{color:#9ed9ff}
        .price-link.buy-own-outbid{color:#ff8f8f}
        .price-link.sell{color:#8de4a8}
        .price-link.sell.sell-own-best{color:#9ed9ff}
        .price-comparison{display:inline-block;margin-left:5px;font-size:11px;font-weight:700;white-space:nowrap;color:#a9c8d1}
        .price-comparison.below-jita{color:#8de4a8}
        .price-comparison.above-jita{color:#ffbd83}
        .price-comparison.unavailable{color:#78909a}
        .price-link:disabled{color:#78909a;text-decoration:none;cursor:default}
        tr:hover{background:rgba(98,217,233,.045)}
        .empty{padding:20px;text-align:center;color:#9bb5bf}
        .modal{position:fixed;inset:0;background:rgba(0,0,0,.72);display:none;align-items:center;justify-content:center;padding:18px;z-index:1000}
        .modal.open{display:flex}
        .modal-card{width:min(1350px,100%);max-height:88vh;overflow:auto;background:#0b1820;border:1px solid #42616c;border-radius:14px;padding:18px;box-shadow:0 20px 60px #000}
        .modal-head{display:flex;justify-content:space-between;gap:12px;align-items:center}
        .close{background:#29414b;color:#fff}
        .notice{margin:12px 0;padding:10px 12px;border-radius:8px;background:#132a35;border:1px solid #315665;color:#c8e2e8;font-size:13px}
        .order-own{color:#8de4a8;font-weight:800}
        @media(max-width:650px){body{padding:10px}.panel{padding:12px}}
    </style>
</head>
<body>
<main>
    @include('partials.site-header')
    <section class="panel">
        <div class="modal-head"><h1>PI Market</h1><button type="button" id="pi-market-refresh">Refresh Scan</button></div>
        <p class="muted" id="pi-market-refresh-status">Refresh the PI order scan on demand.</p>
        <p class="muted">Live PI buy and sell orders for P1–P4 across BKG-Q2, AH-B84 and 3T7-M8. The dedicated PI Market worker scans regional NPC station orders and player structures accessible to the linked characters.</p>
        <div class="character-row">
            @foreach($characters as $character)
                <span class="status-pill {{ $character['ready'] ? 'status-good' : 'status-bad' }}">
                    {{ $character['name'] }}:
                    @if(!$character['linked'])
                        Not linked
                    @elseif($character['missing_scopes'])
                        Re-link required
                    @else
                        ESI access ready
                    @endif
                </span>
            @endforeach
        </div>
        @foreach($characters as $character)
            @if(!$character['ready'])
                <div class="notice">{{ $character['name'] }} does not currently have the existing market access needed for a complete PI Market scan. Buyback will not request additional EVE permissions.</div>
            @endif
        @endforeach
        <div class="system-row" style="margin-top:14px">
            @foreach($systems as $system)
                <span class="status-pill {{ $system->status === 'complete' ? 'status-good' : ($system->status === 'partial' ? 'status-warn' : 'status-bad') }}">
                    {{ $system->system_name }} · {{ ucfirst($system->status) }}{{ !$system->structure_coverage_complete ? ' · Structures limited' : '' }}
                    @if($system->scanned_at) · {{ \Illuminate\Support\Carbon::parse($system->scanned_at)->format('H:i:s') }} UTC @endif
                </span>
                @if($system->error_message)
                    <details style="flex-basis:100%;margin:2px 0 8px 4px">
                        <summary class="muted" style="cursor:pointer">{{ $system->system_name }} scan details</summary>
                        <pre class="muted" style="white-space:pre-wrap;overflow-wrap:anywhere;background:#09151c;border:1px solid #294a56;border-radius:8px;padding:10px;margin-top:8px">{{ $system->error_message }}</pre>
                    </details>
                @endif
            @endforeach
        </div>
        <p class="muted" style="margin-top:12px">The grid shows the best price in each monitored system. Click any price to open every public buy or sell order for that item across the Branch region. Private player-structure orders are shown only where the linked characters already have access.</p>
        <p class="muted">The percentage beside each price compares it with the same current Jita buy-price depth used by appraisals. A negative percentage means the local price is below Jita buy; a positive percentage means it is above. A dash means no current Jita reference is stored.</p>
    </section>

    <section class="panel">
        <div class="tier-tabs" role="tablist" aria-label="PI commodity tier">
            @foreach(['P1','P2','P3','P4'] as $tier)
                <button type="button" class="tier-tab" data-tier-tab="{{ $tier }}" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $tier }} <span class="muted">({{ count($tiers[$tier] ?? []) }})</span></button>
            @endforeach
        </div>
        @foreach(['P1','P2','P3','P4'] as $tier)
            <div data-tier-panel="{{ $tier }}" @if(!$loop->first) hidden @endif>
                <h2>{{ $tier }} commodities</h2>
                @if(empty($tiers[$tier]))
                    <div class="empty">No {{ $tier }} commodities are currently present in worker_pi. Run the worker-list synchronization after importing PI schematics.</div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th rowspan="2">Commodity</th>
                                    @foreach($systems as $system)
                                        <th colspan="2">{{ $system->system_name }}</th>
                                    @endforeach
                                </tr>
                                <tr>
                                    @foreach($systems as $system)
                                        <th class="num">Best buy</th><th class="num">Best sell</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tiers[$tier] as $item)
                                    <tr>
                                        <td>{{ $item['name'] }}</td>
                                        @foreach($systems as $system)
                                            @php($cell = $market[$tier][$item['type_id']][$system->system_name] ?? ['buy'=>null,'sell'=>null,'buy_count'=>0,'sell_count'=>0,'jita_buy'=>null])
                                            @php($jitaBuy = $cell['jita_buy'] ?? null)
                                            @php($buyDelta = $cell['buy'] !== null && $jitaBuy !== null && $jitaBuy > 0 ? (($cell['buy'] - $jitaBuy) / $jitaBuy) * 100 : null)
                                            @php($sellDelta = $cell['sell'] !== null && $jitaBuy !== null && $jitaBuy > 0 ? (($cell['sell'] - $jitaBuy) / $jitaBuy) * 100 : null)
                                            <td class="num">
                                                @if($cell['buy'] !== null)
                                                    <button class="price-link {{ ($cell['buy_ownership'] ?? 'market') === 'own_best' ? 'buy-own-best' : ((($cell['buy_ownership'] ?? 'market') === 'own_outbid') ? 'buy-own-outbid' : '') }}" type="button" data-order-system="{{ $system->system_id }}" data-order-type="{{ $item['type_id'] }}" data-order-side="buy" title="{{ $cell['buy_count'] }} buy orders · {{ number_format($cell['buy_volume']) }} units">{{ number_format($cell['buy'], 2) }} ISK</button>
                                                    @if($buyDelta !== null)
                                                        <span class="price-comparison {{ $buyDelta < 0 ? 'below-jita' : ($buyDelta > 0 ? 'above-jita' : '') }}" title="Compared with Jita buy at {{ number_format($jitaBuy, 2) }} ISK">{{ $buyDelta > 0 ? '+' : '' }}{{ number_format($buyDelta, 1) }}%</span>
                                                    @else
                                                        <span class="price-comparison unavailable" title="No current appraisal Jita buy reference">—</span>
                                                    @endif
                                                @else
                                                    <button class="price-link" type="button" disabled>No buy</button>
                                                @endif
                                            </td>
                                            <td class="num">
                                                @if($cell['sell'] !== null)
                                                    <button class="price-link sell {{ ($cell['sell_ownership'] ?? 'market') === 'own_best' ? 'sell-own-best' : '' }}" type="button" data-order-system="{{ $system->system_id }}" data-order-type="{{ $item['type_id'] }}" data-order-side="sell" title="{{ $cell['sell_count'] }} sell orders · {{ number_format($cell['sell_volume']) }} units">{{ number_format($cell['sell'], 2) }} ISK</button>
                                                    @if($sellDelta !== null)
                                                        <span class="price-comparison {{ $sellDelta < 0 ? 'below-jita' : ($sellDelta > 0 ? 'above-jita' : '') }}" title="Compared with Jita buy at {{ number_format($jitaBuy, 2) }} ISK">{{ $sellDelta > 0 ? '+' : '' }}{{ number_format($sellDelta, 1) }}%</span>
                                                    @else
                                                        <span class="price-comparison unavailable" title="No current appraisal Jita buy reference">—</span>
                                                    @endif
                                                @else
                                                    <button class="price-link sell" type="button" disabled>No sell</button>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
    </section>
</main>

<div class="modal" id="pi-order-modal" role="dialog" aria-modal="true" aria-labelledby="pi-order-title">
    <div class="modal-card">
        <div class="modal-head">
            <div><h2 id="pi-order-title">Market orders</h2><div class="muted" id="pi-order-subtitle"></div></div>
            <button class="close" type="button" id="pi-order-close">Close</button>
        </div>
        <div class="notice" id="pi-order-coverage"></div>
        <div class="tier-tabs"><button type="button" class="tier-tab" id="pi-show-buys" aria-selected="true">Buy Orders</button><button type="button" class="tier-tab" id="pi-show-sells" aria-selected="false">Sell Orders</button></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th class="num">Price</th><th class="num">Volume</th><th>Location</th><th>Solar System</th><th>Range</th><th>Issued</th><th>Owner</th></tr></thead>
                <tbody id="pi-order-rows"><tr><td colspan="7" class="empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<script>
(() => {
    const orderUrlTemplate = @json($orderUrl);
    const refreshUrl = @json(route('admin.pi-market.refresh'));
    const refreshButton = document.getElementById('pi-market-refresh');
    const refreshStatus = document.getElementById('pi-market-refresh-status');
    refreshButton.addEventListener('click', async () => {
        refreshButton.disabled = true; refreshButton.textContent = 'Queueing…';
        try {
            const response = await fetch(refreshUrl, {method:'POST', headers:{Accept:'application/json', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content}, credentials:'same-origin'});
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'Unable to queue scan.');
            refreshStatus.textContent = payload.message + ' Reload this page after the worker completes to see refreshed prices.';
        } catch (error) { refreshStatus.textContent = error instanceof Error ? error.message : 'Unable to queue scan.'; }
        finally { refreshButton.disabled = false; refreshButton.textContent = 'Refresh Scan'; }
    });
    const modal = document.getElementById('pi-order-modal');
    const rows = document.getElementById('pi-order-rows');
    const subtitle = document.getElementById('pi-order-subtitle');
    const coverage = document.getElementById('pi-order-coverage');
    let loadedOrders = [];
    let activeSide = 'buy';
    const renderOrderSide = () => {
        rows.replaceChildren();
        const orders = loadedOrders.filter(order => activeSide === 'buy' ? order.is_buy_order : !order.is_buy_order);
        if (!orders.length) { const tr=document.createElement('tr'); const td=document.createElement('td'); td.colSpan=7; td.className='empty'; td.textContent='No orders in the Branch region for this side.'; tr.appendChild(td); rows.appendChild(tr); return; }
        orders.forEach(order => {
            const tr=document.createElement('tr');
            const range = order.range === 'station' ? 'Station' : (order.range === 'solarsystem' ? 'Solar system' : (order.range || '—'));
            const values=[Number(order.price).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})+' ISK',Number(order.volume_remain).toLocaleString('en-US'),order.location_name || 'Market location',order.system_name || 'Unknown system',range,order.issued ? new Date(order.issued).toLocaleString() : '—',order.is_own_order ? 'Your order' : 'Market'];
            values.forEach((value,index)=>{const td=document.createElement('td');td.textContent=value;if(index<2)td.className='num';if(index===6&&order.is_own_order)td.className='order-own';tr.appendChild(td);});
            rows.appendChild(tr);
        });
    };
    document.getElementById('pi-show-buys').addEventListener('click',()=>{activeSide='buy';document.getElementById('pi-show-buys').setAttribute('aria-selected','true');document.getElementById('pi-show-sells').setAttribute('aria-selected','false');renderOrderSide();});
    document.getElementById('pi-show-sells').addEventListener('click',()=>{activeSide='sell';document.getElementById('pi-show-buys').setAttribute('aria-selected','false');document.getElementById('pi-show-sells').setAttribute('aria-selected','true');renderOrderSide();});
    const close = () => modal.classList.remove('open');
    document.getElementById('pi-order-close').addEventListener('click', close);
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });

    document.querySelectorAll('[data-tier-tab]').forEach((tab) => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('[data-tier-tab]').forEach((other) => other.setAttribute('aria-selected', String(other === tab)));
            document.querySelectorAll('[data-tier-panel]').forEach((panel) => { panel.hidden = panel.dataset.tierPanel !== tab.dataset.tierTab; });
        });
    });

    document.querySelectorAll('[data-order-system]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = orderUrlTemplate
                .replace('__SYSTEM__', encodeURIComponent(button.dataset.orderSystem))
                .replace('__TYPE__', encodeURIComponent(button.dataset.orderType));
            modal.classList.add('open');
            rows.innerHTML = '<tr><td colspan="7" class="empty">Loading Branch regional market orders…</td></tr>';
            subtitle.textContent = 'Loading item and system…';
            coverage.textContent = '';
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'Unable to load market orders.');
                subtitle.textContent = payload.item + ' · ' + payload.region + ' region · selected price: ' + payload.system;
                coverage.textContent = payload.structure_coverage_complete
                    ? 'Complete scan: NPC station orders and all structures accessible to the linked characters.'
                    : 'Branch regional NPC orders loaded. Some player-structure orders may be unavailable because the linked characters do not have existing access.';
                rows.replaceChildren();
                loadedOrders = payload.orders || [];
                activeSide = button.dataset.orderSide;
                document.getElementById('pi-show-buys').setAttribute('aria-selected', String(activeSide === 'buy'));
                document.getElementById('pi-show-sells').setAttribute('aria-selected', String(activeSide === 'sell'));
                renderOrderSide();
            } catch (error) {
                rows.innerHTML = '<tr><td colspan="7" class="empty"></td></tr>';
                rows.querySelector('.empty').textContent = error instanceof Error ? error.message : 'Unable to load market orders.';
            }
        });
    });
})();
</script>
</body>
</html>
