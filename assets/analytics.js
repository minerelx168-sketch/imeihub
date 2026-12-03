(() => {
  'use strict';
  const id = document.currentScript?.dataset.measurementId;
  if (id !== 'G-FLX8X5L00G' || !['imeihub.net','www.imeihub.net'].includes(location.hostname)) return;
  const key = 'imeihub_analytics_consent';
  let started = false;
  const choice = () => { try { return localStorage.getItem(key); } catch { return null; } };
  const safeLocation = () => {
    const u = new URL(location.href); u.search = ''; u.hash = '';
    for (const k of ['slug','utm_source','utm_medium','utm_campaign']) {
      const v = new URL(location.href).searchParams.get(k);
      if (v && /^[a-zA-Z0-9._-]{1,100}$/.test(v)) u.searchParams.set(k,v);
    }
    return u.href;
  };
  const start = () => {
    if (choice() !== 'granted') return;
    if (started) { gtag('consent','update',{analytics_storage:'granted'}); return; }
    started = true; window.dataLayer = window.dataLayer || [];
    window.gtag = function(){window.dataLayer.push(arguments);};
    gtag('consent','default',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
    gtag('js',new Date());
    let ref = ''; try { ref = new URL(document.referrer).origin; } catch {}
    gtag('config',id,{send_page_view:false,page_location:safeLocation(),page_referrer:ref,allow_google_signals:false,allow_ad_personalization_signals:false});
    gtag('event','page_view',{send_to:id,page_location:safeLocation(),page_referrer:ref});
    const s = document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id='+id;document.head.append(s);
  };
  window.ihAnalytics = {
    event(name,code) {
      if(choice()!=='granted'||!started||!['service_select','begin_checkout','guest_details_completed'].includes(name))return;
      gtag('event',name,{send_to:id,service_code:/^[A-Z0-9_]{2,32}$/.test(code||'')?code:undefined,page_location:safeLocation()});
    },
    async context() {
      if(choice()!=='granted'||!started)return null;
      const get = field => new Promise(resolve=>{const t=setTimeout(()=>resolve(null),800);gtag('get',id,field,v=>{clearTimeout(t);resolve(v);});});
      const [client_id,session_id]=await Promise.all([get('client_id'),get('session_id')]);
      return client_id&&session_id?{consent:'granted',client_id:String(client_id),session_id:String(session_id)}:null;
    }
  };
  const consent = document.createElement('aside');consent.setAttribute('aria-label','Analytics privacy');
  consent.style.cssText='position:fixed;bottom:12px;left:12px;z-index:9999;background:white;color:#172b23;border:1px solid #ccc;border-radius:12px;padding:12px;max-width:340px;box-shadow:0 4px 20px #0002';
  consent.innerHTML='<span>Allow analytics to measure visits and completed purchases? No IMEI or email is sent.</span> <button type="button" data-choice="granted">Allow</button> <button type="button" data-choice="denied">Decline</button>';
  consent.addEventListener('click',async e=>{
    const v=e.target.dataset.choice;if(!v)return;
    if(v==='denied'){try{localStorage.setItem(key,v);}catch{}if(window.gtag)gtag('consent','update',{analytics_storage:'denied'});}
    try{const r=await fetch('/api/analytics-consent.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({choice:v})});if(!r.ok)throw new Error();localStorage.setItem(key,v);consent.remove();if(v==='granted')start();}
    catch{consent.querySelector('span').textContent='Privacy choice could not be saved. Analytics stays off until permission is saved. Please retry.';}
  });
  const privacy=document.createElement('button');privacy.type='button';privacy.textContent='Analytics privacy';privacy.style.cssText='position:fixed;bottom:0;right:8px;z-index:9998;font-size:12px';privacy.onclick=()=>document.body.append(consent);document.body.append(privacy);
  if(!choice())document.body.append(consent);else start();
  document.addEventListener('click',e=>{const a=e.target.closest('a[href]');if(!a)return;const u=new URL(a.href,location.href);if(u.origin===location.origin&&['/service.php','/guest-checkout.php','/services.php','/check.php'].includes(u.pathname))window.ihAnalytics.event('service_select',a.dataset.serviceCode);});
})();
