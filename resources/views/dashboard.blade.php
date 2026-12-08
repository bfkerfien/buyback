<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>EveBuyback · Operations</title>
<style>
 :root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#071018;color:#eaf7f8}*{box-sizing:border-box}body{margin:0;padding:24px;background:radial-gradient(2px 2px at 8% 16%,#fff 45%,transparent 60%),radial-gradient(1px 1px at 18% 72%,#67d9e8 45%,transparent 60%),radial-gradient(1px 1px at 29% 38%,#fff 45%,transparent 60%),radial-gradient(2px 2px at 43% 82%,#67d9e8 45%,transparent 60%),radial-gradient(1px 1px at 57% 14%,#fff 45%,transparent 60%),radial-gradient(1px 1px at 69% 55%,#fff 45%,transparent 60%),radial-gradient(2px 2px at 83% 27%,#67d9e8 45%,transparent 60%),radial-gradient(1px 1px at 94% 78%,#fff 45%,transparent 60%),radial-gradient(ellipse at 50% -10%,#0d5967 0,transparent 52%),radial-gradient(ellipse at 88% 82%,#3d2512 0,transparent 42%),radial-gradient(ellipse at 8% 90%,#0d2b38 0,transparent 40%),#060d13;min-height:100vh}main{max-width:1200px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:16px}.account-chip{display:flex;align-items:center;gap:9px;padding:5px 11px 5px 6px;border:1px solid #386675;border-radius:999px;background:#09151c;color:#eaf7f8;font-size:13px;font-weight:600;white-space:nowrap}.account-chip img{width:34px;height:34px;display:block;object-fit:cover;border-radius:50%;border:1px solid #68dbea}.muted{color:#9bb5bf;font-size:13px}.panel{background:#101e27;border:1px solid #294a56;border-radius:14px;padding:20px;margin:18px 0}h1{font-size:30px}h2{font-size:19px;margin-top:0}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.stat{background:#09151c;padding:14px;border-radius:10px}.stat strong{display:block;font-size:22px;margin-top:8px}input,select,textarea{width:100%;background:#09151c;color:#eaf7f8;border:1px solid #315665;border-radius:8px;padding:10px;margin:6px 0 12px}textarea{min-height:70px}button{display:inline-block;background:#ff9b45;color:#111820;border:0;border-radius:8px;padding:10px 14px;font-weight:700;cursor:pointer}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #294a56;font-size:13px}.success{color:#ffb45f}.row{display:grid;grid-template-columns:1fr 1fr;gap:14px}form.inline{display:inline}form.inline select{width:auto;max-width:170px;padding:8px}@media(max-width:700px){.grid,.row{grid-template-columns:1fr}body{padding:12px}.top{align-items:flex-start}}
