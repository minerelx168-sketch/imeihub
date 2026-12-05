<?php
declare(strict_types=1);
require_once __DIR__.'/guest_checkout.php';
require_once __DIR__.'/crypto_deposits.php';
/** Guest orders have their own receiving address and accounting, never the member wallet. */
function guest_crypto_address(): string {
    $cfg=require __DIR__.'/config.php';$dest=strtolower($cfg['guest']['crypto_address']);
    if(!$cfg['guest']['crypto_enabled']||!preg_match('/^0x[0-9a-f]{40}$/D',$dest)||$dest==='0x'.str_repeat('0',40))throw new RuntimeException('Guest crypto is not configured');
    if(in_array($dest,[strtolower($cfg['crypto_deposits']['address']),strtolower($cfg['crypto']['bep20']['address'])],true))throw new RuntimeException('Guest crypto requires an exclusive receiving address');
    $q=db()->prepare('SELECT 1 FROM crypto_deposits WHERE destination=? LIMIT 1');$q->execute([$dest]);
    if($q->fetchColumn())throw new RuntimeException('Address previously used by member invoices');
    return $dest;
}
function guest_crypto_create(array $o,string $token,?callable $rpc=null): void {
    $rpc??=cd_rpc(...);$dest=guest_crypto_address();
    if(!isset(CD_TOKENS[$token]))throw new InvalidArgumentException('Unsupported token');
    guest_lock('crypto-address:'.$dest,function()use($o,$token,$dest,$rpc){
        $db=db();$q=$db->prepare('SELECT * FROM guest_crypto_invoices WHERE public_id=?');$q->execute([$o['public_id']]);if($q->fetch())return;
        [$head,$final]=cd_chain($rpc);
        if(abs(time()-$head['timestamp'])>120)throw new RuntimeException('Stale chain');
        $logs=$rpc('eth_getLogs',[['fromBlock'=>'0x'.dechex($final['number']),'toBlock'=>'0x'.dechex($final['number']),'address'=>CD_TOKENS[$token],'topics'=>[CD_TRANSFER,null,'0x'.str_repeat('0',24).substr($dest,2)]]]);
        if(!is_array($logs)||!array_is_list($logs))throw new RuntimeException('Log discovery unavailable');
        // Exact amount ownership only; codes are never reused, including expired orders.
        $q=$db->prepare('SELECT amount_e4 FROM guest_crypto_invoices WHERE destination=? AND contract_address=? AND amount_e4 BETWEEN ? AND ?');
        $base=(int)$o['charge_cents']*100;$q->execute([$dest,CD_TOKENS[$token],$base,$base+99]);$used=array_column($q->fetchAll(),'amount_e4');
        $free=[];for($i=1;$i<=99;$i++)if(!in_array($base+$i,$used))$free[]=$base+$i;
        if(!$free)throw new RuntimeException('Exact amount codes exhausted; use another token or card');
        $amount=$free[random_int(0,count($free)-1)];$now=max(time(),$head['timestamp']);
        $db->prepare('INSERT INTO guest_crypto_invoices(public_id,destination,contract_address,token,amount_e4,start_block,scan_block,created_epoch,expires_epoch,confirmations_required) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$o['public_id'],$dest,CD_TOKENS[$token],$token,$amount,$head['number'],$head['number'],$now,$now+86400,max(15,min(120,cd_config()['confirmations']))]);
    });
}
function guest_crypto_process(array $o,string $tx,?callable $rpc=null): void {
    $rpc??=cd_rpc(...);
    guest_lock('order:'.$o['public_id'],function()use($o,$tx,$rpc){
        $q=db()->prepare('SELECT * FROM guest_crypto_invoices WHERE public_id=?');$q->execute([$o['public_id']]);$c=$q->fetch();
        if(!$c||$c['tx_hash'])return;
        $v=cd_inspect($tx,$c,$rpc);
        if(!$v||$v['amount_e4']!==(int)$c['amount_e4']||$v['sent']<=(int)$c['created_epoch']||$v['sent']>(int)$c['expires_epoch']||$v['block']<=(int)$c['start_block']||!$v['finalized']||$v['confirmations']<(int)$c['confirmations_required'])return;
        $db=db();$db->beginTransaction();
        try{
            $q=$db->prepare('SELECT public_id FROM topup_orders WHERE provider_charge_id=?');$q->execute([$tx]);
            if($q->fetchColumn())throw new RuntimeException('Transfer already used');
            $db->prepare('UPDATE guest_crypto_invoices SET tx_hash=? WHERE public_id=? AND tx_hash IS NULL')->execute([$tx,$o['public_id']]);
            $db->prepare("UPDATE guest_orders SET payment_status='paid',payment_id=?,paid_at=NOW() WHERE public_id=? AND payment_status IN ('pending','expired')")->execute([$tx,$o['public_id']]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    });
}
function guest_crypto_scan(array $o,?callable $rpc=null): void {
    $rpc??=cd_rpc(...);
    guest_lock('scan:'.$o['public_id'],function()use($o,$rpc){
        $q=db()->prepare('SELECT * FROM guest_crypto_invoices WHERE public_id=?');$q->execute([$o['public_id']]);$c=$q->fetch();if(!$c||$c['tx_hash'])return;
        [$head,$final]=cd_chain($rpc);$ceiling=min($final['number'],$head['number']-(int)$c['confirmations_required']);$from=(int)$c['scan_block']+1;
        for($i=0;$i<5&&$from<=$ceiling;$i++){
            $to=min($from+199,$ceiling);
            $logs=$rpc('eth_getLogs',[['fromBlock'=>'0x'.dechex($from),'toBlock'=>'0x'.dechex($to),'address'=>$c['contract_address'],'topics'=>[CD_TRANSFER,null,'0x'.str_repeat('0',24).substr($c['destination'],2)]]]);
            if(!is_array($logs)||!array_is_list($logs)||count($logs)>=1000)throw new RuntimeException('Incomplete scan');
            foreach($logs as$l){
                $tx=strtolower($l['transactionHash']??'');
                if(!preg_match('/^0x[0-9a-f]{64}$/D',$tx)||!empty($l['removed'])||cd_uint($l['blockNumber']??'')<$from||cd_uint($l['blockNumber']??'')>$to)throw new RuntimeException('Invalid scan log');
                try{guest_crypto_process($o,$tx,$rpc);}catch(CryptoReviewException $e){cd_review($tx,'Guest transfer requires review');}
            }
            $end=cd_header($rpc('eth_getBlockByNumber',['0x'.dechex($to),false]));if($end['number']!==$to)throw new RuntimeException('Invalid boundary');
            db()->prepare('UPDATE guest_crypto_invoices SET scan_block=GREATEST(scan_block,?) WHERE public_id=?')->execute([$to,$o['public_id']]);$from=$to+1;
            if($end['timestamp']>(int)$c['expires_epoch']){db()->prepare("UPDATE guest_orders SET payment_status='expired' WHERE public_id=? AND payment_status='pending'")->execute([$o['public_id']]);break;}
        }
    });
}
