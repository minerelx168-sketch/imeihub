(() => {
  const form=document.getElementById('guest-form');if(!form)return;
  let key=crypto.randomUUID(),last=null;
  form.addEventListener('submit',async e=>{
    e.preventDefault();if(!form.reportValidity())return;
    const button=form.querySelector('button[type=submit]'),error=document.getElementById('guest-error');button.disabled=true;error.textContent='';
    const f=new FormData(form);const fields={code:form.dataset.code,quoted_cents:Number(form.dataset.cents),imei:f.get('imei'),email:f.get('email'),method:f.get('method'),token:f.get('token')||'USDT',terms:f.has('terms')};
    // Same quote/details share one request key after timeouts. Inputs stay locked once a checkout exists.
    const fingerprint=JSON.stringify(fields);if(last&&last!==fingerprint)key=crypto.randomUUID();last=fingerprint;
    try{
      window.ihAnalytics?.event('begin_checkout',fields.code);
      const analytics=await window.ihAnalytics?.context();
      const response=await fetch('/api/guest/checkout.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...fields,key,analytics})});const r=await response.json();if(!response.ok||!r.ok)throw new Error(r.error||'Checkout unavailable');
      const receipt=new URL(r.receipt,location.origin);if(receipt.origin!==location.origin||receipt.pathname!=='/guest-order.php')throw new Error('Invalid order link');
      document.getElementById('guest-receipt').href=receipt.href;
      const pay=document.getElementById('guest-pay');
      if(r.url){const u=new URL(r.url);if(u.protocol!=='https:'||!['whop.com','sandbox.whop.com'].includes(u.hostname)||u.username||u.port)throw new Error('Invalid payment URL');pay.href=u.href;}else{pay.href=receipt.href;pay.textContent='Show crypto invoice';}
      document.getElementById('guest-ready').hidden=false;form.hidden=true;
    }catch(e){error.textContent=e.message;}finally{button.disabled=false;}
  });
})();
