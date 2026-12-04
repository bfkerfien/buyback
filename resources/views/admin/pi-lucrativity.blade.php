<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PI Lucrativity · EveBuyback</title>
    <style>
        :root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#071018;color:#eaf7f8}
        *{box-sizing:border-box}
        body{margin:0;padding:20px;background:radial-gradient(ellipse at 12% 8%,rgba(29,185,205,.16),transparent 34%),linear-gradient(135deg,#071018,#0a1821 54%,#080f16);min-height:100vh}
        main{max-width:1320px;margin:auto}
        .panel{background:rgba(16,30,39,.94);border:1px solid #294a56;border-radius:12px;padding:18px;margin:16px 0}
        h1,h2{margin:0 0 8px;color:#f1fbfc}
        .muted{color:#9bb5bf;font-size:13px;line-height:1.6}
        .toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
        .planet-legend{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:8px}
        .planet-legend-label{font-size:12px;margin-right:2px}
        .planet-badges{display:inline-flex;align-items:center;gap:3px;margin-left:7px;vertical-align:middle}
        .planet-badge{display:inline-grid;place-items:center;width:19px;height:19px;border:1px solid rgba(255,255,255,.3);border-radius:3px;color:#071018;font-size:10px;font-weight:900;line-height:1;flex:0 0 19px}
        .planet-badge--barren{background:#c28b54}
        .planet-badge--gas{background:#75aaff}
        .planet-badge--ice{background:#91e1ed}
        .planet-badge--lava{background:#f07558}
        .planet-badge--oceanic{background:#48c5b7}
        .planet-badge--plasma{background:#d184e9}
        .planet-badge--storm{background:#9ba9ca}
        .planet-badge--temperate{background:#91c95d}
        button{background:#ff9b45;color:#111820;border:0;border-radius:8px;padding:10px 15px;font-weight:800;cursor:pointer}
        button:hover{background:#ffb36d}
        button:disabled{opacity:.6;cursor:wait}
        .status{min-height:22px;margin-top:10px;color:#9bb5bf;font-size:13px}
        .table-wrap{overflow-x:auto}
        table{width:100%;min-width:920px;border-collapse:collapse;font-size:13px}
        th,td{padding:10px 12px;border-bottom:1px solid #294a56}
        th{position:sticky;top:0;background:#0b1820;color:#a9c8d1;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.06em}
        .number{text-align:right;font-variant-numeric:tabular-nums}
        tbody tr:hover{background:rgba(98,217,233,.05)}
        tbody tr[data-p1-type-id]{cursor:pointer}
        tbody tr[data-p1-type-id]:focus{outline:2px solid #62d9e9;outline-offset:-2px}
        .recipe-detail-cell{background:#0b1820;padding:16px}
        .recipe-detail-cell h2{font-size:16px;margin:0 0 8px}
        .recipe-table{min-width:1100px;margin-top:12px}
        .recipe-table th,.recipe-table td{white-space:normal}
        .selected-input{color:#8de4a8;font-weight:700}
        .negative{color:#ffacac;font-weight:700}
        .price{color:#8de4a8;font-weight:700}
        .empty{padding:18px;color:#9bb5bf;text-align:center}
        .footnote{margin-top:12px}
        @media(max-width:650px){body{padding:10px}.panel{padding:13px}}
    </style>
</head>
<body>
<main>
    @include('partials.site-header')

    <section class="panel">
        <div class="toolbar">
            <div>
                <h1>PI Lucrativity</h1>
                <div class="muted">P1 commodity prices and market depth at Jita IV - Moon 4. Sorted by highest Jita buy price first. Click a P1 to see its P2 recipes.</div>
                <div class="planet-legend" aria-label="Planet type legend">
                    <span class="muted planet-legend-label">Planet types:</span>
                    @foreach($planetLegend as $planet)
                        <span class="planet-badge planet-badge--{{ $planet['key'] }}" title="{{ $planet['name'] }} planet" aria-label="{{ $planet['name'] }} planet">{{ $planet['letter'] }}</span>
                    @endforeach
                </div>
            </div>
            <form id="pi-lucrativity-refresh" method="post" action="{{ route('admin.pi-lucrativity.refresh') }}">
                @csrf
                <button id="pi-lucrativity-refresh-button" type="submit">Refresh P1 market data</button>
            </form>
        </div>
        <div id="pi-lucrativity-status" class="status" role="status" aria-live="polite">
            @if($latestRun)
                Latest refresh: {{ ucfirst(str_replace('_', ' ', $latestRun->status)) }}
                @if($latestRun->finished_at) · {{ \Illuminate\Support\Carbon::parse($latestRun->finished_at)->format('M j, Y H:i:s') }} @endif
                @if($latestRun->status === 'running' || $latestRun->status === 'queued') · {{ number_format((int) $latestRun->processed_count) }}/{{ number_format((int) $latestRun->product_count) }} products @endif
            @else
                No P1 market query has been run yet. Press Refresh to queue one on Worker 4.
            @endif
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>P1 commodity</th>
                        <th class="number">Jita buy</th>
                        <th class="number">Buy order volume</th>
                        <th class="number">Jita sell</th>
                        <th class="number">Sell order volume</th>
                        <th class="number">Forge daily volume</th>
                        <th>Market day</th>
                        <th>Queried</th>
                    </tr>
                </thead>
                <tbody id="pi-lucrativity-rows">
                    @foreach($rows as $row)
                        <tr data-p1-type-id="{{ $row['type_id'] }}" tabindex="0" aria-expanded="false" aria-label="Show P2 recipes using {{ $row['name'] }}">
                            <td>{{ $row['name'] }}
                                @if($row['planet_types'])
                                    <span class="planet-badges" aria-label="Available planet types">
                                        @foreach($row['planet_types'] as $planet)
                                            <span class="planet-badge planet-badge--{{ $planet['key'] }}" title="{{ $planet['name'] }} planet" aria-label="{{ $planet['name'] }} planet">{{ $planet['letter'] }}</span>
                                        @endforeach
                                    </span>
                                @endif
                            </td>
                            <td class="number price">{{ $row['buy_price'] !== null ? number_format($row['buy_price'], 2) . ' ISK' : '—' }}</td>
                            <td class="number">{{ $row['buy_volume'] !== null ? number_format($row['buy_volume']) : '—' }}</td>
                            <td class="number">{{ $row['sell_price'] !== null ? number_format($row['sell_price'], 2) . ' ISK' : '—' }}</td>
                            <td class="number">{{ $row['sell_volume'] !== null ? number_format($row['sell_volume']) : '—' }}</td>
                            <td class="number">{{ $row['daily_volume'] !== null ? number_format($row['daily_volume']) : '—' }}</td>
                            <td>{{ $row['daily_volume_date'] ?? '—' }}</td>
                            <td>{{ $row['observed_at'] ? \Illuminate\Support\Carbon::parse($row['observed_at'])->format('M j H:i:s') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted footnote">Buy and sell order volumes are the remaining Jita IV - Moon 4 station order quantities. Daily traded volume is Forge region-wide, from the most recent completed ESI market-history day. Use the button to query all published P1 commodities; Worker 4 refreshes this table without reloading the page.</p>
    </section>
</main>
<script>
(() => {
    const form = document.getElementById('pi-lucrativity-refresh');
    const button = document.getElementById('pi-lucrativity-refresh-button');
    const status = document.getElementById('pi-lucrativity-status');
    const body = document.getElementById('pi-lucrativity-rows');
    const numberFormat = new Intl.NumberFormat('en-US');
    const priceFormat = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const formatIsk = (value) => value == null ? 'Unavailable' : `${priceFormat.format(value)} ISK`;
    let pollTimer = null;

    const setStatus = (message, color = '#9bb5bf') => {
        status.textContent = message;
        status.style.color = color;
    };

    const formatObservedAt = (value) => {
        if (!value) return '—';
        const date = new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`);
        return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
    };

    const appendPlanetBadges = (container, planets) => {
        if (!Array.isArray(planets) || planets.length === 0) return;
        const badges = document.createElement('span');
        badges.className = 'planet-badges';
        badges.setAttribute('aria-label', 'Available planet types');
        planets.forEach((planet) => {
            const badge = document.createElement('span');
            badge.className = `planet-badge planet-badge--${planet.key}`;
            badge.textContent = planet.letter;
            badge.title = `${planet.name} planet`;
            badge.setAttribute('aria-label', `${planet.name} planet`);
            badges.appendChild(badge);
        });
        container.append(' ', badges);
    };

    const renderRows = (rows) => {
        body.replaceChildren();
        rows.forEach((row) => {
            const tr = document.createElement('tr');
            tr.dataset.p1TypeId = row.type_id;
            tr.tabIndex = 0;
            tr.setAttribute('aria-expanded', 'false');
            tr.setAttribute('aria-label', `Show P2 recipes using ${row.name}`);
            const values = [
                [row.name, ''],
                [row.buy_price == null ? '—' : `${priceFormat.format(row.buy_price)} ISK`, 'number price'],
                [row.buy_volume == null ? '—' : numberFormat.format(row.buy_volume), 'number'],
                [row.sell_price == null ? '—' : `${priceFormat.format(row.sell_price)} ISK`, 'number'],
                [row.sell_volume == null ? '—' : numberFormat.format(row.sell_volume), 'number'],
                [row.daily_volume == null ? '—' : numberFormat.format(row.daily_volume), 'number'],
                [row.daily_volume_date || '—', ''],
                [formatObservedAt(row.observed_at), ''],
            ];
            values.forEach(([value, className]) => {
                const td = document.createElement('td');
                td.textContent = value;
                if (className) td.className = className;
                if (className === '' && value === row.name) appendPlanetBadges(td, row.planet_types);
                tr.appendChild(td);
            });
            body.appendChild(tr);
        });
    };

    const toggleRecipes = async (row) => {
        const existingDetails = body.querySelector('tr[data-recipe-details]');
        if (existingDetails && existingDetails.dataset.recipeDetails === row.dataset.p1TypeId) {
            existingDetails.remove();
            row.setAttribute('aria-expanded', 'false');
            return;
        }

        if (existingDetails) {
            existingDetails.remove();
            body.querySelectorAll('tr[data-p1-type-id][aria-expanded="true"]').forEach((openRow) => {
                openRow.setAttribute('aria-expanded', 'false');
            });
        }

        row.setAttribute('aria-expanded', 'true');
        const detailRow = document.createElement('tr');
        detailRow.dataset.recipeDetails = row.dataset.p1TypeId;
        const detailCell = document.createElement('td');
        detailCell.colSpan = 8;
        detailCell.className = 'recipe-detail-cell';
        detailCell.textContent = 'Loading P2 recipes…';
        detailRow.appendChild(detailCell);
        row.after(detailRow);

        try {
            const response = await fetch(`{{ url('/admin/pi-lucrativity/types') }}/${row.dataset.p1TypeId}/recipes`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();
            if (!response.ok || !payload.ok) throw new Error(payload.message || 'Could not load P2 recipes.');

            detailCell.replaceChildren();
            const heading = document.createElement('h2');
            heading.textContent = `P2 recipes using ${payload.selected_p1.name}`;
            detailCell.appendChild(heading);
            const recipeTableWrap = document.createElement('div');
            recipeTableWrap.className = 'table-wrap';
            const recipeTable = document.createElement('table');
            recipeTable.className = 'recipe-table';
            const head = document.createElement('thead');
            const headerRow = document.createElement('tr');
            [
                'P1 ingredients per run',
                'P2 produced per run',
                'Sell selected P1 now',
                'Buy other P1s at Jita sell',
                'Sell P2 at Jita buy',
                'Profit over selling P1',
            ].forEach((label) => {
                const th = document.createElement('th');
                th.textContent = label;
                headerRow.appendChild(th);
            });
            head.appendChild(headerRow);
            recipeTable.appendChild(head);
            const recipeBody = document.createElement('tbody');

            if (!payload.recipes.length) {
                const emptyRow = document.createElement('tr');
                const emptyCell = document.createElement('td');
                emptyCell.colSpan = 6;
                emptyCell.className = 'empty';
                emptyCell.textContent = 'No P2 schematic uses this P1 commodity.';
                emptyRow.appendChild(emptyCell);
                recipeBody.appendChild(emptyRow);
            } else {
                payload.recipes.forEach((recipe) => {
                    const recipeRow = document.createElement('tr');
                    const inputsCell = document.createElement('td');
                    recipe.p1_inputs.forEach((input, index) => {
                        if (index > 0) inputsCell.append(' + ');
                        const ingredient = document.createElement('span');
                        ingredient.textContent = `${numberFormat.format(input.quantity)} × ${input.name}`;
                        if (input.selected) ingredient.className = 'selected-input';
                        inputsCell.appendChild(ingredient);
                        appendPlanetBadges(inputsCell, input.planet_types);
                    });
                    const productCell = document.createElement('td');
                    productCell.textContent = `${numberFormat.format(recipe.p2.quantity)} × ${recipe.p2.name}`;
                    const comparison = recipe.comparison;
                    const values = [
                        comparison.selected_p1_sale_value,
                        comparison.other_p1_cost,
                        comparison.p2_sale_value,
                        comparison.extra_vs_selling_selected_p1,
                    ];
                    const comparisonCells = values.map((value) => {
                        const td = document.createElement('td');
                        td.textContent = formatIsk(value);
                        if (value !== null) td.className = 'number';
                        return td;
                    });
                    if (comparison.extra_vs_selling_selected_p1 !== null) {
                        comparisonCells[3].classList.add(comparison.extra_vs_selling_selected_p1 >= 0 ? 'price' : 'negative');
                    }
                    recipeRow.append(inputsCell, productCell, ...comparisonCells);
                    recipeBody.appendChild(recipeRow);
                });
            }

            recipeTable.appendChild(recipeBody);
            recipeTableWrap.appendChild(recipeTable);
            detailCell.appendChild(recipeTableWrap);
            const explanation = document.createElement('p');
            explanation.className = 'muted footnote';
            explanation.textContent = 'Profit over selling P1 = P2 sale proceeds at Jita buy orders − other P1 purchase cost at Jita sell orders − the selected P1’s value at Jita buy orders. This comparison is per production run and excludes taxes and fees.';
            detailCell.appendChild(explanation);
        } catch (error) {
            detailCell.textContent = error instanceof Error ? error.message : 'Could not load P2 recipes.';
            detailCell.style.color = '#ffacac';
        }
    };

    body.addEventListener('click', (event) => {
        const row = event.target.closest('tr[data-p1-type-id]');
        if (row) toggleRecipes(row);
    });
    body.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const row = event.target.closest('tr[data-p1-type-id]');
        if (!row) return;
        event.preventDefault();
        toggleRecipes(row);
    });

    const poll = async (runId) => {
        try {
            const response = await fetch(`{{ url('/admin/pi-lucrativity/runs') }}/${runId}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();
            if (!response.ok || !payload.ok) throw new Error(payload.message || 'Could not read refresh status.');

            renderRows(payload.rows || []);
            const run = payload.run;
            if (run.status === 'queued' || run.status === 'running') {
                setStatus(`Worker 4 ${run.status} · ${numberFormat.format(run.processed_count)} of ${numberFormat.format(run.product_count)} P1 commodities queried.`);
                pollTimer = window.setTimeout(() => poll(runId), 1800);
                return;
            }

            button.disabled = false;
            button.textContent = 'Refresh P1 market data';
            const finished = run.finished_at ? ` · ${formatObservedAt(run.finished_at)}` : '';
            if (run.status === 'completed_with_errors') {
                setStatus(`Refresh finished with ${numberFormat.format(run.error_count)} market-data errors${finished}. ${run.error_message || ''}`, '#ffbd75');
            } else if (run.status === 'completed') {
                setStatus(`Refresh complete · ${numberFormat.format(run.processed_count)} P1 commodities queried${finished}.`, '#8de4a8');
            } else {
                setStatus(`Refresh failed. ${run.error_message || 'Worker 4 did not complete the query.'}`, '#ffacac');
            }
        } catch (error) {
            button.disabled = false;
            button.textContent = 'Refresh P1 market data';
            setStatus(error instanceof Error ? error.message : 'Could not refresh P1 market data.', '#ffacac');
        }
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (pollTimer) window.clearTimeout(pollTimer);
        button.disabled = true;
        button.textContent = 'Queueing…';
        setStatus('Sending the P1 market query to Worker 4…');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new FormData(form),
            });
            const payload = await response.json();
            if (!response.ok || !payload.ok) throw new Error(payload.message || 'Could not queue the P1 market query.');
            button.textContent = 'Refreshing…';
            poll(payload.run_id);
        } catch (error) {
            button.disabled = false;
            button.textContent = 'Refresh P1 market data';
            setStatus(error instanceof Error ? error.message : 'Could not queue the P1 market query.', '#ffacac');
        }
    });
})();
</script>
</body>
</html>
