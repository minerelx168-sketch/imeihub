/* Local browser tests with rendered PHP and mocked payments; never sends a charge. */
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),http=require('node:http');
const {execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),tmp=fs.mkdtempSync(path.join(os.tmpdir(),'imeihub-funding-'));
 for(const file of ['topup.php','includes/crypto_deposit_view.php','includes/funding_cards.php','includes/config.php','data/payment_methods.php']){fs.mkdirSync(path.dirname(path.join(tmp,file)),{recursive:true});fs.copyFileSync(path.join(root,file),path.join(tmp,file));}
 fs.cpSync(path.join(root,'assets'),path.join(tmp,'assets'),{recursive:true});
 fs.writeFileSync(path.join(tmp,'includes/layout.php'),'<?php function layout_head($t,$d){echo \'<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f7f9f7;font-family:Arial,sans-serif}</style></head><body>\';}function layout_foot(){echo "</body></html>";}');
 fs.writeFileSync(path.join(tmp,'includes/auth.php'),'<?php function auth_require(){return ["id"=>7];}');
 fs.writeFileSync(path.join(tmp,'includes/credits.php'),'<?php function credits_get_balance($id,$f){return "24.50";}function credits_format_usd($v){return "$".number_format((float)$v,2);}');
 const html=execFileSync(process.env.PHP_BINARY||'php',[path.join(tmp,'topup.php')],{encoding:'utf8',env:{...process.env,WHOP_ENABLED:'true',WHOP_API_KEY:'fixture',WHOP_WEBHOOK_SECRET:'fixture',CRYPTO_DEPOSITS_ENABLED:'true'}});
 assert(!html.includes('Fatal error'));assert.equal((html.match(/<!doctype html>/g)||[]).length,1,'modal must not embed a second document');
 if(process.env.FUNDING_DOM_ONLY==='1'){try{await verifyDOM(html,root);}finally{fs.rmSync(tmp,{recursive:true,force:true});}return;}
 const server=http.createServer((req,res)=>{const url=new URL(req.url,'http://localhost');if(url.pathname==='/topup.php'){res.setHeader('Content-Type','text/html');res.end(html);return;}
  const file=path.join(tmp,url.pathname);if(!file.startsWith(tmp+path.sep)||!fs.existsSync(file)){res.writeHead(404).end();return;}res.setHeader('Content-Type',file.endsWith('.css')?'text/css':'application/javascript');res.end(fs.readFileSync(file));});
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));let browser;
 try{
  browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),args:['--no-sandbox']});
  const page=await browser.newPage({viewport:{width:1280,height:960}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  let quotes=[],created=0,checks=0;
  await page.route('**/api/topup/create.php',async route=>{quotes.push({data:route.request().postDataJSON(),key:route.request().headers()['idempotency-key']});await route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({ok:false,error:'Fixture retry'})});});
  const deposit={reference:'01H00000000000000000000001',status:'pending',token:'USDT',network:'BNB Smart Chain (BEP-20)',address:'0x1111111111111111111111111111111111111111',amount:'10.0037',requested:'10.00',credited:null,confirmations:0,confirmationsRequired:15,expiresAt:new Date(Date.now()+86400000).toISOString(),explorerUrl:null};
  await page.route('**/api/topup/crypto-deposit.php',async route=>{const b=route.request().postDataJSON();if(b.action==='create')created++;if(b.action==='check'){checks++;deposit.status=checks===1?'confirming':'credited';deposit.confirmations=checks===1?8:15;if(checks>1)deposit.credited='10.00';}await route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,deposit})});});
  await page.goto(`http://127.0.0.1:${server.address().port}/topup.php`);
  assert.equal(await page.locator('[data-choice]').count(),5);assert(await page.locator('#funding-checkout').isHidden());
  const screenshots=process.env.FUNDING_SCREENSHOTS_DIR;if(screenshots){fs.mkdirSync(screenshots,{recursive:true});await page.screenshot({path:path.join(screenshots,'funding-desktop.png'),fullPage:true});}
  await page.locator('[data-choice=card]').click();assert(await page.locator('#funding-checkout').isVisible());assert.equal(await page.locator('#funding-total').textContent(),'$10.50');
  await page.locator('#funding-amount').fill('1.79');assert.equal(await page.locator('#funding-total').textContent(),'$1.88');
  await page.locator('#funding-amount').fill('1.001');assert(await page.locator('#funding-submit').isDisabled());
  await page.locator('#funding-amount').fill('501');assert(await page.locator('#funding-submit').isDisabled());
  await page.locator('#funding-amount').fill('10.00');await page.locator('#funding-submit').click();await page.locator('#funding-error').waitFor({state:'visible'});
  await page.locator('[data-choice=apple]').click();await page.locator('#funding-submit').click();await page.locator('#funding-error').waitFor({state:'visible'});
  assert.equal(quotes.length,2);assert.equal(quotes[0].data.method,'whop');assert.equal(quotes[0].data.amount,'10.00');assert.equal(quotes[0].key,quotes[1].key,'switching presentation group must not duplicate the quote');
  for(const choice of ['google','local']){await page.locator(`[data-choice=${choice}]`).click();assert.equal(await page.locator(`[data-choice=${choice}]`).getAttribute('aria-pressed'),'true');}
  await page.locator('[data-choice=crypto]').click();const dialog=page.locator('#funding-crypto-dialog');assert(await dialog.isVisible());
  await dialog.locator('#deposit-create button[type=submit]').click();await dialog.locator('#deposit-details').waitFor({state:'visible'});assert.equal(created,1);assert.equal(await dialog.locator('#deposit-exact').textContent(),'10.0037');assert.equal(await dialog.locator('#deposit-qr svg').count(),1);
  await dialog.locator('#deposit-check button').click();await page.waitForFunction(()=>document.getElementById('deposit-state').textContent.includes('8/15'));assert.equal(await dialog.locator('#deposit-tx').inputValue(),'');
  await page.keyboard.press('Escape');assert(await dialog.isHidden());assert.equal(await page.evaluate(()=>document.body.style.overflow),'');
  await page.locator('[data-choice=crypto]').click();assert.equal(created,1,'reopening must preserve the existing invoice');await dialog.locator('#deposit-check button').click();await page.waitForFunction(()=>document.getElementById('deposit-state').textContent.includes('Credit added'));assert.equal(created,1);
  await page.keyboard.press('Escape');await page.setViewportSize({width:375,height:812});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'mobile page overflow');
  if(screenshots)await page.screenshot({path:path.join(screenshots,'funding-mobile.png'),fullPage:true});
  await page.locator('[data-choice=crypto]').click();assert(await page.evaluate(()=>{const e=document.querySelector('dialog');return e.scrollWidth<=e.clientWidth;}),'mobile modal overflow');
  if(screenshots)await page.screenshot({path:path.join(screenshots,'funding-crypto-mobile.png')});
  assert.deepEqual(errors,[]);console.log('PASS funding UI: five channels, cents/limits, shared Whop retry, crypto create/confirm/reopen, keyboard close, mobile layout, no runtime errors');
 }finally{if(browser)await browser.close();await new Promise(resolve=>server.close(resolve));fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1);});

