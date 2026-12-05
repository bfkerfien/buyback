<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Market Buyers · EveBuyback</title>
<style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#071018;color:#eaf7f8}
*{box-sizing:border-box}body{margin:0;padding:24px;background:radial-gradient(ellipse at 12% 8%,rgba(29,185,205,.19),transparent 34%),linear-gradient(135deg,#071018,#0a1821 54%,#080f16);min-height:100vh}
main{max-width:1000px;margin:auto}.panel{margin:20px 0;padding:22px;border:1px solid #315665;border-radius:14px;background:#101e27;box-shadow:0 18px 48px #0005}
h1{font-size:26px}p{color:#c5dbe0;line-height:1.7;overflow-wrap:anywhere}
a,button{display:inline-block;border:0;border-radius:8px;padding:10px 14px;font-weight:700;text-decoration:none;cursor:pointer}
a,button{background:#ff9b45;color:#111820}.muted{color:#9bb5bf;font-size:13px}
.names{font-size:16px;line-height:1.9;overflow-wrap:anywhere;white-space:normal}
</style>
</head>
<body>
<main>
@include('partials.site-header')
<section class="panel">
<h1>Market Buyers — Last 24 Hours</h1>
@if($status === 'authorization_required')
<p>{{ $message }}</p>
<a href="{{ route('admin.market-buyers.authorize') }}">Authorize My Eve Online wallet access</a>
@elseif($status === 'missing_character' || $status === 'error')
<p>{{ $message }}</p>
@else
<p class="names">{{ $names !== '' ? $names : 'No character buyers found in the last 24 hours.' }}</p>
@endif
</section>
</main>
</body>
</html>
