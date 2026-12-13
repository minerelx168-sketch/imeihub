(()=>{
 'use strict';
 const root=document.getElementById('funding');if(!root)return;
 const $=id=>document.getElementById(id),cards=[...root.querySelectorAll('[data-choice]')];
 const panel=$('funding-checkout'),form=$('funding-form'),input=$('funding-amount'),submit=$('funding-submit'),error=$('funding-error');
 const dialog=$('funding-crypto-dialog');let selected=null,busy=false,previousOverflow='';
 const usd=n=>new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(n/100);
 function cents(value){const match=/^(0|[1-9]\d{0,5})(?:\.(\d{1,2}))?$/.exec(value.trim());return match?Number(match[1])*100+Number((match[2]||'').padEnd(2,'0')):null;}
 function quote(){if(!selected)return null;const amount=cents(input.value),min=Math.round(Number(selected.dataset.min)*100),max=Math.round(Number(selected.dataset.max)*100);return amount!==null&&amount>=min&&amount<=max?{amount,fee:Math.round(amount*Number(selected.dataset.fee)/100)}:null;}
 function update(){const q=quote();$('funding-credit').textContent=q?usd(q.amount):'—';$('funding-fee').textContent=q?usd(q.fee):'—';$('funding-total').textContent=q?usd(q.amount+q.fee):'—';submit.disabled=busy||!q;root.querySelectorAll('[data-amount]').forEach(b=>b.setAttribute('aria-pressed',String(cents(input.value)===Number(b.dataset.amount)*100)));}
 function setBusy(value){busy=value;cards.forEach(c=>c.disabled=value);$('funding-fields').disabled=value;submit.textContent=value?'Preparing checkout…':'Continue to checkout →';update();}
 function select(card){if(busy)return;selected=card;cards.forEach(c=>c.setAttribute('aria-pressed',String(c===card)));error.hidden=true;
  if(card.dataset.nativeCrypto==='true'&&dialog){panel.hidden=true;previousOverflow=document.body.style.overflow;document.body.style.overflow='hidden';dialog.showModal();$('funding-selection').textContent='Cryptocurrency selected. Complete your deposit in the popup.';return;}
  if(card.dataset.route){window.location.assign(card.dataset.route);return;}
  panel.hidden=false;$('funding-checkout-title').textContent=card.dataset.title;$('funding-provider').textContent=card.dataset.provider==='whop'?'Secure checkout with Whop':'Secure hosted checkout';
  $('funding-limits').textContent='Minimum '+usd(Math.round(Number(card.dataset.min)*100))+' · Maximum '+usd(Math.round(Number(card.dataset.max)*100))+'. Use up to two decimal places.';
  $('funding-fee-label').textContent='Processing fee ('+card.dataset.fee+'%)';
  $('funding-selection').textContent=card.dataset.title+' selected. Enter your credit amount below.';
  root.querySelectorAll('[data-amount]').forEach(b=>{b.hidden=Number(b.dataset.amount)<Number(card.dataset.min)||Number(b.dataset.amount)>Number(card.dataset.max);});
  update();$('funding-checkout-title').focus();
 }
 cards.forEach(card=>card.addEventListener('click',()=>select(card)));
 root.querySelectorAll('[data-amount]').forEach(b=>b.addEventListener('click',()=>{input.value=Number(b.dataset.amount).toFixed(2);error.hidden=true;update();}));
 input.addEventListener('input',()=>{error.hidden=true;update();});
 form.addEventListener('submit',async event=>{event.preventDefault();if(busy||!selected)return;const q=quote();if(!q){error.textContent='Enter an amount within the displayed limits, with up to two decimal places.';error.hidden=false;return;}
  const method=selected.dataset.method,sig=root.dataset.user+':'+q.amount+':'+method;
  let saved;try{saved=JSON.parse(sessionStorage.getItem('topup_idem'));}catch{}
  if(!saved||saved.sig!==sig){saved={sig,key:crypto.randomUUID()};sessionStorage.setItem('topup_idem',JSON.stringify(saved));}
  setBusy(true);error.hidden=true;
  try{const r=await fetch('/api/topup/create.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Idempotency-Key':saved.key},body:JSON.stringify({amount:(q.amount/100).toFixed(2),method})});const j=await r.json();if(!r.ok||!j.ok||typeof j.url!=='string')throw Error(j.error||'Unable to prepare checkout.');
   if(method==='whop'){const url=new URL(j.url,location.origin);const local=url.origin===location.origin&&url.pathname==='/topup/whop-return.php';const hosted=url.protocol==='https:'&&['whop.com','sandbox.whop.com'].includes(url.hostname)&&!url.username&&!url.password&&!url.port;if(!local&&!hosted)throw Error('Invalid checkout address.');}
   window.location.assign(j.url);
  }catch(e){error.textContent=e.message||'Connection interrupted. Retry with the same amount; do not pay twice.';error.hidden=false;setBusy(false);}
 });
 if(dialog){$('funding-close-crypto').addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{document.body.style.overflow=previousOverflow;selected?.setAttribute('aria-pressed','false');$('funding-selection').textContent='Crypto deposits continue to be checked automatically. Reopen Crypto to view your status.';selected?.focus();});if(new URL(location.href).searchParams.has('deposit')){const card=cards.find(c=>c.dataset.nativeCrypto==='true');if(card)select(card);}}
 window.addEventListener('pageshow',()=>{if(busy)setBusy(false);});
})();
