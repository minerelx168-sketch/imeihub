<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../includes/guest_checkout.php';
require_once __DIR__.'/../includes/guest_crypto.php';
require_once __DIR__.'/../includes/analytics.php';
require_once __DIR__.'/../includes/guest_notifications.php';
$n=0;function gcheck(bool $v,string $m):void{global $n;$n++;if(!$v)throw new RuntimeException($m);}
function greject(callable $f,string $m):void{try{$f();}catch(Throwable $e){gcheck(true,$m);return;}gcheck(false,$m);}
putenv('GUEST_CHECKOUT_SECRET='.str_repeat('test-only-secret',4));
$encrypted=guest_encrypt(['imei'=>'490154203237518','email'=>'fixture@example.test']);
gcheck(guest_decrypt($encrypted)['imei']==='490154203237518','encryption roundtrip');
gcheck(!str_contains($encrypted,'490154203237518'),'no plain identifiers');
greject(fn()=>guest_decrypt(substr($encrypted,0,-4).'AAAA'),'tamper rejected');
gcheck(guest_token('A')!==guest_token('B'),'capabilities bound to order');
gcheck(ih_analytics_context(['consent'=>'granted','client_id'=>'123.456','session_id'=>'123'])===null,'unsigned consent rejected');
$exp=time()+100;$_COOKIE['imeihub_analytics']=$exp.'.'.hash_hmac('sha256','analytics:'.$exp,guest_secret());
gcheck(ih_analytics_context(['consent'=>'granted','client_id'=>'123.456','session_id'=>'123'])!==null,'signed consent accepted');
gcheck(ih_analytics_context(['consent'=>'granted','client_id'=>'name@example.test','session_id'=>'123'])===null,'PII client ID rejected');
gcheck(ih_analytics_context(['consent'=>'denied','client_id'=>'123.456','session_id'=>'123'])===null,'denied consent rejected');
$at=ih_attribution_next(['landing_path'=>'/articles/carrier-check','utm_source'=>'chatgpt.com','utm_medium'=>'referral','imei'=>'490154203237518','email'=>'fixture@example.test'],null,1000);
gcheck(!isset($at['imei'])&&!isset($at['email']),'attribution allowlist strips personal data');
gcheck(ih_attribution_next(['landing_path'=>'/service.php'],$at,2000)===$at,'direct return preserves source and expiry');
$new=ih_attribution_next(['utm_source'=>'google','gclid'=>'click_test'],$at,2000);gcheck($new['captured_at']===2000&&$new['utm_source']==='google','new campaign replaces attribution');
$cookie=ih_attribution_sign($at);gcheck(ih_attribution_read($cookie,1001)===$at,'signed attribution round trip');
gcheck(ih_attribution_read($cookie.'x',1001)===null,'cookie tamper fails closed');
gcheck(ih_attribution_read($cookie,1000+30*86400)===null,'attribution expires after 30 days');
gcheck(ih_attribution_clean(['landing_path'=>'/guest-order.php','utm_source'=>'490154203237518','referrer_host'=>'name@example.test'])===[],'private paths and identifiers rejected');
gcheck(ih_consent_expiry($_COOKIE['imeihub_analytics'],$exp)===0,'consent expires');
if(in_array('--database',$argv,true)){
 $cfg=require __DIR__.'/../includes/config.php';if($cfg['db']['name']!=='imei_guest_test')throw new RuntimeException('Dedicated imei_guest_test database required');
 foreach(['GUEST_CHECKOUT_ENABLED=true','WHOP_ENABLED=true','WHOP_API_KEY=test-only','WHOP_WEBHOOK_SECRET=test-only','WHOP_MODE=live','APP_URL=https://imeihub.net','IMEI_API_KEY=test-only','GUEST_CRYPTO_ENABLED=true','GUEST_CRYPTO_ADDRESS=0x9999999999999999999999999999999999999999','GA4_ENABLED=true','GA4_SERVER_ENABLED=true','GA4_MP_API_SECRET=test-only','RESEND_API_KEY=test-only']as$env)putenv($env);
 $db=db();$db->exec("INSERT INTO service_prices(code,name,cost,active) VALUES('APPLE_FULL_GSX','Full report',2.30,1),('APPLE_BASIC','Basic report',0.10,1) ON DUPLICATE KEY UPDATE cost=VALUES(cost),active=1");
 $before=$db->query('SELECT (SELECT COUNT(*) FROM users) users,(SELECT COUNT(*) FROM credit_transactions) credits,(SELECT COUNT(*) FROM topup_orders) topups,(SELECT COUNT(*) FROM service_usages) usages')->fetch();
 $calls=0;$request=function($method,$path,$b,$key)use(&$calls){$calls++;if($path==='/variants')return ['id'=>'plan_'.substr($key,-26),'account'=>['id'=>$b['account_id']],'product'=>['id'=>$b['product_id']]];return ['id'=>'ch_'.substr($key,-26),'account_id'=>$b['account_id'],'variant'=>['id'=>$b['variant_id'],'billing_type'=>'one_time','currency'=>'usd','initial_price'=>2.42],'effective_payment_method_configuration'=>whop_methods(),'purchase_url'=>'https://whop.com/checkout/test'];};
 $body=['key'=>bin2hex(random_bytes(16)),'code'=>'APPLE_FULL_GSX','quoted_cents'=>230,'method'=>'card','imei'=>'490154203237518','email'=>'fixture@example.test','terms'=>true,'analytics'=>['consent'=>'granted','client_id'=>'123.456','session_id'=>'123']];$visitor=str_repeat('1',64);
 $r=guest_create($body,$visitor,$request);$again=guest_create($body,$visitor,$request);gcheck($r===$again&&$calls===2,'duplicate create one checkout');
 $bad=$body;$bad['email']='other@example.test';greject(fn()=>guest_create($bad,$visitor,$request),'key cannot change recipient');
 $bad=$body;$bad['key']=bin2hex(random_bytes(16));$bad['quoted_cents']=1;greject(fn()=>guest_create($bad,$visitor,$request),'client price tampering');
 $bad=$body;$bad['key']=bin2hex(random_bytes(16));$bad['code']='APPLE_BASIC';$bad['quoted_cents']=10;greject(fn()=>guest_create($bad,$visitor,$request),'sub dollar card does not charge member');
 greject(fn()=>guest_authorize($r['reference'],str_repeat('0',64)),'wrong capability rejected');
 $o=guest_authorize($r['reference'],$r['token']);gcheck($o['charge_cents']===242,'5 percent exact cents');
 $submitted=0;$supplier=function()use(&$submitted){$submitted++;return ['status'=>'success','brand'=>'Fixture','model'=>'Test','details'=>['Carrier'=>'Test']];};
 guest_fulfill($o['public_id'],$supplier);gcheck($submitted===0,'unpaid does not call supplier');
 $money=fn($s)=>['amount'=>$s,'currency'=>'usd','decimals'=>2];
 $payment=['id'=>'pay_'.$o['public_id'],'account_id'=>$o['account_id'],'product_id'=>$o['product_id'],'variant_id'=>$o['variant_id'],'checkout_configuration_id'=>$o['checkout_id'],'metadata'=>['integration'=>GUEST_INTEGRATION,'invoice_reference'=>$o['public_id']],'currency'=>'usd','billing_reason'=>'one_time','payment_method_type'=>'card','status'=>'paid','substatus'=>'succeeded','subtotal'=>$money('2.42'),'total'=>$money('2.42'),'tax_amount'=>null,'tax_behavior'=>'inclusive','refunded_amount'=>null];
 $settle=fn($p)=>whop_settle($p['id'],fn()=>$p);
 foreach(['account_id','product_id','variant_id','checkout_configuration_id']as$f){$bad=$payment;$bad[$f]='wrong';greject(fn()=>$settle($bad),'binding '.$f);}
 $bad=$payment;$bad['subtotal']=$money('0.01');greject(fn()=>$settle($bad),'underpayment rejected');
 $bad=$payment;$bad['payment_method_type']='crypto';greject(fn()=>$settle($bad),'Whop crypto rejected');
 $settle($payment);$settle($payment);gcheck(guest_order($o['public_id'])['payment_status']==='paid','authoritative paid');
 guest_fulfill($o['public_id'],$supplier);guest_fulfill($o['public_id'],$supplier);gcheck($submitted===1,'supplier exactly one submission');
 $o=guest_order($o['public_id']);gcheck(isset(guest_view($o)['result']),'paid delivered result');
 $sent=[];$send=function($p)use(&$sent){$sent[]=$p;return true;};ih_analytics_purchase($o,$send);ih_analytics_purchase($o,$send);gcheck(count($sent)===1,'purchase once');
 gcheck($sent[0]['events'][0]['params']['value']===2.3,'purchase service revenue excludes fee');gcheck(!str_contains(json_encode($sent),'fixture@example.test')&&!str_contains(json_encode($sent),'490154203237518'),'no PII analytics');
 $mail=[];$mailSend=function($b)use(&$mail){$mail[]=$b;return true;};guest_notify($o,$mailSend);guest_notify($o,$mailSend);gcheck(count($mail)===1,'notification claimed once');
 $bad=$payment;$bad['substatus']='dispute_under_review';$settle($bad);gcheck(!isset(guest_view(guest_order($o['public_id']))['result']),'dispute suppresses result');
 $bad=$payment;$bad['substatus']='refunded';$bad['refunded_amount']=$money('2.42');$settle($bad);gcheck(guest_order($o['public_id'])['payment_status']==='refunded','refund status verified');
 $bad=$payment;$bad['id']='pay_other';greject(fn()=>$settle($bad),'second payment quarantined');
 $body['key']=bin2hex(random_bytes(16));$r2=guest_create($body,$visitor,$request);$o2=guest_order($r2['reference']);
 $db->prepare("UPDATE guest_orders SET payment_status='paid' WHERE public_id=?")->execute([$o2['public_id']]);
 $uncertain=0;$timeout=function()use(&$uncertain){$uncertain++;throw new RuntimeException('Transport lost');};guest_fulfill($o2['public_id'],$timeout);guest_fulfill($o2['public_id'],$timeout);gcheck($uncertain===1&&guest_order($o2['public_id'])['fulfillment_status']==='review','uncertain supplier never repeated');
 // Reuse the production receipt verifier with a fake chain, never a real transfer.
 $clock=time();$tx='0x'.bin2hex(random_bytes(32));$hash='0x'.str_repeat('b',64);$amount=23001;$height=100;$block=120;$when=$clock;
 $toHex=function(int $n):string{$d=(string)$n.str_repeat('0',14);$h='';while($d!==''&&$d!=='0'){$q='';$carry=0;foreach(str_split($d)as$c){$v=$carry*10+(int)$c;$q.=(string)intdiv($v,16);$carry=$v%16;}$h=dechex($carry).$h;$d=ltrim($q,'0');}return '0x'.str_pad($h,64,'0',STR_PAD_LEFT);};
 $rpc=function($method,$params)use(&$height,&$when,&$amount,$block,$hash,$toHex){
  if($method==='eth_chainId')return '0x38';
  if($method==='eth_getBlockByNumber'){$h=in_array($params[0],['latest','finalized'],true)?$height:hexdec($params[0]);return ['number'=>'0x'.dechex($h),'timestamp'=>'0x'.dechex($when),'hash'=>$hash];}
  if($method==='eth_getLogs')return [];
  if($method==='eth_getTransactionReceipt')return ['transactionHash'=>$params[0],'status'=>'0x1','blockNumber'=>'0x'.dechex($block),'blockHash'=>$hash,'logs'=>[['address'=>CD_TOKENS['USDT'],'transactionHash'=>$params[0],'blockNumber'=>'0x'.dechex($block),'blockHash'=>$hash,'logIndex'=>'0x0','data'=>$toHex($amount),'topics'=>[CD_TRANSFER,'0x'.str_repeat('0',24).str_repeat('2',40),'0x'.str_repeat('0',24).str_repeat('9',40)]]]];
  throw new RuntimeException('Unexpected RPC');
 };
 // A separate fixture order avoids creating any external payment configuration.
 $id=ulid();$db->prepare("INSERT INTO guest_orders(public_id,idempotency_key,request_hash,service_code,service_name,provider_service,provider_type,details_encrypted,price_cents,charge_cents,method) VALUES(?,?,?,?,?,?,?,?,?,?,'crypto')")->execute([$id,hash('sha256',$id),hash('sha256',$id),'APPLE_BASIC','Basic','1','php',guest_encrypt(['imei'=>'490154203237518','email'=>'fixture@example.test']),10,10]);
 $co=guest_order($id);guest_crypto_create($co,'USDT',$rpc);guest_crypto_create($co,'USDT',$rpc);$q=$db->prepare('SELECT * FROM guest_crypto_invoices WHERE public_id=?');$q->execute([$id]);$ci=$q->fetch();
 $amount=(int)$ci['amount_e4'];$when=(int)$ci['created_epoch']+1;$height=125;guest_crypto_process($co,$tx,$rpc);gcheck(guest_order($id)['payment_status']==='pending','crypto confirmations gate');
 $height=140;$amount++;guest_crypto_process($co,$tx,$rpc);gcheck(guest_order($id)['payment_status']==='pending','crypto exact amount required');
 $amount--;guest_crypto_process($co,$tx,$rpc);guest_crypto_process($co,$tx,$rpc);gcheck(guest_order($id)['payment_status']==='paid','crypto paid once');
 $after=$db->query('SELECT (SELECT COUNT(*) FROM users) users,(SELECT COUNT(*) FROM credit_transactions) credits,(SELECT COUNT(*) FROM topup_orders) topups,(SELECT COUNT(*) FROM service_usages) usages')->fetch();gcheck($before===$after,'guest leaves members credit topups and usages untouched');
 // Concurrent fulfilment must preserve the durable submission claim.
 $body['key']=bin2hex(random_bytes(16));$r3=guest_create($body,$visitor,$request);
 $db->prepare("UPDATE guest_orders SET payment_status='paid' WHERE public_id=?")->execute([$r3['reference']]);
 if(function_exists('pcntl_fork')){
  $q=null;$db=null;db_disconnect();$children=[];$countFile=tempnam(sys_get_temp_dir(),'guest-supplier-');
  for($i=0;$i<3;$i++){$pid=pcntl_fork();if($pid===0){try{guest_fulfill($r3['reference'],function()use($countFile){file_put_contents($countFile,"called\n",FILE_APPEND|LOCK_EX);usleep(100000);return ['status'=>'success','details'=>[]];});exit(0);}catch(Throwable $e){exit(str_contains($e->getMessage(),'busy')?0:1);}}$children[]=$pid;}
  foreach($children as$pid){pcntl_waitpid($pid,$status);gcheck(pcntl_wexitstatus($status)===0,'concurrent worker exits safely');}
  gcheck(count(file($countFile))===1,'concurrent workers call supplier once');unlink($countFile);db_disconnect();$db=db();
 }
 $db->exec("INSERT INTO users(email) VALUES('member-analytics@example.test')");$uid=(int)$db->lastInsertId();$mid=ulid();
 $db->prepare("INSERT INTO service_usages(public_id,user_id,service_code,cost,input,status) VALUES(?,?,'APPLE_BASIC',0.10,'{}','SUCCESS')")->execute([$mid,$uid]);
 $ctx=json_encode(['consent'=>'granted','client_id'=>'123.456','session_id'=>'123','captured_at'=>time()]);
 $db->prepare('INSERT INTO imeihub_ga4_member_context(public_id,context_json,visitor_hash) VALUES(?,?,?)')->execute([$mid,$ctx,str_repeat('a',64)]);
 $memberEvents=[];$sender=function($p)use(&$memberEvents){$memberEvents[]=$p;return true;};
 ih_analytics_members($sender);gcheck(count($memberEvents)===0,'member success without charge is not a purchase');
 $db->prepare("INSERT INTO credit_transactions(user_id,amount,type,reference_type,reference_id,balance_after) VALUES(?,-0.10,'USAGE','ServiceUsage',?,0.00)")->execute([$uid,$mid]);
 ih_analytics_members($sender);ih_analytics_members($sender);gcheck(count($memberEvents)===1,'member purchase verified and emitted once');
 gcheck($memberEvents[0]['events'][0]['params']['customer_type']==='member','member analytics distinguished');
 // Ambiguous GA transport is claimed once and never blindly replayed.
 $un=guest_order($r3['reference']);$un['analytics_context']=$ctx;$attempts=0;
 ih_analytics_purchase($un,function()use(&$attempts){$attempts++;return false;});ih_analytics_purchase($un,function()use(&$attempts){$attempts++;return true;});gcheck($attempts===1,'uncertain analytics not retried');

}
echo "PASS $n guest checks\n";
