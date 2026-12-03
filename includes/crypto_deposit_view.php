<?php
declare(strict_types=1);
$cryptoEmbedded = $cryptoEmbedded ?? false;
if (!$cryptoEmbedded) header('Cache-Control: no-store');
if (!$cryptoEmbedded) layout_head('Crypto deposit · IMEIHub','Deposit USDT or USDC on BNB Smart Chain for IMEI report credit.');
?>
<?php if (!$cryptoEmbedded): ?><link rel="stylesheet" href="/assets/funding.css"><?php endif; ?>
<section class="ih-crypto-body<?= $cryptoEmbedded ? '' : ' ih-funding' ?>"<?= $cryptoEmbedded ? '' : ' style="max-width:600px;margin:0 auto;padding:32px 16px"' ?>>
<?php if (!$cryptoEmbedded): ?><p><a href="/topup.php">← All payment methods</a></p><?php endif; ?>
<h1>Deposit crypto</h1>
<p>USDT / USDC · BNB Smart Chain (BEP-20) only</p>
<form id="deposit-create">
<label for="deposit-amount">Amount (USD)</label>
<input id="deposit-amount" type="number" min="1" max="3000" step="0.01" value="10" required>
<label for="deposit-token">Token</label>
<select id="deposit-token"><option>USDT</option><option>USDC</option></select>
<p>Website fee: $0. Credit equals the verified amount received, rounded down to cents.</p>
<button class="btn-primary" type="submit">Continue</button>
</form>
<section id="deposit-details" hidden>
<h2 id="deposit-heading" tabindex="-1">Transfer details</h2>
<p id="deposit-state" role="status" aria-live="polite"></p>
<p class="ih-scan-note">Automatic transfer detection stays active after you close this window. Credit appears only after on-chain verification. A transaction ID is optional.</p>
<div id="deposit-instructions">
<div id="deposit-qr" aria-label="Receiving address QR code"></div>
<p>Send exactly <strong id="deposit-exact"></strong> <span id="deposit-asset"></span> on BEP-20.</p>
<button type="button" id="copy-amount">Copy amount</button>
<p><code id="deposit-address" style="overflow-wrap:anywhere"></code></p>
<button type="button" id="copy-address">Copy address</button>
<p>Keep all four decimal places. Check the recipient amount after exchange withdrawal fees. Wallet gas paid separately does not reduce the token transfer.</p>
<p>Fee helper: exchange withdrawal fee <input id="withdrawal-fee" type="number" min="0" step="0.0001" value="0"> tokens.
Suggested withdrawal amount: <strong id="gross-withdrawal"></strong>. Verify the exchange's actual “recipient receives” amount before sending.</p>
</div>
<p>Reference: <code id="deposit-reference"></code></p>
<p id="deposit-expiry"></p>
<form id="deposit-check">
<details><summary>Transaction ID (optional)</summary><label for="deposit-tx">BSC transaction hash</label><input id="deposit-tx" type="text" placeholder="0x…" autocomplete="off"></details>
<button class="btn-primary" type="submit">I have deposited my funds</button>
</form>
<p><strong>Do not send again while checking.</strong> <a href="/contact.php">Contact support</a> if the payment needs review.</p>
<p><a id="deposit-explorer" rel="noopener noreferrer" target="_blank" hidden>View transaction on BscScan</a></p>
<p><a href="/dashboard.php" id="deposit-wallet" hidden>View updated wallet →</a></p>
<button id="another-deposit" type="button" hidden>Start another deposit</button>
</section>
<p id="deposit-error" role="alert"></p>
</section>
<script src="/assets/vendor/qrcode.js"></script>
<script>
(()=>{
 const $=id=>document.getElementById(id), storageKey='imeihub_crypto_'+<?= json_encode((int)$user['id']) ?>;
 let deposit=null,busy=false,timer=null;
 const referenceParam=<?= json_encode($cryptoEmbedded ? 'deposit' : 'id') ?>;
 function message(s){$('deposit-error').textContent=s;}
 function fee(){if(!deposit?.amount)return;const v=Number($('withdrawal-fee').value);$('gross-withdrawal').textContent=Number.isFinite(v)&&v>=0?(Number(deposit.amount)+v).toFixed(4):'—';}
 function render(d){
  deposit=d;$('deposit-create').hidden=true;$('deposit-details').hidden=false;
  const words={pending:'Waiting for funds',confirming:'Confirming your deposit',credited:'Credit added: $'+d.credited,review:'Payment needs support review',expired:'Deposit request expired. Contact support if you paid.'};
  $('deposit-state').textContent=words[d.status]||'Checking';
  if(d.status==='confirming')$('deposit-state').textContent+=' ('+d.confirmations+'/'+d.confirmationsRequired+')';
  $('deposit-reference').textContent=d.reference;$('deposit-expiry').textContent='Transfer window ends: '+new Date(d.expiresAt).toLocaleString();
  $('deposit-instructions').hidden=!d.amount||!['pending','confirming'].includes(d.status)||Date.now()>Date.parse(d.expiresAt);
  $('deposit-exact').textContent=d.amount||'—';$('deposit-asset').textContent=d.token;$('deposit-address').textContent=d.address;
  $('deposit-check').hidden=['credited','review'].includes(d.status);
  $('another-deposit').hidden=d.status!=='credited';$('deposit-wallet').hidden=d.status!=='credited';
  if(d.explorerUrl){$('deposit-explorer').href=d.explorerUrl;$('deposit-explorer').hidden=false;}
  if(d.amount){const qr=qrcode(0,'M');qr.addData(d.address);qr.make();$('deposit-qr').innerHTML=qr.createSvgTag({cellSize:4,margin:8,scalable:true});$('deposit-qr').style.maxWidth='220px';}
  fee();sessionStorage.setItem(storageKey,JSON.stringify({reference:d.reference}));
  const url=new URL(location.href);url.searchParams.set(referenceParam,d.reference);history.replaceState(null,'',url);
  clearTimeout(timer);if(['pending','confirming'].includes(d.status))timer=setTimeout(()=>command('status',{reference:d.reference}),5000);
 }
 async function command(action,values){
  if(busy)return;busy=true;document.querySelectorAll('#deposit-create button,#deposit-check button').forEach(b=>b.disabled=true);
  try{const r=await fetch('/api/topup/crypto-deposit.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,...values})});const j=await r.json();if(!r.ok||!j.ok)throw Error(j.error||'Unable to check deposit');render(j.deposit);message(j.needsReview?'This transfer could not be matched to your request. Contact support with the reference and TxID; do not send again.':'');}
  catch(e){message(e.message);if(deposit&&['pending','confirming'].includes(deposit.status))timer=setTimeout(()=>command('status',{reference:deposit.reference}),10000);}
  finally{busy=false;document.querySelectorAll('#deposit-create button,#deposit-check button').forEach(b=>b.disabled=false);}
 }
 $('deposit-create').onsubmit=e=>{e.preventDefault();const a=$('deposit-amount').value;if(!/^\d+(\.\d{1,2})?$/.test(a)){message('Enter an amount with at most two decimal places.');return;}const cents=Math.round(Number(a)*100),token=$('deposit-token').value;let saved;try{saved=JSON.parse(sessionStorage.getItem(storageKey+'_create'));}catch(e){}if(!saved||saved.cents!==cents||saved.token!==token){saved={cents,token,key:crypto.randomUUID()};sessionStorage.setItem(storageKey+'_create',JSON.stringify(saved));}command('create',{amountCents:cents,token,idempotencyKey:saved.key});};
 $('deposit-check').onsubmit=e=>{e.preventDefault();command('check',{reference:deposit.reference,txid:$('deposit-tx').value.trim()});};
 for(const[name,field]of[['copy-amount','amount'],['copy-address','address']])$(name).onclick=async()=>{try{await navigator.clipboard.writeText(deposit[field]);message('Copied.');}catch(e){message('Copy failed. Select and copy the displayed value.');}};
 $('withdrawal-fee').oninput=fee;
 $('another-deposit').onclick=()=>{sessionStorage.removeItem(storageKey);sessionStorage.removeItem(storageKey+'_create');const url=new URL(location.href);url.searchParams.delete(referenceParam);location.href=url.href;};
 let ref=new URL(location.href).searchParams.get(referenceParam);try{ref??=JSON.parse(sessionStorage.getItem(storageKey))?.reference;}catch(e){}
 if(ref)command('status',{reference:ref});
})();
</script>
<?php if (!$cryptoEmbedded) layout_foot(); ?>
