<?php
declare(strict_types=1);
require_once __DIR__.'/whop.php';
require_once __DIR__.'/functions.php';
const GUEST_INTEGRATION = 'imeihub-guest-v1';
function guest_config(): array { return (require __DIR__.'/config.php')['guest']; }
function guest_secret(): string {
    $s=guest_config()['secret'];
    if(strlen($s)<32) throw new RuntimeException('Guest secret is not configured');
    return hash('sha256',$s,true);
}
function guest_token(string $id): string { return hash_hmac('sha256','order:'.$id,guest_secret()); }
function guest_encrypt(array $value): string {
    $iv=random_bytes(12); $tag='';
    $cipher=openssl_encrypt(json_encode($value,JSON_THROW_ON_ERROR),'aes-256-gcm',guest_secret(),OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false) throw new RuntimeException('Encryption failed');
    return base64_encode($iv.$tag.$cipher);
}
function guest_decrypt(string $value): array {
    $v=base64_decode($value,true);
    if($v===false||strlen($v)<29) throw new RuntimeException('Invalid encrypted data');
    $plain=openssl_decrypt(substr($v,28),'aes-256-gcm',guest_secret(),OPENSSL_RAW_DATA,substr($v,0,12),substr($v,12,16));
    if($plain===false) throw new RuntimeException('Decryption failed');
    return json_decode($plain,true,64,JSON_THROW_ON_ERROR);
}
function guest_order(string $id): array {
    $q=db()->prepare('SELECT * FROM guest_orders WHERE public_id=?');$q->execute([$id]);
    return $q->fetch() ?: throw new InvalidArgumentException('Order not found');
}
function guest_authorize(string $id,string $token): array {
    if(!preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D',$id)||!hash_equals(guest_token($id),$token)) throw new InvalidArgumentException('Private order link is invalid');
    return guest_order($id);
}
function guest_quote(string $code): array {
    $map=require __DIR__.'/../data/service_provider_map.php';
    $entry=$map[$code]??null;
    if(!$entry) throw new InvalidArgumentException('Paid report unavailable');
    $q=db()->prepare('SELECT code,name,cost FROM service_prices WHERE code=? AND active=1');$q->execute([$code]);$s=$q->fetch();
    if(!$s) throw new InvalidArgumentException('Paid report unavailable');
    $cents=whop_cents((string)$s['cost']);
    if($cents<1||$cents>100000) throw new InvalidArgumentException('Price outside guest range');
    return ['code'=>$code,'name'=>$s['name'],'cents'=>$cents,'provider_service'=>(string)(is_array($entry)?$entry['id']:$entry),'provider_type'=>is_array($entry)?($entry['type']??'php'):'php'];
}
function guest_lock(string $name,callable $fn): mixed {
    $db=db();$name='guest:'.substr(hash('sha256',$name),0,50);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$name]);
    if((int)$q->fetchColumn()!==1) throw new RuntimeException('Order busy; retry shortly');
    try{return $fn();}finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);}
}
function guest_create(array $b,string $visitor,?callable $request=null): array {
    $cfg=guest_config();$whop=whop_config();$request??=whop_api(...);
    $method=(string)($b['method']??'');
    if(!in_array($method,['card','crypto'],true)||!$cfg['enabled'])throw new InvalidArgumentException('Guest checkout unavailable');
    if(!preg_match('/^[a-zA-Z0-9_-]{16,80}$/D',(string)($b['key']??''))||!preg_match('/^[a-f0-9]{64}$/D',$visitor))throw new InvalidArgumentException('Invalid request key');
    $imei=(string)($b['imei']??'');$email=trim((string)($b['email']??''));
    if(!preg_match('/^[0-9]{15}$/D',$imei)||!imei_is_valid($imei)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||($b['terms']??false)!==true)throw new InvalidArgumentException('Enter a valid IMEI, email and accept the terms');
    $app=(require __DIR__.'/config.php')['app']['url'];
    if(!str_starts_with($app,'https://'))throw new RuntimeException('HTTPS is required');
    $idem=hash_hmac('sha256',$visitor.':'.$b['key'],guest_secret());
    $fingerprint=hash_hmac('sha256',json_encode([$b['code']??'',$imei,$email,$method,$b['token']??'USDT']),guest_secret());
    return guest_lock('create:'.$idem,function()use($b,$method,$imei,$email,$idem,$fingerprint,$request,$cfg,$whop,$visitor){
        $db=db();$q=$db->prepare('SELECT * FROM guest_orders WHERE idempotency_key=?');$q->execute([$idem]);$o=$q->fetch();
        if($o&& !hash_equals($o['request_hash'],$fingerprint))throw new InvalidArgumentException('Request key already used');
        if(!$o){
            $q=$db->prepare('SELECT COUNT(*) FROM guest_orders WHERE analytics_visitor=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 DAY)');$q->execute([hash_hmac('sha256','visitor:'.$visitor,guest_secret())]);
            if((int)$q->fetchColumn()>=10)throw new InvalidArgumentException('Daily guest order limit reached');
            $s=guest_quote((string)($b['code']??''));
            if((int)($b['quoted_cents']??0)!==$s['cents'])throw new InvalidArgumentException('Price changed; reload the quote');
            if($method==='card'&&($s['cents']<100||!$whop['enabled']||!$whop['api_key']||!$whop['webhook_secret']))throw new InvalidArgumentException('Card guest checkout requires a service priced at least $1; use member credits or crypto');
            $api=(require __DIR__.'/config.php')['api'];
            if(!$api['key']||str_starts_with($api['key'],'replace-with')||$api['provider']==='demo')throw new RuntimeException('Live report provider is not ready');
            $id=ulid();$charge=$s['cents']+($method==='card'?intdiv($s['cents']*5+50,100):0);
            require_once __DIR__.'/analytics.php';
            $ctx=ih_analytics_context($b['analytics']??[]);
            $db->prepare('INSERT INTO guest_orders(public_id,idempotency_key,request_hash,service_code,service_name,provider_service,provider_type,details_encrypted,price_cents,charge_cents,method,account_id,product_id,mode,analytics_context,analytics_visitor) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
              ->execute([$id,$idem,$fingerprint,$s['code'],$s['name'],$s['provider_service'],$s['provider_type'],guest_encrypt(['imei'=>$imei,'email'=>$email]),$s['cents'],$charge,$method,$whop['account_id'],$whop['product_id'],$whop['mode'],json_encode($ctx),hash_hmac('sha256','visitor:'.$visitor,guest_secret())]);
            $o=guest_order($id);
        }
        if($o['payment_status']==='pending'){
            if($method==='card')guest_card_checkout($o,$request);
            else {require_once __DIR__.'/guest_crypto.php';guest_crypto_create($o,(string)($b['token']??'USDT'));}
        }
        $o=guest_order($o['public_id']);
        return ['ok'=>true,'reference'=>$o['public_id'],'token'=>guest_token($o['public_id']),'url'=>$o['checkout_url'],'receipt'=>'/guest-order.php#'.$o['public_id'].'.'.guest_token($o['public_id'])];
    });
}
function guest_card_checkout(array $o,callable $request): void {
    if($o['checkout_url'])return;
    $cfg=whop_config();
    if($cfg['mode']!==$o['mode']||$cfg['account_id']!==$o['account_id'])throw new RuntimeException('Payment environment changed');
    $meta=['integration'=>GUEST_INTEGRATION,'invoice_reference'=>$o['public_id']];
    if(!$o['variant_id']){
        $v=$request('POST','/variants',['account_id'=>$o['account_id'],'product_id'=>$o['product_id'],'billing_type'=>'one_time','currency'=>'usd','initial_price'=>$o['charge_cents']/100,'visibility'=>'hidden','release_method'=>'buy_now','stock'=>1,'unlimited_stock'=>false,'allow_multiple_quantity'=>false,'adaptive_pricing_enabled'=>true,'three_ds_level'=>'mandate_challenge','title'=>'IMEI check report','metadata'=>$meta,'payment_method_configuration'=>whop_methods()],'imeihub-guest-variant-'.$o['public_id']);
        if(!preg_match('/^plan_[A-Za-z0-9]+$/D',$v['id']??'')||($v['account']['id']??'')!==$o['account_id']||($v['product']['id']??'')!==$o['product_id'])throw new RuntimeException('Unexpected variant');
        $o['variant_id']=$v['id'];db()->prepare('UPDATE guest_orders SET variant_id=? WHERE public_id=?')->execute([$v['id'],$o['public_id']]);
    }
    $app=(require __DIR__.'/config.php')['app']['url'];
    $c=$request('POST','/checkout_configurations',['account_id'=>$o['account_id'],'variant_id'=>$o['variant_id'],'mode'=>'payment','metadata'=>$meta,'payment_method_configuration'=>whop_methods(),'redirect_url'=>$app.'/guest-order.php#'.$o['public_id'].'.'.guest_token($o['public_id'])],'imeihub-guest-checkout-'.$o['public_id']);
    $u=parse_url($c['purchase_url']??'');$v=$c['variant']??[];
    if(($c['account_id']??'')!==$o['account_id']||($v['id']??'')!==$o['variant_id']||($v['billing_type']??'')!=='one_time'||($v['currency']??'')!=='usd'||whop_cents(number_format((float)($v['initial_price']??-1),2,'.',''))!==(int)$o['charge_cents']||!preg_match('/^ch_[A-Za-z0-9]+$/D',$c['id']??'')||($u['scheme']??'')!=='https'||($u['host']??'')!==($o['mode']==='live'?'whop.com':'sandbox.whop.com')||isset($u['user'])||isset($u['port'])||array_diff(['crypto','crypto_subscription'],$c['effective_payment_method_configuration']['disabled']??[]))throw new RuntimeException('Unexpected checkout');
    db()->prepare('UPDATE guest_orders SET checkout_id=?,checkout_url=? WHERE public_id=?')->execute([$c['id'],$c['purchase_url'],$o['public_id']]);
}
/** Invoked only inside whop_settle's serialized authoritative API read. */
function guest_whop_settle(array $p): void {
    $id=(string)($p['metadata']['invoice_reference']??'');
    guest_lock('order:'.$id,function()use($id,$p){
        $o=guest_order($id);$cfg=whop_config();
        if($o['method']!=='card'||$o['mode']!==$cfg['mode']||$o['account_id']!==$cfg['account_id'])throw new RuntimeException('Guest environment mismatch');
        // Reuse the strict amount, tax, method, refund and dispute validator without changing wallet rules.
        $validated=$p;$validated['metadata']['integration']=WHOP_INTEGRATION;
        $target=whop_target($validated,$o+['credit_cents'=>(int)$o['charge_cents'],'credited_cents'=>$o['paid_at']?(int)$o['charge_cents']:0]);
        if($o['payment_id']&&$o['payment_id']!==$p['id'])throw new RuntimeException('Multiple guest payments require review');
        if($target===null)return;
        $state=$target===(int)$o['charge_cents']?'paid':'review';
        if(in_array($p['substatus']??'',['refunded','auto_refunded'],true))$state='refunded';
        db()->prepare("UPDATE guest_orders SET payment_id=?,payment_status=?,paid_at=IF(?='paid',COALESCE(paid_at,NOW()),paid_at) WHERE public_id=?")->execute([$p['id'],$state,$state,$id]);
    });
}
function guest_fulfill(string $id,?callable $submit=null,?callable $poll=null): void {
    guest_lock('order:'.$id,function()use($id,$submit,$poll){
        $o=guest_order($id);
        if($o['fulfillment_status']==='submitting'&&$o['submission_started_at']&&strtotime($o['submission_started_at'])<time()-300){
            db()->prepare("UPDATE guest_orders SET fulfillment_status='review',last_error='Interrupted supplier request; do not resubmit' WHERE public_id=?")->execute([$id]);return;
        }
        if($o['payment_status']!=='paid'||!in_array($o['fulfillment_status'],['pending','processing'],true))return;
        require_once __DIR__.'/imei_provider.php';
        $submit??=imei_provider_lookup(...);$poll??=imei_provider_query_dhru(...);
        if($o['fulfillment_status']==='pending'){
            // Durable claim BEFORE network I/O. Crashes/timeouts never automatically resubmit a paid supplier order.
            db()->prepare("UPDATE guest_orders SET fulfillment_status='submitting',submission_started_at=NOW() WHERE public_id=? AND fulfillment_status='pending'")->execute([$id]);
            $details=guest_decrypt($o['details_encrypted']);
            try{$r=$submit($details['imei'],$o['provider_service'],$o['provider_type']);}
            catch(Throwable $e){db()->prepare("UPDATE guest_orders SET fulfillment_status='review',last_error='Supplier response uncertain; do not resubmit' WHERE public_id=?")->execute([$id]);return;}
        }else{
            if(!$o['provider_order_id'])return;
            $r=$poll($o['provider_order_id']);
        }
        if(($r['status']??'')==='success'){
            $safe=['brand'=>$r['brand']??null,'model'=>$r['model']??null,'details'=>$r['details']??[]];
            db()->prepare("UPDATE guest_orders SET fulfillment_status='delivered',result_encrypted=?,delivered_at=NOW(),last_error=NULL WHERE public_id=?")->execute([guest_encrypt($safe),$id]);
        }elseif(($r['status']??'')==='processing'&&!empty($r['provider_order_id'])){
            db()->prepare("UPDATE guest_orders SET fulfillment_status='processing',provider_order_id=? WHERE public_id=?")->execute([$r['provider_order_id'],$id]);
        }elseif($o['fulfillment_status']==='processing'&&($r['status']??'')==='processing'){
            return;
        }else{
            db()->prepare("UPDATE guest_orders SET fulfillment_status='review',last_error='Supplier result requires review or original-method refund' WHERE public_id=?")->execute([$id]);
        }
    });
}
function guest_view(array $o): array {
    $v=['ok'=>true,'reference'=>$o['public_id'],'service'=>$o['service_name'],'payment'=>$o['payment_status'],'fulfillment'=>$o['fulfillment_status'],'price'=>whop_decimal((int)$o['price_cents']),'total'=>whop_decimal((int)$o['charge_cents'])];
    if($o['payment_status']==='paid'&&$o['fulfillment_status']==='delivered')$v['result']=guest_decrypt($o['result_encrypted']);
    if($o['method']==='crypto'){
        $q=db()->prepare('SELECT * FROM guest_crypto_invoices WHERE public_id=?');$q->execute([$o['public_id']]);$c=$q->fetch();
        if($c)$v['crypto']=['address'=>$c['destination'],'token'=>$c['token'],'amount'=>whop_decimal(intdiv((int)$c['amount_e4'],100)).str_pad((string)((int)$c['amount_e4']%100),2,'0',STR_PAD_LEFT),'network'=>'BNB Smart Chain (BEP-20)','expires'=>gmdate('c',(int)$c['expires_epoch'])];
    }
    return $v;
}