.pricing-settings{margin:18px 0;border:1px solid rgba(91,193,210,.25);border-radius:12px;background:rgba(5,16,23,.42);overflow:hidden}.pricing-settings>summary{cursor:pointer;list-style:none;padding:15px 18px;font-weight:800;color:#9deaf0;display:flex;align-items:center;justify-content:space-between;gap:12px}.pricing-settings>summary::-webkit-details-marker{display:none}.pricing-settings>summary:after{content:'+';font-size:20px;color:#ffb45f}.pricing-settings[open]>summary:after{content:'−'}.pricing-settings-content{padding:0 18px 18px}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:22px 0 16px;border-bottom:1px solid #294a56;padding-bottom:10px}.tab{background:#09151c;color:#c5dbe0;border:1px solid #315665}.tab.active{background:#ff9b45;color:#111820;border-color:#ff9b45}.tab-panel{display:none}.tab-panel.active{display:block}.tab-panel[hidden]{display:none}
.icon-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}.icon-action{width:36px;height:36px;padding:0!important;border:1px solid #315665!important;border-radius:9px!important;background:#102630!important;color:#dffaff!important;box-shadow:none!important;font-size:18px;line-height:1}.icon-action.contract{color:#8de4a8!important}.icon-action.compare{color:#72deef!important}.contracted-label{display:inline-flex;align-items:center;gap:5px;color:#8de4a8;font-size:12px;font-weight:700}.compare-dialog{width:min(900px,94vw);max-height:88vh;overflow:auto;background:#0b1820;color:#eaf7f8;border:1px solid #386675;border-radius:16px;padding:22px;box-shadow:0 24px 100px #000b}.compare-dialog::backdrop{background:#02070bbd}.compare-dialog textarea{width:100%;min-height:190px;background:#07131a;color:#eaf7f8;border:1px solid #315665;border-radius:9px;padding:12px}.comparison-table{width:100%;border-collapse:collapse;margin-top:14px}.comparison-table th,.comparison-table td{padding:9px;border-bottom:1px solid #294a56;text-align:left;font-size:12px}.comparison-status{font-size:12px;font-weight:700}.comparison-status.match{color:#8de4a8}.comparison-status.diff{color:#ff4d5a}.comparison-status.missing{color:#ff927c}.comparison-delta-dot{display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:50%;font-size:10px;font-weight:800;color:#ffe45c;border:1px solid currentColor;white-space:nowrap}.comparison-delta-dot.holo-up{background:#176238}.comparison-delta-dot.holo-down{background:#8a202b}.comparison-delta-dot.market-up{background:#087587}.comparison-delta-dot.market-down{background:#a34c12}.comparison-delta-dot.unavailable{background:#27343a;color:#c3d1d4}.compare-blocks{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:700px){.compare-blocks{grid-template-columns:1fr}}


/* EveBuyback visual system: orbital graphite, ion-cyan and molten amber */
:root{color-scheme:dark;--eb-bg:#071018;--eb-panel:#101e27;--eb-line:#294a56;--eb-cyan:#62d9e9;--eb-amber:#ff9b45;--eb-text:#eaf7f8;--eb-muted:#9bb5bf}
body{position:relative;color:var(--eb-text)!important;background:radial-gradient(ellipse at 12% 8%,rgba(29,185,205,.19),transparent 34%),radial-gradient(ellipse at 88% 14%,rgba(255,137,56,.13),transparent 30%),linear-gradient(135deg,#071018 0%,#0a1821 54%,#080f16 100%)!important;background-attachment:fixed!important}
body:before{content:"";position:fixed;inset:0;pointer-events:none;z-index:0;background-image:linear-gradient(rgba(99,205,220,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(99,205,220,.035) 1px,transparent 1px);background-size:46px 46px;mask-image:linear-gradient(to bottom,black,transparent 88%)}
body>main,body>.wrap{position:relative;z-index:1}
.panel,.feature,.stat,.notice{background:linear-gradient(145deg,rgba(18,36,46,.97),rgba(9,21,29,.97))!important;border-color:rgba(91,193,210,.25)!important;box-shadow:0 18px 48px rgba(0,0,0,.25),inset 0 1px 0 rgba(255,255,255,.035)}
h1,h2{color:#f1fbfc;text-shadow:0 0 24px rgba(78,207,224,.12)}
.muted,.hint,.tag{color:var(--eb-muted)!important}
a{color:var(--eb-cyan)!important}
button{background:linear-gradient(115deg,#ffb45f,#ff793f)!important;color:#101820!important;box-shadow:0 7px 22px rgba(255,127,61,.2);transition:transform .16s ease,filter .16s ease,box-shadow .16s ease}
button:hover{transform:translateY(-1px);filter:brightness(1.08);box-shadow:0 10px 28px rgba(255,127,61,.28)}
.tab{background:linear-gradient(145deg,#122630,#0b1820)!important;color:#c5dbe0!important;border-color:#315665!important;box-shadow:none!important}
.tab.active{background:linear-gradient(110deg,#62d9e9,#ffad58)!important;color:#071018!important;border-color:transparent!important}
input,select,textarea{background:rgba(5,16,23,.88)!important;color:#eaf7f8!important;border-color:#315665!important}
input:focus,select:focus,textarea:focus{outline:2px solid rgba(98,217,233,.35);border-color:#62d9e9!important}
th{color:#9deaf0!important}td{border-color:rgba(91,193,210,.18)!important}
.account-chip{border-color:#386675!important;box-shadow:0 0 22px rgba(55,194,212,.08)}
@media(max-width:650px){body:before{background-size:34px 34px}}
 .eb-logo{display:block;height:auto;max-width:100%;object-fit:contain;filter:drop-shadow(0 0 18px rgba(18,216,242,.18))} .top .eb-logo{flex:0 1 auto} @media(max-width:650px){.eb-logo{max-width:72vw}}
.site-header{display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap;padding:12px 16px;margin:0 0 22px;background:rgba(7,19,27,.94);border:1px solid #315665;border-radius:14px;box-shadow:0 12px 32px rgba(0,0,0,.28);position:relative;z-index:40}.site-brand{display:block;flex:0 1 250px}.site-header .eb-logo{display:block;width:250px;max-width:100%;height:auto}.site-nav{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}.site-nav>a{display:inline-flex;align-items:center;padding:9px 11px;border:1px solid #315665;border-radius:8px;text-decoration:none;color:#dffaff!important;font-size:13px;font-weight:700;background:#102630}.site-nav>a:hover{border-color:#62d9e9;background:#163440}.site-account{color:#9bb5bf;font-size:12px;padding:0 6px}.site-logout{margin:0}.site-logout button{padding:9px 12px;font-size:12px}@media(max-width:700px){.site-header{align-items:flex-start}.site-brand{flex-basis:180px}.site-header .eb-logo{width:180px}.site-nav{justify-content:flex-start;width:100%}}</style><link rel="icon" type="image/png" href="{{ asset('evebuyback-logo.png') }}">
<style>.comparison-manifest-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px;align-items:stretch}.comparison-manifest-grid>.panel{margin:18px 0;min-width:0}.comparison-manifest-grid textarea{min-width:0;resize:vertical}@media(max-width:950px){.comparison-manifest-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:700px){.comparison-manifest-grid{grid-template-columns:1fr}}</style></head><body><main>
@include('partials.site-header')
@php($activeCharacter = $user->characters->sortByDesc('last_authenticated_at')->first())

@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@if($errors->any())<div class="panel">{{ $errors->first() }}</div>@endif

<section class="tab-panel{{ $activeTab === 'tab-appraisals' ? ' active' : '' }}" id="tab-appraisals" role="tabpanel" @if($activeTab !== 'tab-appraisals') hidden @endif>
<section class="panel">
<h2>Buyback instructions</h2>
<ol style="color:#c5dbe0;line-height:1.9;padding-left:24px;margin:0">
<li><strong>Currently accepting:</strong> Ore, Ice, PI Goods, and Exploration Loot only.</li>
<li><strong>Include your appraisal number on the contract.</strong> Reference the appraisal number in the contract description or reference field for faster service. If a contract is rejected, it may be due to the experimental nature of the Buyback evaluation. If you are logged in to the site when this happens, an email will follow. If you prefer not to log in, you can always get that information from me on Discord.</li>
</ol>
</section>
<section class="panel">
<h2>Create an appraisal</h2><p class="muted">Paste item names and quantities from your inventory. Supported formats include EVE tab-separated exports, CSV, and “quantity x item name”.</p><p class="muted">Uncommon items may take a little longer the first time while their Jita price is added to the refresh list. This is expected; there’s no need to worry.</p>
<form method="post" action="{{ route('appraisals.store') }}">@csrf
<label>Origin system (optional)<input name="origin_system" value="{{ old('origin_system') }}" placeholder="Jita, Amarr, etc."></label>
<label>Inventory list<textarea name="inventory" required placeholder="Tritanium&#9;100000&#10;Pyerite&#9;25000&#10;Mexallon&#9;5000">{{ old('inventory') }}</textarea></label>
<button type="submit">Calculate appraisal</button>
</form>
<p class="muted">Quotes are estimates, not accepted contracts or completed payouts. Unrecognized or unpriced items are reported rather than silently valued at zero.</p>
</section>
</section>
<section class="tab-panel{{ $activeTab === 'tab-contracts' ? ' active' : '' }}" id="tab-contracts" role="tabpanel" @if($activeTab !== 'tab-contracts') hidden @endif>
<section class="panel">
<h2>Latest 10 account appraisals</h2>
<p class="muted">Recent appraisals submitted by any EVE character linked to this Buyback account. Deleting an appraisal permanently removes its quote and item details.</p>
<div style="overflow-x:auto"><table><thead><tr><th>Appraisal</th><th>Character</th><th>Origin</th><th>Appraisal type</th><th>Payout</th><th>Created</th><th>Action</th></tr></thead><tbody>
@forelse($accountAppraisals as $appraisal)
<tr>
<td><a href="{{ route('appraisals.show',$appraisal->public_token) }}">#{{ substr($appraisal->public_token,0,12) }}</a></td>
<td>{{ $appraisal->character_name }}</td>
<td>{{ $appraisal->origin_system ?: '—' }}</td>
<td>{{ $appraisal->appraisal_kind === 'ship' ? 'Ship Buyback' : 'Standard' }}</td>
<td>{{ number_format((float)$appraisal->payout_value,2) }} ISK</td>
<td>{{ \Illuminate\Support\Carbon::parse($appraisal->created_at)->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</td>
<td><form class="inline" method="post" action="{{ route('appraisals.destroy',$appraisal->id) }}" onsubmit="return confirm('Permanently delete this appraisal and its item details? This cannot be undone.')">@csrf @method('DELETE')<button type="submit" style="background:#8f3940;color:#fff">Delete</button></form></td>
</tr>
@empty
<tr><td colspan="7">No appraisals have been submitted by characters linked to this account.</td></tr>
@endforelse
</tbody></table></div>
</section>

<section class="panel">
<h2>Latest 10 contracts issued to My Eve Online</h2>
@if($contractCharacter)
<p class="muted">Showing contracts issued by your linked EVE character <strong>{{ $contractCharacter->name }}</strong> to My Eve Online, newest first.</p>
@if($contractBoardStatus !== 'ready')
<p class="muted">{{ $contractBoardMessage }}</p>
@if($contractBoardStatus === 'reauthorize')
<a href="{{ route('login.eve.link') }}">Reauthorize your linked EVE character</a>
@endif
@else
<div style="overflow-x:auto"><table><thead><tr><th>Description</th><th>Date Issued</th><th class="right">Price</th><th>Status</th></tr></thead><tbody>
@forelse($myEveContracts as $contract)
<tr>
<td>{{ $contract['description'] !== '' ? $contract['description'] : '—' }}</td>
<td>{{ !empty($contract['date_issued']) ? \Illuminate\Support\Carbon::parse($contract['date_issued'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }}</td>
<td class="right">{{ number_format((float)$contract['price'],2) }} ISK</td>
<td>{{ $contract['status'] }}</td>
</tr>
@empty
<tr><td colspan="4">No contracts issued to My Eve Online were found for this character.</td></tr>
@endforelse
</tbody></table></div>
@endif
@else
<p class="muted">{{ $contractBoardMessage }}</p>
<a href="{{ route('login.eve.link') }}">Link your EVE character</a>
@endif</section>
</section>
@if($admin)
<section class="tab-panel{{ $activeTab === 'tab-admin' ? ' active' : '' }}" id="tab-admin" role="tabpanel" @if($activeTab !== 'tab-admin') hidden @endif>

<section class="panel">
<h2>Market data status</h2>
<div class="grid">
<div class="stat">Last full Jita price database refresh<strong style="font-size:17px">{{ $lastJitaPriceRefreshAt ? \Illuminate\Support\Carbon::parse($lastJitaPriceRefreshAt)->timezone(config('app.timezone'))->format('M j, Y g:i:s A T') : 'Not recorded yet' }}</strong><div class="muted">This timestamp changes only after a successful full-market refresh, not a single-item refresh.</div></div>
<div class="stat">Item types with Jita orders in last refresh<strong>{{ number_format($lastJitaPriceRefreshCount) }}</strong><div class="muted">Types with live orders at Jita IV - Moon 4 saved during the last completed refresh.</div></div>
<div class="stat">Published EVE catalog types<strong>{{ number_format($catalogPublishedTypeCount) }}</strong><div class="muted">Published item types available to the appraisal engine.</div></div>
</div>
</section>
<section class="panel">
<h2>All appraisals</h2>
<p class="muted">Complete active appraisal queue, including expired appraisals and records hidden by their owners. Archived appraisals remain in the archive section.</p>
<div style="overflow-x:auto"><table><thead><tr><th>Appraisal</th><th>Owner</th><th>Origin</th><th>Offer</th><th>Created</th><th>Actions</th></tr></thead><tbody>
@forelse($adminQuotes as $quote)
<tr>
<td><a href="{{ route('appraisals.show',$quote->public_token) }}">#{{ substr($quote->public_token,0,12) }}</a><div class="muted">{{ $quote->appraisal_kind === 'ship' ? 'Ship hull buyback · per-item payout rule' : 'Standard appraisal' }}</div></td>
<td>{{ $quote->owner_name ?: ($quote->created_by ? 'User '.$quote->created_by : 'Public visitor') }}</td>
<td>{{ $quote->origin_system ?: '—' }}</td>
<td>{{ number_format((float)$quote->payout_value,2) }} ISK</td>
<td>{{ $quote->created_at }}</td>
<td><div class="icon-actions">
@if($quote->contracted_at)
<span class="contracted-label" title="Flagged {{ $quote->contracted_at }}">✓ Contracted</span>
@else
<form class="inline" method="post" action="{{ route('admin.appraisals.contract',$quote->id) }}">@csrf<button class="icon-action contract" type="submit" title="Mark as contracted" aria-label="Mark appraisal as contracted">✓</button></form>
@endif
<button class="icon-action compare-contract" type="button" data-quote-id="{{ $quote->id }}" title="Compare against pasted contract contents" aria-label="Compare appraisal with pasted contract">⇄</button>
<form class="inline" method="post" action="{{ route('admin.appraisals.archive',$quote->id) }}">@csrf<button type="submit" style="padding:7px 9px" onclick="return confirm('Archive this appraisal?')">Archive</button></form>
</div></td>
</tr>
@empty<tr><td colspan="6">No appraisals have been submitted.</td></tr>@endforelse
</tbody></table></div>
</section>
<section class="panel"><h2>Archived appraisals</h2><p class="muted">Archived records remain stored and can be restored at any time. Contracted status is retained when an appraisal is archived.</p><table><thead><tr><th>Quote</th><th>Owner ID</th><th>Origin</th><th>Payout</th><th>Contracted</th><th>Archived</th><th>Action</th></tr></thead><tbody>@forelse($archivedQuotes as $quote)<tr><td><a href="{{ route('appraisals.show',$quote->public_token) }}">{{ substr($quote->public_token,0,14) }}</a></td><td>{{ $quote->created_by ?? '—' }}</td><td>{{ $quote->origin_system ?: '—' }}</td><td>{{ number_format((float)$quote->payout_value,2) }} ISK</td><td>@if($quote->contracted_at)<span class="contracted-label" title="Flagged {{ $quote->contracted_at }}">✓ Contracted</span>@else<span class="muted">Not contracted</span>@endif</td><td>{{ $quote->archived_at }}</td><td><form class="inline" method="post" action="{{ route('admin.appraisals.restore',$quote->id) }}">@csrf<button>Restore</button></form></td></tr>@empty<tr><td colspan="7">No archived appraisals.</td></tr>@endforelse</tbody></table></section>


</section>
<section class="tab-panel{{ $activeTab === 'tab-admin-tools' ? ' active' : '' }}" id="tab-admin-tools" role="tabpanel" @if($activeTab !== 'tab-admin-tools') hidden @endif>
<section class="panel">
<h2>Three scrolling header banners</h2>
<p class="muted">Each row controls one header banner. Position determines its order and style. Active = 1 displays the banner; Active = 0 hides only that banner.</p>
@foreach($banners as $banner)
<form method="post" action="{{ route('admin.banners.update', $banner->position) }}" style="padding:14px 0;border-top:1px solid #294a56">
@csrf
<label>Position
<input type="number" value="{{ $banner->position }}" readonly>
</label>
<label>Message
<textarea name="message" maxlength="2000" required>{{ old('message', $banner->message) }}</textarea>
</label>
<label style="display:flex;align-items:center;gap:10px;margin:0 0 12px">
<input type="hidden" name="active" value="0">
<input type="checkbox" name="active" value="1" @checked((bool)$banner->active) style="width:auto;margin:0">
<span>Active (1 = display, 0 = hidden)</span>
</label>
<button type="submit">Save banner {{ $banner->position }}</button>
</form>
@endforeach
</section>
<section class="panel" id="admin-deploy-panel" data-start-url="{{ route('admin.deploy.start') }}" data-status-url="{{ route('admin.deploy.status') }}" data-status-template="{{ route('admin.deploy.status', ['runId' => '__RUN_ID__']) }}">
<h2>Separate deployments</h2>
<p class="muted">Choose what changed. Website deployments rebuild only the website image and apply database migrations. Worker deployments rebuild the worker image and restart only the selected worker services. Existing database data is preserved.</p>
<input type="hidden" id="admin-deploy-csrf" value="{{ csrf_token() }}">
<div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0">
<button type="button" data-deploy-target="website">Deploy Website</button>
<button type="button" data-deploy-target="workers">Deploy All Workers</button>
<button type="button" data-deploy-target="full" style="border-color:#ffad58">Full Deployment</button>
</div>
<h3>Individual workers</h3>
<div style="display:flex;gap:8px;flex-wrap:wrap">
<button type="button" data-deploy-target="worker_general">General Worker</button>
<button type="button" data-deploy-target="worker_pi">PI Worker</button>
<button type="button" data-deploy-target="worker_ore">Ore Worker</button>
<button type="button" data-deploy-target="worker_npc_price">NPC Price Worker</button>
<button type="button" data-deploy-target="worker_pi_market">PI Market Queue Worker</button>
<button type="button" data-deploy-target="worker_4">Worker 4</button>
<button type="button" data-deploy-target="worker">Queue Worker</button>
<button type="button" data-deploy-target="scheduler">Scheduler</button>
</div>
<span id="admin-deploy-status" class="muted" aria-live="polite" style="display:block;margin-top:12px">Ready.</span>
<pre id="admin-deploy-log" hidden style="max-height:360px;overflow:auto;white-space:pre-wrap;background:#09151c;padding:14px;border-radius:8px;margin-top:14px"></pre>
</section>
<section class="panel" id="discord-bot-deploy">
<h2>Discord moderation bot</h2>
<p class="muted">Builds and restarts only the dedicated Discord moderation bot. The website, database, and existing workers are left running.</p>
<button type="button" data-deploy-target="discord_bot">Deploy Discord Bot</button>
</section>
<section class="panel" id="pricing-lookup" data-url-prefix="{{ url('/admin/pricing-lookup') }}">
<h2>Depth lookup</h2>
<p class="muted">Search for an item, review its current Jita depth and buyback percentage, then save either setting without leaving the selection.</p>
<label for="pricing-lookup-search">Item name</label>
<div style="position:relative"><input id="pricing-lookup-search" type="search" autocomplete="off" placeholder="Start typing an item name…" aria-autocomplete="list" aria-controls="pricing-lookup-suggestions"><div id="pricing-lookup-suggestions" role="listbox" hidden style="position:absolute;top:100%;left:0;right:0;z-index:80;max-height:280px;overflow:auto;background:#09151c;border:1px solid #315665;border-radius:8px;box-shadow:0 12px 30px #000b"></div></div>
<span id="pricing-lookup-search-status" class="muted" aria-live="polite"></span>
<div id="pricing-lookup-selected" hidden style="margin-top:16px">
<div class="grid"><div class="stat">Selected item<strong id="pricing-lookup-item-name">—</strong></div><div class="stat">Current depth<strong id="pricing-lookup-current-depth">—</strong></div><div class="stat">Current payout<strong id="pricing-lookup-current-payout">—</strong></div></div>
<div class="row" style="margin-top:14px">
<section class="panel" style="margin:0"><h3>Change Jita depth</h3><label for="pricing-lookup-depth">Buy depth (units)</label><input id="pricing-lookup-depth" type="number" min="1" max="2000000000" step="1"><button type="button" id="pricing-lookup-save-depth">Save depth</button> <span id="pricing-lookup-depth-status" class="muted" aria-live="polite"></span></section>
<section class="panel" style="margin:0"><h3>Change payout percentage</h3><label for="pricing-lookup-payout">Payout percentage</label><input id="pricing-lookup-payout" type="number" min="0.01" max="999.99" step="0.01"><button type="button" id="pricing-lookup-save-payout">Save percentage</button> <span id="pricing-lookup-payout-status" class="muted" aria-live="polite"></span></section>
</div>
</div>
</section>
<section class="panel" style="border-color:#8f3940!important"><h2>Danger zone · Purge all appraisals</h2><p class="muted">Permanently deletes every appraisal, including active, expired, archived, and contracted appraisal records, plus their saved item lines. Users, EVE characters, contracts, pricing rules, and market data are not deleted.</p><form method="post" action="{{ route('admin.appraisals.purge') }}" onsubmit="return confirm('FINAL WARNING: permanently delete ALL appraisal records and their item details? This cannot be undone.')">@csrf<button type="submit" style="background:#8f3940!important;color:#fff!important">Purge all appraisals</button></form></section>
<section class="panel" style="border-color:#a66b35!important"><h2>Archive cleanup · Purge archived appraisals</h2><p class="muted">Permanently deletes only appraisals currently in the archive and their saved item details. Active and expired non-archived appraisals are not touched.</p><form method="post" action="{{ route('admin.appraisals.purge-archived') }}" onsubmit="return confirm('Permanently delete ONLY archived appraisals and their item details? Active and expired non-archived appraisals will be kept. This cannot be undone.')">@csrf<button type="submit" style="background:#a66b35!important;color:#fff!important">Purge archived appraisals only</button></form></section>
<section class="panel"><h2>Administration</h2><div class="grid"><div class="stat">Registered users<strong>{{ $adminMetrics['users'] }}</strong></div></div>
<details class="pricing-settings"><summary>Standard mineral buyback settings</summary><div class="pricing-settings-content">
<p class="muted">Each mineral's payout percentage is stored in appraisal_payout_rules; this panel also controls its cumulative Jita buy-order quantity. The calculator uses the price at that unit in the live Jita buy book. Save each mineral independently.</p>
@php($standardMineralDepths = ['Tritanium' => 150000000, 'Pyerite' => 30000000, 'Mexallon' => 3000000, 'Isogen' => 2000000, 'Nocxium' => 1000000, 'Zydrine' => 500000, 'Megacyte' => 500000, 'Morphite' => 45000])
<div style="overflow-x:auto"><table><thead><tr><th>Mineral</th><th>Buy percentage</th><th>Jita buy quantity (units)</th><th>Save</th></tr></thead><tbody>
@foreach($mineralTypes as $mineral)
@php($buyPercentKey = 'mineral_buy_percent_'.$mineral->type_id)
@php($buyDepthKey = 'mineral_buy_depth_'.$mineral->type_id)
<tr>
<td><form id="standard-mineral-{{ $mineral->type_id }}" method="post" action="{{ route('admin.mineral-pricing.store') }}">@csrf<input type="hidden" name="type_id" value="{{ $mineral->type_id }}">{{ $mineral->type_name }}</form></td>
<td><input form="standard-mineral-{{ $mineral->type_id }}" aria-label="{{ $mineral->type_name }} buy percentage" name="buy_percent" type="number" min="0.01" max="200" step="0.01" value="{{ $appraisalPayoutRules->get($mineral->type_id)?->payout_percent ?? 87 }}" required style="max-width:130px;margin:0"></td>
<td><input form="standard-mineral-{{ $mineral->type_id }}" aria-label="{{ $mineral->type_name }} Jita cumulative unit depth" name="price_depth" type="number" min="1" step="1" value="{{ $mineralPricingSettings->get($mineral->type_id, 2000) }}" required style="max-width:190px;margin:0"></td>
<td><button form="standard-mineral-{{ $mineral->type_id }}" type="submit">Submit</button></td>
</tr>
@endforeach
</tbody></table></div>
</div></details>
<details class="pricing-settings"><summary>Moon-ore refined material settings</summary><div class="pricing-settings-content">
<p class="muted">Every material found in the SDE refining recipes for moon ores appears here. Its payout percentage is stored in appraisal_payout_rules; this panel also controls its cumulative Jita quantity.</p>
<div style="overflow-x:auto"><table><thead><tr><th>Refined material</th><th>Material group</th><th>Buy percentage</th><th>Jita unit depth</th><th>Save</th></tr></thead><tbody>
@forelse($moonMineralTypes as $material)
@php($buyPercentKey = 'mineral_buy_percent_'.$material->type_id)
@php($buyDepthKey = 'mineral_buy_depth_'.$material->type_id)
<tr>
<td><form id="moon-material-{{ $material->type_id }}" method="post" action="{{ route('admin.mineral-pricing.store') }}">@csrf<input type="hidden" name="type_id" value="{{ $material->type_id }}">{{ $material->type_name }}</form></td>
<td>{{ $material->group_name }}</td>
<td><input form="moon-material-{{ $material->type_id }}" aria-label="{{ $material->type_name }} buy percentage" name="buy_percent" type="number" min="0.01" max="100" step="0.01" value="{{ $appraisalPayoutRules->get($material->type_id)?->payout_percent ?? 87 }}" required style="max-width:130px;margin:0"></td>
<td><input form="moon-material-{{ $material->type_id }}" aria-label="{{ $material->type_name }} Jita cumulative unit depth" name="price_depth" type="number" min="1" step="1" value="{{ $mineralPricingSettings->get($material->type_id, 2000) }}" required style="max-width:190px;margin:0"></td>
<td><button form="moon-material-{{ $material->type_id }}" type="submit">Submit</button></td>
</tr>
@empty<tr><td colspan="5">No moon-ore refining materials found. Confirm the CCP SDE moon-ore groups and reprocessing recipes are imported.</td></tr>@endforelse
</tbody></table></div>
</div></details>
<details class="pricing-settings"><summary>Ice & Ice Products buyback settings</summary>
<p class="muted">Every compressed ice type and each ice product gets its payout percentage from appraisal_payout_rules and its Jita buy quantity from the pricing settings. The quantity is cumulative buy-order volume used to select the marginal Jita buy price. Default: 2,000 units. Changes apply to subsequent appraisals.</p>
@php($icePricingRows = $iceTypes->concat($iceProductTypes)->unique('type_id')->sortBy('type_name'))
<div style="display:grid;gap:8px">
@forelse($icePricingRows as $iceProduct)
@php($isCompressedIce = $iceTypes->contains(fn ($ice) => (int) $ice->type_id === (int) $iceProduct->type_id))
@php($productName = mb_strtolower($iceProduct->type_name))
@php($legacyRateKey = match ($productName) {
    'nitrogen isotopes' => 'ice_refined_nitrogen_percent',
    'liquid ozone' => 'ice_refined_ozone_percent',
    'strontium clathrates' => 'ice_refined_strontium_percent',
    default => null,
})
@php($defaultBuyPercent = $isCompressedIce ? 87 : ($productName === 'heavy water' ? 10 : 100))
@php($rateKey = 'ice_buy_percent_'.$iceProduct->type_id)
@php($depthKey = 'ice_buy_depth_'.$iceProduct->type_id)
@php($buyPercent = (float) ($appraisalPayoutRules->get($iceProduct->type_id)?->payout_percent ?? $defaultBuyPercent))
@php($priceSnapshot = $iceProductPrices->get($iceProduct->type_id))
@php($effectiveBuyPrice = $priceSnapshot ? (float) $priceSnapshot->buy_price * $buyPercent / 100 : null)
<form method="post" action="{{ route('admin.ice-pricing.store') }}" style="display:grid;grid-template-columns:minmax(180px,1.5fr) minmax(110px,.8fr) minmax(130px,1fr) minmax(130px,1fr) minmax(130px,1fr) auto;gap:12px;align-items:end;padding:10px;border-bottom:1px solid #294a56">
@csrf
<input type="hidden" name="type_id" value="{{ $iceProduct->type_id }}">
<strong style="align-self:center">{{ $iceProduct->type_name }}</strong>
<label class="muted">Buy percentage (%)
<input name="buy_percent" type="number" min="0.01" max="100" step="0.01" value="{{ $buyPercent }}" required style="margin:4px 0 0">
</label>
<label class="muted">Jita unit depth
<input name="price_depth" aria-label="{{ $iceProduct->type_name }} Jita buy quantity in units" type="number" min="1" max="2000000000" step="1" value="{{ $icePricingSettings->get($iceProduct->type_id, 2000) }}" required style="margin:4px 0 0">
</label>
<div class="muted">Latest Jita buy<br><strong>{{ $priceSnapshot ? number_format((float) $priceSnapshot->buy_price, 2) . ' ISK' : 'No snapshot' }}</strong></div>
<div class="muted">Effective buy price<br><strong>{{ $effectiveBuyPrice !== null ? number_format($effectiveBuyPrice, 2) . ' ISK' : '—' }}</strong></div>
<button type="submit">Save</button>
</form>
@empty
<p class="muted">No compressed ice or supported ice products were found in the imported SDE.</p>
@endforelse
</div>
</div></details>
<details class="pricing-settings"><summary>Gas buyback settings</summary><div class="pricing-settings-content">
<p class="muted">All gas payout percentages are stored per item in appraisal_payout_rules. Saving these controls updates the matching compressed and uncompressed gas item rules; the cumulative Jita buy-order unit depth remains a separate pricing setting.</p>
<form method="post" action="{{ route('admin.gas-pricing.store') }}">@csrf
<div class="row">
<label>Uncompressed gas buyback (%)<input name="uncompressed_percent" type="number" min="0.01" max="100" step="0.01" value="{{ $uncompressedGasTypes->isNotEmpty() ? ($appraisalPayoutRules->get($uncompressedGasTypes->first()->type_id)?->payout_percent ?? 85) : 85 }}" required></label>
<label>Compressed gas buyback (%)<input name="compressed_percent" type="number" min="0.01" max="100" step="0.01" value="{{ $compressedGasTypes->isNotEmpty() ? ($appraisalPayoutRules->get($compressedGasTypes->first()->type_id)?->payout_percent ?? 60) : 60 }}" required></label>
<label>Compressed gas Jita buy-order depth (units)<input name="price_depth" type="number" min="1" max="2000000000" step="1" value="{{ $gasPricingSettings->get('gas_buy_depth', 2000) }}" required></label>
</div>
<button type="submit">Save gas pricing settings</button>
</form>
@if($compressedGasTypes->isNotEmpty())
<p class="muted" style="margin-top:12px">Compressed gas types included in the reference-price lookup: {{ $compressedGasTypes->count() }}. Each uncompressed type is matched to its exact “Compressed [name]” counterpart.</p>
@else
<p class="muted" style="margin-top:12px">No compressed gas types found. Confirm the current CCP SDE types and groups have been imported.</p>
@endif
</div></details>
</section>
</section>
<section class="tab-panel{{ $activeTab === 'tab-ore-refining' ? ' active' : '' }}" id="tab-ore-refining" role="tabpanel" @if($activeTab !== 'tab-ore-refining') hidden @endif>
<iframe title="Ore Refining Comparison" src="{{ route('ore-values.index') }}" loading="lazy" style="display:block;width:100%;height:1900px;border:0;border-radius:12px;background:#060d13"></iframe>
</section>
@endif
@if($admin)
<section class="tab-panel{{ $activeTab === 'tab-admin-contracts' ? ' active' : '' }}" id="tab-admin-contracts" role="tabpanel" @if($activeTab !== 'tab-admin-contracts') hidden @endif>
<section class="panel">
<h2>Outstanding contracts issued to My Eve Online</h2>
@if($adminContractCharacter)
<p class="muted">Showing every EVE contract with status <strong>outstanding</strong> and recipient <strong>{{ $adminContractCharacter->name }}</strong>. Contracts are included regardless of who issued them.</p>
@if($adminContractStatus === 'ready')
<div class="grid" style="margin-bottom:14px">
<div class="stat">Outstanding contracts<strong>{{ number_format($adminContracts->count()) }}</strong><div class="muted">All pages returned by EVE ESI.</div></div>
<div class="stat">Total contract price<strong>{{ number_format((float)$adminContracts->sum('price'),2) }} ISK</strong><div class="muted">Sum of listed contract prices.</div></div>
<div class="stat">Total collateral<strong>{{ number_format((float)$adminContracts->sum('collateral'),2) }} ISK</strong><div class="muted">Sum of outstanding collateral.</div></div>
</div>
<div style="overflow-x:auto"><table><thead><tr><th>Contract</th><th>Issuer</th><th>Type</th><th>Description</th><th>Issued</th><th>Expires</th><th>Price</th><th>Reward</th><th>Collateral</th></tr></thead><tbody>
@forelse($adminContracts as $contract)
<tr>
<td>#{{ $contract['contract_id'] }}</td>
<td>{{ $contract['issuer_name'] }}</td>
<td>{{ ucfirst(str_replace('_', ' ', $contract['type'])) }}</td>
<td>{{ $contract['title'] !== '' ? $contract['title'] : ($contract['description'] !== '' ? $contract['description'] : '—') }}@if($contract['title'] !== '' && $contract['description'] !== '')<div class="muted">{{ $contract['description'] }}</div>@endif</td>
<td>{{ !empty($contract['date_issued']) ? \Illuminate\Support\Carbon::parse($contract['date_issued'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }}</td>
<td>{{ !empty($contract['date_expired']) ? \Illuminate\Support\Carbon::parse($contract['date_expired'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }}</td>
<td>{{ number_format((float)$contract['price'],2) }} ISK</td>
<td>{{ number_format((float)$contract['reward'],2) }} ISK</td>
<td>{{ number_format((float)$contract['collateral'],2) }} ISK</td>
</tr>
@empty
<tr><td colspan="9">There are currently no outstanding contracts issued to My Eve Online.</td></tr>
@endforelse
</tbody></table></div>
@elseif($adminContractStatus === 'reauthorize')
<p class="muted">{{ $adminContractMessage }}</p>
@if($adminContractCharacter->user_id === $user->id)
<a href="{{ route('login.eve.link') }}">Reauthorize My Eve Online</a>
@else
<a href="{{ route('login.eve') }}">Sign in with My Eve Online to reauthorize contracts</a>
@endif
@else
<p class="muted">{{ $adminContractMessage ?: 'Unable to load outstanding contracts. Please try again.' }}</p>
@endif
@else
<p class="muted">{{ $adminContractMessage }}</p>
<a href="{{ route('login.eve') }}">Sign in with My Eve Online to link contract access</a>
@endif
</section>
</section>
<section class="tab-panel{{ $activeTab === 'tab-marketbaiters' ? ' active' : '' }}" id="tab-marketbaiters" role="tabpanel" @if($activeTab !== 'tab-marketbaiters') hidden @endif>
<div class="comparison-manifest-grid">
<section class="panel">
<h2>Comparison Tool</h2>
<h3>Prepare a 1,500-unit compressed ore and ice manifest</h3>
<p class="muted" style="line-height:1.7">Only published compressed asteroid ores and compressed ice are included, with every variant at 1,500 units. The full list is shown below for review and copying.</p>
<button type="button" class="copy-manifest" data-manifest="compressed-ore-manifest" data-status="compressed-ore-copy-status" data-description="compressed ore and ice types at 1,500 units each" id="copy-compressed-ore">Copy 1,500 compressed ores and ice</button>
<span id="compressed-ore-copy-status" class="muted" aria-live="polite" style="margin-left:10px"></span>
<textarea id="compressed-ore-manifest" readonly style="margin-top:12px;min-height:180px">@foreach($oreTypes as $ore)
{{ $ore->type_name }}&#9;1500
@endforeach</textarea>
</section>
<section class="panel">
<h3>Prepare a 1,000-unit planetary commodity manifest</h3>
<p class="muted" style="line-height:1.7">Every published Planetary Commodity is included at 1,000 units.</p>
<button type="button" class="copy-manifest" data-manifest="pi-commodity-manifest" data-status="pi-commodity-copy-status" data-description="PI item types at 1,000 units each">Copy all PI at 1,000 each</button>
<span id="pi-commodity-copy-status" class="muted" aria-live="polite" style="margin-left:10px"></span>
<textarea id="pi-commodity-manifest" readonly style="margin-top:12px;min-height:180px">@foreach($planetaryCommodityTypes as $item)
{{ $item->type_name }}&#9;1000
@endforeach</textarea>
</section>
<section class="panel">
<h3>Exploration Loot</h3>
<p class="muted" style="line-height:1.7">All published datacores are included at 1,000 units each.</p>
<button type="button" class="copy-manifest" data-manifest="datacore-manifest" data-status="datacore-copy-status" data-description="datacores at 1,000 units each">Copy all datacores</button>
<span id="datacore-copy-status" class="muted" aria-live="polite" style="margin-left:10px"></span>
<textarea id="datacore-manifest" readonly style="margin-top:12px;min-height:180px">@foreach($datacoreTypes as $item)
{{ $item->type_name }}&#9;1000
@endforeach</textarea>
</section>
</div>
<section class="panel">
<h2>Comparison Tool</h2>
<p class="muted" style="line-height:1.7">Paste the item names and quantities once. Start comparison calculates EveBuyback's appraisal and submits the same items to Holo (evebb.eu) and MarketBaiters using BKG-Q2 as the sell spot.</p>
<label for="comparison-inventory">Items to compare</label>
<textarea id="comparison-inventory" placeholder="Paste item names and quantities here"></textarea>
<button type="button" id="compare-appraisal-links">Start comparison</button>
<span id="appraisal-compare-status" class="muted" aria-live="polite" style="margin-left:10px"></span>
<div id="appraisal-compare-results" style="display:none;margin-top:16px"></div>
<input type="hidden" id="dashboard-csrf" value="{{ csrf_token() }}">
</section>
</section>
@endif

<section class="tab-panel{{ $activeTab === 'tab-how-to' ? ' active' : '' }}" id="tab-how-to" role="tabpanel" @if($activeTab !== 'tab-how-to') hidden @endif>
<section class="panel">
<h2>How to sell items through EveBuyback</h2>
<p style="color:#c5dbe0;line-height:1.8">Use the appraisal process first. An appraisal is a price estimate for review; it is not an accepted sale, a contract, or confirmation that payment has been made.</p>
<h2>1. Check what we accept</h2>
<p style="color:#c5dbe0;line-height:1.8">We are currently accepting <strong>Ore, Ice, PI Goods, and Exploration Loot</strong> only. Items outside these categories may not be accepted.</p>
<h2>2. Prepare your item list in EVE</h2>
<p style="color:#c5dbe0;line-height:1.8">Open the inventory containing the items you want appraised and copy or export the item names and quantities. Keep the item names and quantities together so the appraisal can identify each item correctly.</p>
<h2>3. Submit a new appraisal</h2>
<ol style="color:#c5dbe0;line-height:1.9;padding-left:24px">
<li>Open the <strong>New Appraisals</strong> tab.</li>
<li>Enter the system where the items are located, if applicable.</li>
<li>Paste the inventory list into the item list field. EVE tab-separated exports, CSV, and lines in the format “quantity x item name” are supported.</li>
<li>Select <strong>Calculate appraisal</strong> to generate the quote.</li>
</ol>
<h2>4. Review the quote and wait for approval</h2>
<p style="color:#c5dbe0;line-height:1.8">Open the appraisal result and check the listed items and estimated payout. The quote is an estimate only. Buyback price settings are currently fluctuating, so the team must review it and confirm whether the quoted values are approved.</p>
<h2>5. Do not create a contract yet</h2>
<p style="color:#c5dbe0;line-height:1.8"><strong>Appraisals only — do not create an in-game contract.</strong> Wait for the team to confirm approval and provide the next instructions before taking further action with the items. This is a temporary process.</p>
<h2>6. Keep track of your appraisal</h2>
<p style="color:#c5dbe0;line-height:1.8">Use <strong>Appraisals &amp; Contracts</strong> to find your recent appraisals. Appraisals older than 6 hours are moved to <strong>Expired Appraisals</strong>. An expired quote is no longer current; submit a new appraisal if you still want the items reviewed.</p>
</section>
</section>
<script>
(()=>{const root=document.getElementById('pricing-lookup');if(!root)return;const input=document.getElementById('pricing-lookup-search');const suggestions=document.getElementById('pricing-lookup-suggestions');const selected=document.getElementById('pricing-lookup-selected');const searchStatus=document.getElementById('pricing-lookup-search-status');const base=root.dataset.urlPrefix;const csrf=document.getElementById('dashboard-csrf').value;let selectedTypeId=null;let timer=null;let requestToken=0;const safe=s=>String(s).replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));const showError=async response=>{const payload=await response.json().catch(()=>({}));return Object.values(payload.errors||{}).flat().join(' ')||payload.message||'Request failed.';};const applyItem=item=>{selectedTypeId=Number(item.type_id);selected.hidden=false;document.getElementById('pricing-lookup-item-name').textContent=item.type_name+' · ID '+item.type_id;document.getElementById('pricing-lookup-current-depth').textContent=Number(item.buy_depth).toLocaleString()+' units';document.getElementById('pricing-lookup-current-payout').textContent=item.payout_percent===null?'No payout rule':Number(item.payout_percent).toFixed(2)+'%';document.getElementById('pricing-lookup-depth').value=item.buy_depth;document.getElementById('pricing-lookup-payout').value=item.payout_percent===null?'':Number(item.payout_percent).toFixed(2);};input.addEventListener('input',()=>{clearTimeout(timer);selectedTypeId=null;selected.hidden=true;suggestions.hidden=true;const q=input.value.trim();if(q.length<2){searchStatus.textContent='Type at least two characters.';return;}searchStatus.textContent='Searching…';const token=++requestToken;timer=setTimeout(async()=>{try{const response=await fetch(base+'/search?q='+encodeURIComponent(q),{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error(await showError(response));const payload=await response.json();if(token!==requestToken)return;suggestions.innerHTML=payload.items.length?payload.items.map(item=>'<button type="button" role="option" data-type-id="'+Number(item.type_id)+'" style="display:block;width:100%;text-align:left;background:transparent;color:#eaf7f8;border:0;border-bottom:1px solid #294a56;border-radius:0;padding:10px 12px">'+safe(item.type_name)+' <span class="muted">#'+Number(item.type_id)+'</span></button>').join(''):'<div class="muted" style="padding:10px 12px">No matching published items.</div>';suggestions.hidden=false;searchStatus.textContent=payload.items.length+' matching items.';}catch(error){searchStatus.textContent=error.message;}},220);});suggestions.addEventListener('click',async event=>{const option=event.target.closest('[data-type-id]');if(!option)return;const typeId=Number(option.dataset.typeId);input.value=option.firstChild.textContent.trim();suggestions.hidden=true;searchStatus.textContent='Loading item settings…';try{const response=await fetch(base+'/'+typeId,{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error(await showError(response));applyItem(await response.json());searchStatus.textContent='Item selected.';}catch(error){selectedTypeId=null;searchStatus.textContent=error.message;}});document.getElementById('pricing-lookup-save-depth').addEventListener('click',async event=>{const button=event.currentTarget;const status=document.getElementById('pricing-lookup-depth-status');if(!selectedTypeId)return;button.disabled=true;status.textContent='Saving depth and refreshing price…';try{const response=await fetch(base+'/'+selectedTypeId+'/depth',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({buy_depth:Number(document.getElementById('pricing-lookup-depth').value)})});if(!response.ok)throw new Error(await showError(response));const payload=await response.json();applyItem(payload);status.textContent=payload.refresh_message||'Saved.';}catch(error){status.textContent=error.message;}finally{button.disabled=false;}});document.getElementById('pricing-lookup-save-payout').addEventListener('click',async event=>{const button=event.currentTarget;const status=document.getElementById('pricing-lookup-payout-status');if(!selectedTypeId)return;button.disabled=true;status.textContent='Saving percentage…';try{const response=await fetch(base+'/'+selectedTypeId+'/payout',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({payout_percent:Number(document.getElementById('pricing-lookup-payout').value)})});if(!response.ok)throw new Error(await showError(response));const payload=await response.json();document.getElementById('pricing-lookup-current-payout').textContent=Number(payload.payout_percent).toFixed(2)+'%';document.getElementById('pricing-lookup-payout').value=Number(payload.payout_percent).toFixed(2);status.textContent='Saved.';}catch(error){status.textContent=error.message;}finally{button.disabled=false;}});document.addEventListener('click',event=>{if(!root.contains(event.target))suggestions.hidden=true;});})();
document.querySelectorAll('.copy-manifest').forEach(button=>button.addEventListener('click',async()=>{const manifest=document.getElementById(button.dataset.manifest).value.trim();const status=document.getElementById(button.dataset.status);try{await navigator.clipboard.writeText(manifest);const count=manifest?manifest.split(/\r?\n/).filter(Boolean).length:0;status.textContent='Copied '+count+' '+button.dataset.description+'.';}catch(e){status.textContent='Clipboard access was blocked. Select and copy the manifest below.';}}));
(()=>{const root=document.getElementById('admin-deploy-panel');if(!root)return;const buttons=[...root.querySelectorAll('[data-deploy-target]')];const status=document.getElementById('admin-deploy-status');const log=document.getElementById('admin-deploy-log');const csrf=document.getElementById('admin-deploy-csrf').value;let timer=null;let activeRun=null;let activeTarget='';const label=target=>({website:'Deploy Website',workers:'Deploy All Workers',full:'Full Deployment',worker_general:'General Worker',worker_pi:'PI Worker',worker_ore:'Ore Worker',worker_npc_price:'NPC Price Worker',worker_pi_market:'PI Market Queue Worker',worker_4:'Worker 4',worker:'Queue Worker',scheduler:'Scheduler'}[target]||'Deployment');const showError=async response=>{const payload=await response.json().catch(()=>({}));return payload.message||Object.values(payload.errors||{}).flat().join(' ')||'Deployment request failed.';};const render=payload=>{activeRun=payload.run_id||activeRun;log.textContent=payload.log||'';log.hidden=!payload.log;const running=payload.state==='running';const match=(payload.log||'').match(/Deployment target: ([a-z_]+)/);if(match)activeTarget=match[1];buttons.forEach(button=>{button.disabled=running;button.textContent=running&&button.dataset.deployTarget===activeTarget?'Running…':label(button.dataset.deployTarget);});if(payload.state==='succeeded'){status.textContent=label(activeTarget)+' completed successfully.';}else if(payload.state==='failed'){status.textContent=label(activeTarget)+' failed. Review the output below.';}else if(payload.state==='idle'){status.textContent='Ready.';}else{status.textContent=label(activeTarget)+' is running on the server. You can leave this page.';}if(timer)clearTimeout(timer);if(running)timer=setTimeout(()=>poll(activeRun),5000);};const poll=async(runId)=>{try{const url=runId?root.dataset.statusTemplate.replace('__RUN_ID__',encodeURIComponent(runId)):root.dataset.statusUrl;const response=await fetch(url,{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error(await showError(response));render(await response.json());}catch(error){status.textContent=activeRun?'Connection interrupted; deployment continues. Checking again…':error.message;if(activeRun)timer=setTimeout(()=>poll(activeRun),5000);}};buttons.forEach(button=>button.addEventListener('click',async()=>{const target=button.dataset.deployTarget;if(!confirm('Start '+label(target)+' from main?'))return;activeTarget=target;buttons.forEach(item=>item.disabled=true);button.textContent='Starting…';status.textContent='Connecting to the deployment server…';try{const response=await fetch(root.dataset.startUrl,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded','X-CSRF-TOKEN':csrf},body:new URLSearchParams({target})});if(!response.ok)throw new Error(await showError(response));render(await response.json());}catch(error){buttons.forEach(item=>{item.disabled=false;item.textContent=label(item.dataset.deployTarget);});status.textContent=error.message;}}));document.querySelectorAll('[data-tab="tab-admin-tools"]').forEach(tab=>tab.addEventListener('click',()=>poll(null)));if(!root.closest('.tab-panel')?.hidden)poll(null);})();
const compareAppraisals=document.getElementById('compare-appraisal-links');
if(compareAppraisals){
 compareAppraisals.addEventListener('click',async()=>{
  const status=document.getElementById('appraisal-compare-status');
  const output=document.getElementById('appraisal-compare-results');
  const inventory=document.getElementById('comparison-inventory').value.trim();
  if(!inventory){status.textContent='Paste the items to compare first.';return;}
  compareAppraisals.disabled=true;
  status.textContent='Calculating EveBuyback and submitting the inventory to Holo and MarketBaiters at BKG-Q2…';
  output.style.display='none';
  try{
   const response=await fetch('{{ route('admin.appraisal-comparison') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.getElementById('dashboard-csrf').value},body:JSON.stringify({inventory})});
   const payload=await response.json();
   if(!response.ok)throw new Error(Object.values(payload.errors||{}).flat().join(' ')||payload.message||'Comparison failed.');
   const safe=s=>String(s).replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
   const isk=v=>v===null||v===undefined?'—':Number(v).toLocaleString(undefined,{maximumFractionDigits:2})+' ISK';
   status.textContent='Comparison complete · sell spot '+payload.pickup;
   output.style.display='block';
   output.innerHTML='<div class="grid"><div class="stat">EveBuyback higher than Holo<strong>'+payload.buyback_higher_than_holo+'</strong></div><div class="stat">Holo higher than EveBuyback<strong>'+payload.rows.filter(r=>r.status_vs_holo==='competitor_higher').length+'</strong></div><div class="stat">EveBuyback within 1% of or above MarketBaiters<strong>'+payload.buyback_within_one_percent_of_marketbaiters+'</strong></div><div class="stat">MarketBaiters over 1% higher<strong>'+payload.rows.filter(r=>r.status_vs_marketbaiters==='competitor_higher').length+'</strong></div></div><div style="overflow-x:auto"><table class="comparison-table"><thead><tr><th>Item</th><th>Quantity</th><th>EveBuyback / unit</th><th>Holo / unit</th><th>MarketBaiters / unit</th><th>vs Holo</th><th>vs MarketBaiters</th><th>Current payout %</th><th>Payout targets</th></tr></thead><tbody>'+payload.rows.map(row=>{
    const holoClass=row.status_vs_holo==='buyback_higher'||row.status_vs_holo==='equal'?'holo-up':row.status_vs_holo==='competitor_higher'?'holo-down':'unavailable';
    const marketClass=row.status_vs_marketbaiters==='buyback_higher'||row.status_vs_marketbaiters==='equal'||row.status_vs_marketbaiters==='within_one_percent'?'market-up':row.status_vs_marketbaiters==='competitor_higher'?'market-down':'unavailable';
    const holoDot=row.status_vs_holo==='not_comparable'?'<span class="comparison-delta-dot unavailable" title="Payout unavailable">—</span>':'<span class="comparison-delta-dot '+holoClass+'" title="EveBuyback vs Holo">'+(row.difference_percent_vs_holo===null?(row.status_vs_holo==='buyback_higher'?'+∞':'0.0%'):(Number(row.difference_percent_vs_holo)>=0?'+':'')+Number(row.difference_percent_vs_holo).toFixed(1))+'%</span>';
    const marketDot=row.status_vs_marketbaiters==='not_comparable'?'<span class="comparison-delta-dot unavailable" title="Payout unavailable">—</span>':'<span class="comparison-delta-dot '+marketClass+'" title="EveBuyback vs MarketBaiters">'+(row.difference_percent_vs_marketbaiters===null?(row.status_vs_marketbaiters==='buyback_higher'?'+∞':'0.0%'):(Number(row.difference_percent_vs_marketbaiters)>=0?'+':'')+Number(row.difference_percent_vs_marketbaiters).toFixed(1))+'%</span>';
    const canSet=row.buyback_type_id&&Number(row.buyback_base_value)>0&&row.buyback_current_payout_percent!==null;
    const holoButton=canSet&&row.holo_unit_payout>0&&row.recommended_holo_payout_percent!==null?'<button type="button" class="set-target-payout" title="Set 0.05% above Holo" data-type-id="'+Number(row.buyback_type_id)+'" data-target-source="holo" data-benchmark-unit="'+Number(row.holo_unit_payout)+'" data-current-rate="'+Number(row.buyback_current_payout_percent)+'">Set to '+Number(row.recommended_holo_payout_percent).toFixed(2)+'% · Holo</button>':'';
    const marketBaitersButton=canSet&&row.marketbaiters_unit_payout>0&&row.recommended_marketbaiters_payout_percent!==null?'<button type="button" class="set-target-payout" title="Set 1.00% below MarketBaiters" data-type-id="'+Number(row.buyback_type_id)+'" data-target-source="marketbaiters" data-benchmark-unit="'+Number(row.marketbaiters_unit_payout)+'" data-current-rate="'+Number(row.buyback_current_payout_percent)+'">Set to '+Number(row.recommended_marketbaiters_payout_percent).toFixed(2)+'% · MarketBaiters</button>':'';
    const setButtons=canSet?'<div style="display:grid;gap:5px">'+(holoButton+marketBaitersButton||'—')+'</div>':'—';
    const currentPayout=row.buyback_current_payout_percent===null?'—':Number(row.buyback_current_payout_percent).toFixed(2)+'%';
    return '<tr><td title="'+safe(row.buyback_missing_price_reason||'')+'">'+safe(row.name)+'</td><td>'+Number(row.quantity||0).toLocaleString()+'</td><td>'+isk(row.buyback_unit_payout)+'</td><td>'+isk(row.holo_unit_payout)+'</td><td>'+isk(row.marketbaiters_unit_payout)+'</td><td>'+holoDot+'</td><td>'+marketDot+'</td><td class="current-payout-percent">'+currentPayout+'</td><td>'+setButtons+' <span class="payout-save-status muted" aria-live="polite"></span></td></tr>';
   }).join('')+'</tbody></table></div>';
  }catch(e){status.textContent=e.message;}finally{compareAppraisals.disabled=false;}
 });
 document.getElementById('appraisal-compare-results').addEventListener('click',async(event)=>{
  const button=event.target.closest('.set-target-payout');if(!button)return;
  const row=button.closest('tr');const saveStatus=row.querySelector('.payout-save-status');button.disabled=true;saveStatus.textContent='Saving…';
  try{
   const response=await fetch('{{ route('admin.appraisal-comparison.save-item') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.getElementById('dashboard-csrf').value},body:JSON.stringify({inventory:document.getElementById('comparison-inventory').value.trim(),type_id:Number(button.dataset.typeId),target_source:button.dataset.targetSource,benchmark_unit_payout:Number(button.dataset.benchmarkUnit),expected_payout_percent:Number(button.dataset.currentRate)})});
   const payload=await response.json();if(!response.ok)throw new Error(Object.values(payload.errors||{}).flat().join(' ')||payload.message||'Could not save payout setting.');
   row.querySelectorAll('.set-target-payout').forEach(targetButton=>{targetButton.dataset.currentRate=payload.payout_percent;});row.querySelector('.current-payout-percent').textContent=Number(payload.payout_percent).toFixed(2)+'%';saveStatus.textContent='Saved.';
  }catch(e){saveStatus.textContent=e.message;}finally{button.disabled=false;}
 });
};(()=>{const tabs=[...document.querySelectorAll('[data-tab]')];const panels=[...document.querySelectorAll('.tab-panel')];tabs.forEach(tab=>tab.addEventListener('click',()=>{const target=tab.dataset.tab;tabs.forEach(item=>{const active=item===tab;item.classList.toggle('active',active);item.setAttribute('aria-selected',active?'true':'false');});panels.forEach(panel=>{const active=panel.id===target;panel.classList.toggle('active',active);panel.hidden=!active;});}));const initial=new URLSearchParams(window.location.search).get('tab');if(initial){const tab=tabs.find(item=>item.dataset.tab===initial);if(tab){tab.click();}else{panels.forEach(panel=>{const active=panel.id===initial;panel.classList.toggle('active',active);panel.hidden=!active;});}}})();
</script>
<dialog id="contract-compare-dialog" class="compare-dialog">
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><h2 id="contract-compare-title">Compare appraisal with contract</h2><button type="button" id="close-contract-compare" class="icon-action" aria-label="Close comparison">×</button></div>
<p class="muted">Paste the item list copied from the in-game contract. We'll compare every item name and quantity against the saved appraisal.</p>
<textarea id="contract-inventory-paste" placeholder="Paste contract contents here"></textarea>
<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><button type="button" id="run-contract-compare">Compare contents</button><span id="contract-compare-status" class="muted" aria-live="polite"></span></div>
<div id="contract-compare-results"></div>
</dialog>
<script type="application/json" id="admin-appraisal-items">@json($adminAppraisalItems->all())</script>
<script>
(()=> {
 const dataNode=document.getElementById('admin-appraisal-items');
 if(!dataNode)return;
 let allItems={};try{allItems=JSON.parse(dataNode.textContent||'{}')}catch(e){}
 const dialog=document.getElementById('contract-compare-dialog');
 const paste=document.getElementById('contract-inventory-paste');
 const status=document.getElementById('contract-compare-status');
 const results=document.getElementById('contract-compare-results');
 let currentQuote=null;
 const key=s=>String(s||'').trim().replace(/\s+/g,' ').toLocaleLowerCase();
 function parseList(raw){
   const merged=new Map();
   const add=(name,quantity)=>{
     name=String(name||'').trim().replace(/\s+/g,' ');
     const qty=Number(String(quantity??'').replace(/,/g,''));
     if(!name||!Number.isSafeInteger(qty)||qty<1)return;
     const k=key(name);
     const current=merged.get(k)||{name,quantity:0};
     current.quantity+=qty;
     merged.set(k,current);
   };

   const source=String(raw||'').replace(/\r/g,'');
   const allLines=source.split('\n');
   const itemLines=[];
   let inSaleSection=false;
   let hasSaleSection=false;

   for(const sourceLine of allLines){
     let line=sourceLine.trim();
     if(!line)continue;

     if(/Items\s+For\s+Sale/i.test(line)){
       hasSaleSection=true;
       inSaleSection=true;
       line=line.replace(/^.*?Items\s+For\s+Sale\s*:?\s*/i,'').trim();
       if(line)itemLines.push(line);
       continue;
     }

     if(inSaleSection){
       if(/^(Items\s+(Received|Wanted)|Collateral|Contract\s+Type|Description|Availability|Location|Price|Reward|Issuer|Acceptor|Date|Expires)\b/i.test(line)){
         inSaleSection=false;
         continue;
       }
       itemLines.push(line);
       continue;
     }

     if(!hasSaleSection&&!/^(Contract\s+Type|Description|Availability|Location|Price|Reward|Issuer|Acceptor|Date|Expires|Items\s+(Received|Wanted)|Collateral)\b/i.test(line)){
       itemLines.push(line);
     }
   }

   for(const originalLine of itemLines){
     let line=originalLine.trim();
     if(!line||/^\(?None\)?$/i.test(line))continue;

     // EVE contract clipboard output can concatenate entries without a newline:
     // "Hurricane Fleet Issue x 1Apocalypse Navy Issue x 1".
     const suffixPattern=/(.+?)\s*[x×]\s*([\d,]+)(?=\s*(?:[A-Z]|$))/g;
     const suffixMatches=[...line.matchAll(suffixPattern)];
     if(suffixMatches.length){
       for(const match of suffixMatches)add(match[1],match[2]);
       continue;
     }

     const prefix=line.match(/^([\d,]+)\s*[x×]\s*(.+)$/i);
     if(prefix){add(prefix[2],prefix[1]);continue;}

     const cells=line.split(/\t+|,\s*/).map(cell=>cell.trim()).filter(Boolean);
     if(cells.length>=2){
       const quantityIndex=cells.findIndex((cell,index)=>index>0&&/^[\d,]+$/.test(cell));
       if(quantityIndex>0){
         add(cells.slice(0,quantityIndex).join(' '),cells[quantityIndex]);
         continue;
       }
       if(/^[\d,]+$/.test(cells[0])){
         add(cells.slice(1).join(' '),cells[0]);
         continue;
       }
     }

     let match=line.match(/^([\d,]+)\s+(.+)$/);
     if(match){add(match[2],match[1]);continue;}
     match=line.match(/^(.+?)\s+([\d,]+)$/);
     if(match)add(match[1],match[2]);
   }

   return merged;
 }
 function safe(s){return String(s).replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));}
 document.querySelectorAll('.compare-contract').forEach(button=>button.addEventListener('click',()=>{
   currentQuote=button.dataset.quoteId;
   const items=allItems[currentQuote]||[];
   document.getElementById('contract-compare-title').textContent='Compare appraisal #'+currentQuote+' with contract';
   paste.value='';
   status.textContent=items.length+' appraised item types loaded.';
   results.innerHTML='';
   dialog.showModal();
 }));
 document.getElementById('close-contract-compare').addEventListener('click',()=>dialog.close());
 dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()});
 document.getElementById('run-contract-compare').addEventListener('click',()=>{
   const saved=new Map((allItems[currentQuote]||[]).map(item=>[key(item.name),{name:item.name,quantity:Number(item.quantity)}]));
   const contract=parseList(paste.value);
   if(!contract.size){status.textContent='No contract item quantities recognized. Paste the copied contract item list.';return;}
   const names=new Set([...saved.keys(),...contract.keys()]);
   const rows=[...names].sort().map(k=>{
     const a=saved.get(k),b=contract.get(k),aq=a?.quantity||0,bq=b?.quantity||0;
     const state=!a?'Extra in contract':!b?'Missing from contract':aq===bq?'Match':'Quantity mismatch';
     const cls=state==='Match'?'match':state==='Extra in contract'||state==='Missing from contract'?'missing':'diff';
     return {name:a?.name||b?.name,aq,bq,state,cls};
   });
   const match=rows.filter(r=>r.state==='Match').length;
   const diff=rows.length-match;
   status.textContent=match+' matching item types · '+diff+' differences';
   results.innerHTML='<div class="stat" style="margin-top:12px">Saved appraisal vs contract: <strong>'+match+' matches / '+diff+' differences</strong></div><div style="overflow-x:auto"><table class="comparison-table"><thead><tr><th>Item</th><th>Appraisal qty</th><th>Contract qty</th><th>Result</th></tr></thead><tbody>'+rows.map(r=>'<tr><td>'+safe(r.name)+'</td><td>'+r.aq.toLocaleString()+'</td><td>'+r.bq.toLocaleString()+'</td><td class="comparison-status '+r.cls+'">'+r.state+'</td></tr>').join('')+'</tbody></table></div>';
 });
})();
</script>
</main><footer style="margin:28px auto 12px;text-align:center;color:#7f9ba5;font-size:12px">(c) 2027 My Eve Online</footer></body></html>
