<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>EVE Mail · EveBuyback</title>
<style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#071018;color:#eaf7f8}*{box-sizing:border-box}body{margin:0;padding:24px;background:radial-gradient(ellipse at 12% 8%,rgba(29,185,205,.19),transparent 34%),linear-gradient(135deg,#071018 0%,#0a1821 54%,#080f16 100%);min-height:100vh}main{max-width:1200px;margin:auto}.panel{background:linear-gradient(145deg,rgba(18,36,46,.97),rgba(9,21,29,.97));border:1px solid rgba(91,193,210,.25);border-radius:14px;padding:20px;margin:18px 0;box-shadow:0 18px 48px #0004}h1,h2{color:#f1fbfc}h1{font-size:28px}h2{font-size:19px;margin-top:0}.muted{color:#9bb5bf;font-size:13px}.mail-layout{display:grid;grid-template-columns:minmax(300px, .85fr) minmax(0,1.4fr);gap:16px}.mail-list{max-height:72vh;overflow:auto}.mail-row{display:block;color:#eaf7f8!important;text-decoration:none;border-bottom:1px solid #294a56;padding:13px 8px}.mail-row:hover,.mail-row.selected{background:#163440}.mail-row strong,.mail-row span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.mail-row small{color:#9bb5bf}.mail-body{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.65;color:#eaf7f8}.message-meta{border-bottom:1px solid #294a56;margin-bottom:15px;padding-bottom:12px}.notice{padding:14px;border:1px solid #386675;border-radius:10px;background:#09151c;color:#c5dbe0}.pages{display:flex;justify-content:space-between;gap:12px;margin-top:14px}.pages a,.action{display:inline-block;padding:9px 12px;border:1px solid #315665;border-radius:8px;background:#102630;color:#dffaff!important;text-decoration:none;font-weight:700}.action{background:linear-gradient(115deg,#ffb45f,#ff793f);color:#101820!important;border:0}@media(max-width:760px){body{padding:12px}.mail-layout{grid-template-columns:1fr}.mail-list{max-height:48vh}}
</style></head><body><main>
@include('partials.site-header')
<h1>EVE Mail</h1>
<p class="muted">Private inbox for My Eve Online. Reading messages here does not mark them as read in EVE.</p>
@if(!$character)
<section class="panel"><div class="notice"><h2>Link My Eve Online</h2><p>This inbox is restricted to the configured My Eve Online character and administrators.</p><a class="action" href="{{ route('login.eve.link') }}">Link an EVE character</a></div></section>
@elseif($mailbox['status'] === 'reauthorize')
<section class="panel"><div class="notice"><h2>Mail permission needed</h2><p>{{ $mailbox['message'] }}</p><p>Only the configured My Eve Online character will be asked for read-mail access.</p><a class="action" href="{{ route('login.eve.mail') }}">Authorize EVE Mail</a></div></section>
@elseif($mailbox['status'] !== 'ready')
<section class="panel"><div class="notice">{{ $mailbox['message'] }}</div></section>
@else
<div class="mail-layout">
<section class="panel"><h2>Inbox · {{ $character->name }}</h2><div class="mail-list">
@forelse($mailbox['mails'] as $item)
<a class="mail-row @if(request()->integer('message') === (int) $item['mail_id']) selected @endif" href="{{ route('eve-mail.show', ['mailId' => $item['mail_id'], 'page' => $mailbox['page']]) }}">
<strong>{{ $item['subject'] ?: '(No subject)' }}</strong><span>From character {{ $item['from'] }}</span><small>{{ !empty($item['timestamp']) ? \Illuminate\Support\Carbon::parse($item['timestamp'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }} · {{ !empty($item['is_read']) ? 'Read' : 'Unread' }}</small>
</a>
@empty<p class="muted">No mail on this page.</p>@endforelse
</div><div class="pages">
@if($mailbox['page'] > 1)<a href="{{ route('eve-mail.index', ['page' => $mailbox['page'] - 1]) }}">← Newer</a>@else<span></span>@endif
<span class="muted">Page {{ $mailbox['page'] }} of {{ $mailbox['pages'] }}</span>
@if($mailbox['page'] < $mailbox['pages'])<a href="{{ route('eve-mail.index', ['page' => $mailbox['page'] + 1]) }}">Older →</a>@endif
</div></section>
<section class="panel"><h2>Message</h2>
@if($message && $message['status'] !== 'ready')<div class="notice">{{ $message['message'] }}</div>
@elseif($message && $message['mail'])
<div class="message-meta"><strong>{{ $message['mail']['subject'] ?: '(No subject)' }}</strong><p class="muted">From character {{ $message['mail']['from'] }} · {{ !empty($message['mail']['timestamp']) ? \Illuminate\Support\Carbon::parse($message['mail']['timestamp'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }}</p></div>
<div class="mail-body">{{ $message['mail']['body'] ?? '(This message has no text body.)' }}</div>
@else<p class="muted">Select a message to read it.</p>@endif
</section></div>
@endif
</main></body></html>
