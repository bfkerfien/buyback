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
textarea,input{width:100%;background:#09151c;color:#eaf7f8;border:1px solid #315665;border-radius:8px;padding:12px;margin:8px 0 14px;font:14px/1.5 ui-monospace,monospace}
textarea{min-height:280px;resize:vertical}.names{min-height:80px}
button{display:inline-block;border:0;border-radius:8px;padding:10px 14px;font-weight:700;cursor:pointer;background:#ff9b45;color:#111820;margin:0 8px 8px 0}
.muted{color:#9bb5bf;font-size:13px}.status{color:#9deaf0;min-height:22px}
</style>
</head>
<body>
<main>
@include('partials.site-header')
<section class="panel">
<h1>Market Buyers — Paste EVE Transaction History</h1>
<p>In EVE, open your wallet transaction history, select the sales you want to include (for example, the last 24 hours), copy the rows, and paste them below. The extractor returns unique buyer character names in the same order they first appear.</p>
<label for="transactions">Copied in-game transactions</label>
<textarea id="transactions" placeholder="Paste the copied EVE transaction rows here..."></textarea>
<button type="button" id="extract">Extract buyer names</button>
<button type="button" id="copy" disabled>Copy names</button>
<p class="muted status" id="status" aria-live="polite"></p>
<label for="buyer-names">Buyer names — comma and space separated</label>
<textarea class="names" id="buyer-names" readonly placeholder="Your buyer list will appear here..."></textarea>
<p class="muted">Duplicates are removed. Nothing is saved; processing happens only when you click Extract.</p>
</section>
</main>
<script>
(() => {
 const source=document.getElementById('transactions');
 const output=document.getElementById('buyer-names');
 const status=document.getElementById('status');
 const copy=document.getElementById('copy');
 document.getElementById('extract').addEventListener('click', async () => {
   const form=new FormData();
   form.append('_token', '{{ csrf_token() }}');
   form.append('transactions', source.value);
   status.textContent='Extracting...';
   try {
     const response=await fetch('{{ route('admin.market-buyers.extract') }}', {
       method:'POST', body:form, headers:{'Accept':'application/json'}, credentials:'same-origin'
     });
     const result=await response.json();
     if(!response.ok) throw new Error(result.message || 'Unable to parse transaction rows.');
     output.value=result.names;
     copy.disabled=!result.names;
     status.textContent=result.count+' unique buyer character'+(result.count===1?'':'s')+' found.';
   } catch(error) {
     status.textContent=error instanceof Error ? error.message : 'Unable to parse transaction rows.';
   }
 });
 copy.addEventListener('click', async () => {
   if(!output.value) return;
   await navigator.clipboard.writeText(output.value);
   status.textContent='Buyer names copied.';
 });
})();
</script>
</body>
</html>