async function verifyDOM(html,root){
 const {Window}=await import(require.resolve('happy-dom'));
assert(!/Warning:|Fatal error/.test(html));assert.equal((html.match(/<!doctype html>/g)||[]).length,1);
const w=new Window({url:'https://imeihub.test/topup.php'});w.document.write(html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/g,''));
const d=w.document,$=id=>d.getElementById(id),click=choice=>d.querySelector('[data-choice="'+choice+'"]').click();
let calls=[],created=0,checked=0;const dep={reference:'01H00000000000000000000001',status:'pending',token:'USDT',address:'0x1111111111111111111111111111111111111111',amount:'10.0037',credited:null,confirmations:0,confirmationsRequired:15,expiresAt:new Date(Date.now()+86400000).toISOString()};
w.fetch=async(url,opt)=>{let body=JSON.parse(opt.body);if(url.includes('crypto-deposit')){if(body.action==='create')created++;if(body.action==='check'){checked++;dep.status=checked===1?'confirming':'credited';dep.confirmations=checked===1?8:15;dep.credited=checked>1?'10.00':null;}return {ok:true,json:async()=>({ok:true,deposit:dep})};}calls.push({body,key:opt.headers['Idempotency-Key']});return {ok:false,json:async()=>({ok:false,error:'Retry fixture'})};};
w.eval(fs.readFileSync(root+'/assets/vendor/qrcode.js','utf8'));
for(const match of html.matchAll(/<script>([\s\S]*?)<\/script>/g))w.eval(match[1]);
w.eval(fs.readFileSync(root+'/assets/funding.js','utf8'));
const flush=()=>new Promise(r=>setTimeout(r,0));const input=value=>{$('funding-amount').value=value;$('funding-amount').dispatchEvent(new w.Event('input'));};
const submit=id=>$(id).dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
assert.equal(d.querySelectorAll('[data-choice]').length,5);assert($('funding-checkout').hidden);
click('card');assert(!$('funding-checkout').hidden);assert.equal($('funding-total').textContent,'$10.50');
input('1.79');assert.equal($('funding-total').textContent,'$1.88');input('1.001');assert($('funding-submit').disabled);input('501');assert($('funding-submit').disabled);
input('10.00');submit('funding-form');await flush();click('apple');submit('funding-form');await flush();assert.equal(calls.length,2);assert.equal(calls[0].key,calls[1].key);assert.equal(calls[0].body.method,'whop');
for(const choice of ['google','local']){click(choice);assert.equal(d.querySelector('[data-choice="'+choice+'"]').getAttribute('aria-pressed'),'true');}
click('crypto');assert($('funding-crypto-dialog').open);submit('deposit-create');await flush();assert.equal(created,1);assert.equal($('deposit-exact').textContent,'10.0037');assert.equal($('deposit-qr').querySelectorAll('svg').length,1);
submit('deposit-check');await flush();assert($('deposit-state').textContent.includes('8/15'));$('funding-close-crypto').click();assert(!$('funding-crypto-dialog').open);click('crypto');assert.equal(created,1);
submit('deposit-check');await flush();assert($('deposit-state').textContent.includes('Credit added'));assert(!$('deposit-wallet').hidden);assert.equal(created,1);
console.log('PASS DOM interactions: five methods, exact cents/limits, shared Whop retry, QR, optional TxID, confirming/credited states, modal reopen without duplicate invoice. Native layout/focus not tested.');
await w.happyDOM.abort();w.close();

}
