<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
function ih_analytics_config(): array {return (require __DIR__.'/config.php')['analytics'];}
function ih_analytics_head(): void {
    $c=ih_analytics_config();
    if(!$c['enabled']||$c['measurement_id']!=='G-FLX8X5L00G')return;
    echo '<script defer src="/assets/analytics.js" data-measurement-id="G-FLX8X5L00G"></script>';
}
function ih_analytics_context(mixed $input): ?array {
    $cookie=explode('.',(string)($_COOKIE['imeihub_analytics']??''));
    if(count($cookie)!==2||!ctype_digit($cookie[0])||(int)$cookie[0]<time())return null;
    require_once __DIR__.'/guest_checkout.php';
    if(!hash_equals(hash_hmac('sha256','analytics:'.$cookie[0],guest_secret()),$cookie[1]))return null;
    if(!is_array($input)||($input['consent']??'')!=='granted')return null;
    $cid=(string)($input['client_id']??'');$sid=(string)($input['session_id']??'');
    if(!preg_match('/^[0-9]{1,20}\.[0-9]{1,20}$/D',$cid)||!preg_match('/^[0-9]{1,20}$/D',$sid))return null;
    return ['consent'=>'granted','client_id'=>$cid,'session_id'=>$sid,'captured_at'=>time()];
}
function ih_analytics_purchase(array $o,?callable $send=null): void {
    $cfg=ih_analytics_config();$ctx=json_decode($o['analytics_context']??'null',true);
    if(!$cfg['enabled']||!$cfg['server_enabled']||!$cfg['secret']||$cfg['measurement_id']!=='G-FLX8X5L00G'||$o['payment_status']!=='paid'||$o['fulfillment_status']!=='delivered'||($o['method']==='card'&&$o['mode']!=='live')||!$ctx||($ctx['consent']??'')!=='granted'||time()-($ctx['captured_at']??0)>48*3600)return;
    $member=($o['method']??'')==='credit';
    $transaction=($member?'imeihub-member-':'imeihub-guest-').$o['public_id'];
    $q=db()->prepare("INSERT IGNORE INTO imeihub_ga4_events(transaction_id,state) VALUES(?,'uncertain')");$q->execute([$transaction]);
    if($q->rowCount()!==1)return;
    // No automatic retries after a crash/timeout: GA4 has no exactly-once acknowledgement.
    $payload=['client_id'=>$ctx['client_id'],'consent'=>['ad_user_data'=>'DENIED','ad_personalization'=>'DENIED'],'events'=>[['name'=>'purchase','params'=>['transaction_id'=>$transaction,'value'=>(int)$o['price_cents']/100,'currency'=>'USD','session_id'=>$ctx['session_id'],'engagement_time_msec'=>1,'customer_type'=>$member?'member':'guest','payment_method'=>$o['method'],'items'=>[['item_id'=>$o['service_code'],'item_name'=>$o['service_name'],'price'=>(int)$o['price_cents']/100,'quantity'=>1]]]]]];
    if($send){$ok=$send($payload);}else{
        $url='https://www.google-analytics.com/mp/collect?'.http_build_query(['measurement_id'=>$cfg['measurement_id'],'api_secret'=>$cfg['secret']]);
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false]);
        $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$ok=$raw!==false&&$status>=200&&$status<300;
    }
    if($ok)db()->prepare("UPDATE imeihub_ga4_events SET state='submitted' WHERE transaction_id=?")->execute([$transaction]);
}

/** Read-only observation of completed, net-charged member usage; never changes credit rows. */
function ih_analytics_members(?callable $send=null): void {
    $rows=db()->query("SELECT u.*,c.context_json,p.name FROM imeihub_ga4_member_context c JOIN service_usages u ON u.public_id=c.public_id JOIN service_prices p ON p.code=u.service_code JOIN users m ON m.id=u.user_id WHERE u.status='SUCCESS' AND u.cost>0 AND m.is_admin=0 AND c.created_at>DATE_SUB(NOW(),INTERVAL 48 HOUR) AND NOT EXISTS (SELECT 1 FROM imeihub_ga4_events e WHERE e.transaction_id=CONCAT('imeihub-member-',u.public_id)) AND (SELECT COALESCE(SUM(t.amount),0) FROM credit_transactions t WHERE t.reference_type='ServiceUsage' AND t.reference_id=u.public_id AND t.user_id=u.user_id)=-u.cost ORDER BY c.created_at LIMIT 100")->fetchAll();
    foreach($rows as$u)ih_analytics_purchase(['public_id'=>$u['public_id'],'method'=>'credit','mode'=>'live','payment_status'=>'paid','fulfillment_status'=>'delivered','analytics_context'=>$u['context_json'],'price_cents'=>whop_cents((string)$u['cost']),'service_code'=>$u['service_code'],'service_name'=>$u['name']],$send);
}
