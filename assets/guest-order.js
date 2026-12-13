(() => {
  const [reference,token]=location.hash.slice(1).split('.');
  const status=document.getElementById('order-status');let shown=false;
  if(!/^[0-9A-HJKMNP-TV-Z]{26}$/.test(reference||'')||!/^[a-f0-9]{64}$/.test(token||'')){status.textContent='Open the complete private order link saved at checkout.';return;}
  document.getElementById('order-reference').textContent='Reference: '+reference;
  async function poll(){
    try{
      const response=await fetch('/api/guest/status.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({reference,token})});const r=await response.json();if(!response.ok||!r.ok)throw new Error(r.error||'Cannot load order');
      status.textContent=r.service+' — Payment: '+r.payment+' · Report: '+r.fulfillment;
      if(r.fulfillment==='review'||r.payment==='review')status.textContent+=' — Support review is required. Do not pay again.';
      if(r.result)document.getElementById('report').textContent=JSON.stringify(r.result,null,2);
      if(r.crypto&&r.payment==='pending'){
        document.getElementById('invoice').hidden=false;document.getElementById('invoice-details').textContent='Send exactly '+r.crypto.amount+' '+r.crypto.token+' · '+r.crypto.network+' · Expires '+r.crypto.expires;
        document.getElementById('invoice-address').textContent=r.crypto.address;
        if(!shown&&window.QRCode){new QRCode(document.getElementById('invoice-qr'),{text:r.crypto.address,width:180,height:180});shown=true;}
      }else document.getElementById('invoice').hidden=true;
      if(r.result||['refunded','expired','review'].includes(r.payment)||r.fulfillment==='review')return;
    }catch(e){status.textContent=e.message+' — retrying shortly';}
    setTimeout(poll,10000);
  }poll();
})();
