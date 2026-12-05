<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
require_once __DIR__.'/ulid.php';
class CryptoReviewException extends RuntimeException {}
const CD_TRANSFER='0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
const CD_TOKENS=['USDT'=>'0x55d398326f99059ff775485246999027b3197955','USDC'=>'0x8ac76a51cc950d9822d68b83fe1ad97b32cd580d'];
function cd_config():array { return (require __DIR__.'/config.php')['crypto_deposits']; }
function cd_decimal(int $n,int $digits=2):string {
    $scale=10**$digits;
    return intdiv($n,$scale).'.'.str_pad((string)($n%$scale),$digits,'0',STR_PAD_LEFT);
}
function cd_uint(string $hex):int {
    if(!preg_match('/^0x[0-9a-fA-F]{1,13}$/D',$hex))throw new RuntimeException('Invalid chain integer');
    return (int)hexdec($hex);
}
/** uint256 to decimal without floating point or an optional GMP dependency. */
function cd_raw_decimal(string $hex):string {
    if(!preg_match('/^0x[0-9a-fA-F]{64}$/D',$hex))throw new RuntimeException('Invalid token units');
    $result='0';
    foreach(str_split(substr($hex,2))as$char){
        $carry=hexdec($char);$next='';
        for($i=strlen($result)-1;$i>=0;$i--){$v=((int)$result[$i])*16+$carry;$next=($v%10).$next;$carry=intdiv($v,10);}
        while($carry){$next=($carry%10).$next;$carry=intdiv($carry,10);}
        $result=ltrim($next,'0')?:'0';
    }
    return $result;
}
/** Both supported Binance-Peg tokens use 18 decimals. Never round identifying dust up. */
function cd_e4(string $raw):?int {
    if(!preg_match('/^[0-9]+$/D',$raw))return null;
    $raw=str_pad($raw,19,'0',STR_PAD_LEFT);
    if(substr($raw,-14)!==str_repeat('0',14))return null;
    $e4=ltrim(substr($raw,0,-14),'0')?:'0';
    if(strlen($e4)>10)return null;
    return (int)$e4;
}
function cd_rpc(string $method,array $params=[]):mixed {
    $url=cd_config()['rpc_url'];$u=parse_url($url);
    if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass']))throw new RuntimeException('HTTPS RPC required');
    $ch=curl_init($url);$bytes='';
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params],JSON_THROW_ON_ERROR),
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$bytes){if(strlen($bytes)+strlen($chunk)>12000000)return 0;$bytes.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if($ok===false||$status!==200)throw new RuntimeException('Chain provider unavailable');
    $body=json_decode($bytes,true,128,JSON_THROW_ON_ERROR);
    if(!is_array($body)||($body['id']??null)!==1||isset($body['error'])||!array_key_exists('result',$body))throw new RuntimeException('Invalid chain provider response');
    return $body['result'];
}
function cd_header(mixed $b):array {
    if(!is_array($b)||!preg_match('/^0x[0-9a-fA-F]{64}$/D',$b['hash']??''))throw new RuntimeException('Invalid chain block');
    return ['number'=>cd_uint($b['number']??''),'timestamp'=>cd_uint($b['timestamp']??''),'hash'=>strtolower($b['hash'])];
}
function cd_chain(callable $rpc):array {
    if(cd_uint((string)$rpc('eth_chainId',[]))!==56)throw new RuntimeException('Wrong chain');
    $head=cd_header($rpc('eth_getBlockByNumber',['latest',false]));
    $final=cd_header($rpc('eth_getBlockByNumber',['finalized',false]));
    if($final['number']>$head['number'])throw new RuntimeException('Inconsistent finality');
    return [$head,$final];
}
function cd_create(int $uid,int $cents,string $token,string $key,?callable $rpc=null):array {
    $cfg=cd_config();$rpc??=cd_rpc(...);
    if(!$cfg['enabled'])throw new RuntimeException('Crypto deposits unavailable');
    if($cents<100||$cents>300000||!isset(CD_TOKENS[$token])||!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$key))throw new InvalidArgumentException('Invalid deposit request');
    $dest=strtolower($cfg['address']);
    if(!preg_match('/^0x[0-9a-f]{40}$/D',$dest)||$dest==='0x'.str_repeat('0',40))throw new RuntimeException('Receiving address unavailable');
    // A guest-only address must never subsequently become a member deposit route.
    $guest=(require __DIR__.'/config.php')['guest'];
    if($dest===strtolower($guest['crypto_address']))throw new RuntimeException('Address reserved for guest payments');
    try{$q=db()->prepare('SELECT 1 FROM guest_crypto_invoices WHERE destination=? LIMIT 1');$q->execute([$dest]);if($q->fetchColumn())throw new RuntimeException('Address reserved by guest history');}
    catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;}
    // One route lock serializes allocation permanently, including retries from another user.
    $db=db();$lock='cd-route:'.substr(hash('sha256',$dest.CD_TOKENS[$token]),0,45);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)throw new RuntimeException('Deposit creation busy');
    try{
        $idem=hash('sha256','crypto-deposit:'.$uid.':'.$key);
        $q=$db->prepare('SELECT * FROM crypto_deposits WHERE idempotency_key=?');$q->execute([$idem]);$old=$q->fetch();
        if($old){if((int)$old['requested_cents']!==$cents||$old['token']!==$token)throw new InvalidArgumentException('Request key already used');return $old;}
        // A fixed per-user cap keeps code space from being trivially exhausted by a retry loop.
        $q=$db->prepare("SELECT COUNT(*) FROM crypto_deposits WHERE user_id=? AND created_epoch>? ");$q->execute([$uid,time()-86400]);
        if((int)$q->fetchColumn()>=10)throw new RuntimeException('Daily deposit request limit reached');
        [$head,$final]=cd_chain($rpc);
        if(abs(time()-$head['timestamp'])>120)throw new RuntimeException('Chain provider is stale');
        // Check log discovery before showing any payment instructions.
        $probe=$rpc('eth_getLogs',[['fromBlock'=>'0x'.dechex($final['number']),'toBlock'=>'0x'.dechex($final['number']),'address'=>CD_TOKENS[$token],'topics'=>[CD_TRANSFER,null,'0x'.str_repeat('0',24).substr($dest,2)]]]);
        if(!is_array($probe)||!array_is_list($probe))throw new RuntimeException('Log discovery unavailable');
        $q=$db->prepare('SELECT amount_e4 FROM crypto_deposits WHERE destination=? AND contract_address=? AND ABS(amount_e4-?)<=60100');
        $q->execute([$dest,CD_TOKENS[$token],$cents*100]);$used=[];
        foreach($q->fetchAll()as$row)$used[(int)$row['amount_e4']%100]=true;
        $free=[];for($i=1;$i<=99;$i++)if(!isset($used[$i]))$free[]=$i;
        $amount=$free ? $cents*100+$free[random_int(0,count($free)-1)] : null;
        // Exhausted routes create a review-only request, with no send instructions.
        $id=ulid();$created=max(time(),$head['timestamp']);
        $db->beginTransaction();
        try{
            $db->prepare("INSERT INTO topup_orders(public_id,user_id,amount,currency,provider,idempotency_key) VALUES(?,?,?,'USD','crypto-bep20',?)")->execute([$id,$uid,cd_decimal($cents),$idem]);
            $db->prepare('INSERT INTO crypto_deposits(public_id,user_id,idempotency_key,token,contract_address,destination,requested_cents,amount_e4,confirmations_required,start_block,scan_block,status,created_epoch,expires_epoch) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$id,$uid,$idem,$token,CD_TOKENS[$token],$dest,$cents,$amount,max(15,min(120,$cfg['confirmations'])),$head['number'],$head['number'],$amount===null?'review':'pending',$created,$created+7*86400]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $q=$db->prepare('SELECT * FROM crypto_deposits WHERE public_id=?');$q->execute([$id]);return $q->fetch();
    }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
function cd_owned(string $id,int $uid):array {
    $q=db()->prepare('SELECT * FROM crypto_deposits WHERE public_id=? AND user_id=?');$q->execute([$id,$uid]);$o=$q->fetch();
    if(!$o)throw new InvalidArgumentException('Deposit not found');return $o;
}
function cd_view(array $o):array {
    return ['reference'=>$o['public_id'],'status'=>$o['status'],'token'=>$o['token'],'network'=>'BNB Smart Chain (BEP-20)',
        'address'=>$o['destination'],'amount'=>$o['amount_e4']===null?null:cd_decimal((int)$o['amount_e4'],4),
        'requested'=>cd_decimal((int)$o['requested_cents']),'credited'=>$o['credited_cents']===null?null:cd_decimal((int)$o['credited_cents']),
        'confirmations'=>(int)$o['confirmations'],'confirmationsRequired'=>(int)$o['confirmations_required'],
        'expiresAt'=>gmdate('c',(int)$o['expires_epoch']),
        'explorerUrl'=>$o['tx_hash']?'https://bscscan.com/tx/'.$o['tx_hash']:null];
}
function cd_fee_cap(int $cents):int {return min(100,intdiv($cents*3,100));}
/** Mirrors the source's code + fee ambiguity rules; who submits the hash has no influence. */
function cd_owner(array $rows,int $received,int $sent):?array {
    $eligible=array_values(array_filter($rows,fn($r)=>(int)$r['created_epoch']<$sent && $sent<=(int)$r['expires_epoch']));
    $fee=[];$owners=[];
    foreach($eligible as$r){
        $asked=$r['amount_e4']===null?(int)$r['requested_cents']*100:(int)$r['amount_e4'];$short=$asked-$received;
        if($short>=0&&$short<=cd_fee_cap(intdiv($asked,100))*100)$fee[$r['public_id']]=true;
        if($r['amount_e4']!==null&&$received%100!==0&&$asked%100===$received%100&&abs($asked-$received)<=30000&&($received>=$asked||isset($fee[$r['public_id']])))$owners[]=$r;
    }
    if(count($owners)!==1)return null;
    $owner=$owners[0];
    foreach($fee as$id=>$v)if($id!==$owner['public_id'])return null;
    // No late payment may reuse an old request's reserved code, even after expiration.
    foreach($rows as$r)if($r['public_id']!==$owner['public_id']&&(int)$r['created_epoch']<$sent&&$r['amount_e4']!==null&&(int)$r['amount_e4']%100===$received%100&&abs((int)$r['amount_e4']-$received)<=30000)return null;
    return $owner;
}
function cd_review(string $tx,string $reason):void {
    db()->prepare('INSERT INTO crypto_review_transfers(tx_hash,reason) VALUES(?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),last_seen=CURRENT_TIMESTAMP')->execute([$tx,$reason]);
}
/** Fresh receipt + canonical block + finalized block; never trust explorer discovery. */
function cd_inspect(string $tx,array $route,callable $rpc):?array {
    if(!preg_match('/^0x[0-9a-f]{64}$/D',$tx))throw new InvalidArgumentException('Invalid transaction ID');
    [$head,$final]=cd_chain($rpc);
    $r=$rpc('eth_getTransactionReceipt',[$tx]);if($r===null)return null;
    if(!is_array($r)||strtolower($r['transactionHash']??'')!==$tx||($r['status']??'')!=='0x1')throw new RuntimeException('Invalid or failed receipt');
    $number=cd_uint($r['blockNumber']??'');
    $block=cd_header($rpc('eth_getBlockByNumber',['0x'.dechex($number),false]));
    if($block['number']!==$number||$block['hash']!==strtolower($r['blockHash']??'')||$head['number']<$number)throw new RuntimeException('Noncanonical receipt');
    $matches=[];$incoming=0;$pad='0x'.str_repeat('0',24).substr($route['destination'],2);
    foreach($r['logs']??[]as$log){
        if(in_array(strtolower($log['address']??''),array_values(CD_TOKENS),true)&&strtolower($log['topics'][0]??'')===CD_TRANSFER&&strtolower($log['topics'][2]??'')===$pad)$incoming++;
        if(strtolower($log['address']??'')!==$route['contract_address']||strtolower($log['topics'][0]??'')!==CD_TRANSFER||strtolower($log['topics'][2]??'')!==$pad)continue;
        if(!empty($log['removed'])||strtolower($log['transactionHash']??'')!==$tx||strtolower($log['blockHash']??'')!==$block['hash']||cd_uint($log['blockNumber']??'')!==$number)throw new RuntimeException('Inconsistent transfer log');
        if(count($log['topics'])!==3||!preg_match('/^0x[0-9a-fA-F]{64}$/D',$log['topics'][1]))throw new RuntimeException('Invalid sender topic');
        $matches[]=['amount_e4'=>cd_e4(cd_raw_decimal($log['data']??'')),'log_index'=>cd_uint($log['logIndex']??'')];
    }
    if(count($matches)!==1||$incoming!==1)throw new CryptoReviewException('Batch or unmatched receipt requires review');
    return $matches[0]+['sent'=>$block['timestamp'],'block'=>$number,'confirmations'=>$head['number']-$number,'finalized'=>$final['number']>=$number];
}
/** Global serial lock also prevents transfers being reassigned across users or deposits. */
function cd_process(string $tx,array $route,?callable $rpc=null):?string {
    $rpc??=cd_rpc(...);$db=db();$lock='cd-settle';
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Crypto settlement busy');
    try{
        try { $v=cd_inspect($tx,$route,$rpc); }
        catch (CryptoReviewException $e) { cd_review($tx,$e->getMessage()); return null; }
        if($v===null)return null;
        if($v['amount_e4']===null){cd_review($tx,'Transfer lost four-decimal code precision');return null;}
        $q=$db->prepare('SELECT * FROM crypto_deposits WHERE destination=? AND contract_address=? AND (amount_e4 IS NULL OR ABS(amount_e4-?)<=30000)');
        $q->execute([$route['destination'],$route['contract_address'],$v['amount_e4']]);
        $owner=cd_owner($q->fetchAll(),$v['amount_e4'],$v['sent']);
        if(!$owner){cd_review($tx,'Ambiguous, expired, rounded or unmatched deposit');return null;}
        $id=$owner['public_id'];
        $q=$db->prepare('SELECT public_id FROM topup_orders WHERE provider_charge_id=?');$q->execute([$tx]);$claimed=$q->fetchColumn();
        if($claimed&&$claimed!==$id){cd_review($tx,'Already used by another payment');return null;}
        if($owner['tx_hash']&&$owner['tx_hash']!==$tx){cd_review($tx,'Deposit already has a different transfer');return null;}
        if($owner['status']==='credited')return $id;
        if(!in_array($owner['status'],['pending','confirming','expired'],true)){cd_review($tx,'Deposit requires operator review');return null;}
        if($v['block']<=(int)$owner['start_block']){cd_review($tx,'Transfer predates deposit request');return null;}
        if(!$v['finalized']||$v['confirmations']<(int)$owner['confirmations_required']){
            // Do not bind the hash until finalized; a replaced/orphaned receipt can recover on the next scan.
            $db->prepare("UPDATE crypto_deposits SET status='confirming',confirmations=? WHERE public_id=?")->execute([$v['confirmations'],$id]);return $id;
        }
        $credit=intdiv($v['amount_e4'],100);
        if($credit<1||$credit>300300){cd_review($tx,'Received amount out of bounds');return null;}
        $db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$db->beginTransaction();
        try{
            $q=$db->prepare('SELECT * FROM crypto_deposits WHERE public_id=? FOR UPDATE');$q->execute([$id]);$current=$q->fetch();
            $q=$db->prepare('SELECT * FROM topup_orders WHERE public_id=? FOR UPDATE');$q->execute([$id]);$topup=$q->fetch();
            if($current['status']==='credited'){$db->commit();return $id;}
            if($topup['provider_charge_id']&&$topup['provider_charge_id']!==$tx)throw new RuntimeException('Top-up transaction conflict');
            $q=$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$q->execute([$owner['user_id']]);if(!$q->fetch())throw new RuntimeException('Missing user');
            $db->prepare("INSERT INTO credit_transactions(user_id,amount,type,reference_type,reference_id,balance_after,description) SELECT ?,?,'TOPUP','TopUpOrder',?,COALESCE(SUM(amount),0)+?,'BEP-20 verified net deposit' FROM credit_transactions WHERE user_id=?")
                ->execute([$owner['user_id'],cd_decimal($credit),$id,cd_decimal($credit),$owner['user_id']]);
            $db->prepare('UPDATE users SET cached_balance=(SELECT COALESCE(SUM(amount),0) FROM credit_transactions WHERE user_id=?) WHERE id=?')->execute([$owner['user_id'],$owner['user_id']]);
            $db->prepare("UPDATE topup_orders SET amount=?,provider_charge_id=?,status='CREDITED',paid_at=NOW(),credited_at=NOW() WHERE public_id=?")->execute([cd_decimal($credit),$tx,$id]);
            $db->prepare("UPDATE crypto_deposits SET tx_hash=?,credited_cents=?,confirmations=?,status='credited',last_error=NULL WHERE public_id=?")->execute([$tx,$credit,$v['confirmations'],$id]);
            $db->commit();return $id;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
/** Persist progress only after an entire finalized range succeeds; errors never skip blocks. */
function cd_scan(array $o,?callable $rpc=null):void {
    $rpc??=cd_rpc(...);$db=db();$lock='cd-scan:'.$o['public_id'];
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)return;
    try{
        [$head,$final]=cd_chain($rpc);$ceiling=min($final['number'],$head['number']-(int)$o['confirmations_required']);
        $from=(int)$o['scan_block']+1;
        // Bounded per-run work; a complete cursor resumes next minute. Never jump to the head.
        for($batch=0;$batch<5&&$from<=$ceiling;$batch++){
            $to=min($from+199,$ceiling);
            $logs=$rpc('eth_getLogs',[['fromBlock'=>'0x'.dechex($from),'toBlock'=>'0x'.dechex($to),'address'=>$o['contract_address'],'topics'=>[CD_TRANSFER,null,'0x'.str_repeat('0',24).substr($o['destination'],2)]]]);
            if(!is_array($logs)||!array_is_list($logs)||count($logs)>=1000)throw new RuntimeException('Incomplete log range');
            $hashes=[];
            foreach($logs as$l){
                $tx=strtolower($l['transactionHash']??'');
                if(!preg_match('/^0x[0-9a-f]{64}$/D',$tx)||!empty($l['removed'])||cd_uint($l['blockNumber']??'')<$from||cd_uint($l['blockNumber']??'')>$to)throw new RuntimeException('Invalid discovery log');
                $hashes[$tx]=true;
            }
            foreach(array_keys($hashes)as$tx)cd_process($tx,$o,$rpc);
            // Canonical verification above is authoritative; an outage leaves this range unchanged.
            $end=cd_header($rpc('eth_getBlockByNumber',['0x'.dechex($to),false]));
            if($end['number']!==$to)throw new RuntimeException('Invalid range boundary');
            $db->prepare('UPDATE crypto_deposits SET scan_block=GREATEST(scan_block,?) WHERE public_id=?')->execute([$to,$o['public_id']]);
            $from=$to+1;
            if($end['timestamp']>(int)$o['expires_epoch']){
                $db->prepare("UPDATE crypto_deposits SET status='expired' WHERE public_id=? AND status IN ('pending','confirming')")->execute([$o['public_id']]);break;
            }
        }
        $db->prepare('UPDATE crypto_deposits SET last_checked_epoch=?,last_error=NULL WHERE public_id=?')->execute([time(),$o['public_id']]);
    }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}

/** Once invoices exist, disabling new creation must not reopen unauthenticated TxID claims. */
function cd_has_history():bool {
    try{return (bool)db()->query('SELECT 1 FROM crypto_deposits LIMIT 1')->fetchColumn();}
    catch(PDOException $e){if($e->getCode()==='42S02')return false;throw $e;}
}
