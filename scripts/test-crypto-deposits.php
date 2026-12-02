<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../includes/crypto_deposits.php';
$n=0;
function ccheck(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
function creject(callable $fn,string $label):void{try{$fn();}catch(Throwable $e){ccheck(true,$label);return;}ccheck(false,$label);}
function unit_hex(int $e4):string{
    // Convert E4 to 18-decimal uint256 using string multiplication, no floats.
    $dec=(string)$e4.str_repeat('0',14);$hex='';
    while($dec!==''&&$dec!=='0'){$q='';$carry=0;foreach(str_split($dec)as$d){$v=$carry*10+(int)$d;$q.=(string)intdiv($v,16);$carry=$v%16;}$hex=dechex($carry).$hex;$dec=ltrim($q,'0');}
    return '0x'.str_pad($hex,64,'0',STR_PAD_LEFT);
}
ccheck(cd_decimal(100037,4)==='10.0037','format exact amount');
foreach([1,100,99937,100037,30000001]as$a)ccheck(cd_e4(cd_raw_decimal(unit_hex($a)))===$a,'integer amount '.$a);
ccheck(cd_e4('10000000000000000001')===null,'reject fractional identifying dust');
ccheck(intdiv(cd_e4(cd_raw_decimal(unit_hex(99937))),100)===999,'floor 9.9937 to 9.99');
creject(fn()=>cd_raw_decimal('0x123'),'reject malformed amount');
$base=['public_id'=>'A','created_epoch'=>100,'expires_epoch'=>604900,'amount_e4'=>100037,'requested_cents'=>1000,'status'=>'pending'];
ccheck(cd_owner([$base],100037,101)['public_id']==='A','exact owner');
ccheck(cd_owner([$base],99037,101)['public_id']==='A','eligible fee shortfall');
ccheck(cd_owner([$base],120037,101)['public_id']==='A','overpayment preserves code');
ccheck(cd_owner([$base],96037,101)===null,'shortfall above 3 percent');
ccheck(cd_owner([$base],100000,101)===null,'rounded code');
ccheck(cd_owner([$base],100037,100)===null,'equal timestamp rejected');
ccheck(cd_owner([$base],100037,99)===null,'old transfer rejected');
ccheck(cd_owner([$base],100037,604901)===null,'late transfer rejected');
$other=$base;$other['public_id']='B';$other['amount_e4']=100038;
ccheck(cd_owner([$base,$other],100037,101)===null,'fractional fee ambiguity');
$historical=$base;$historical['public_id']='old';$historical['expires_epoch']=99;$historical['created_epoch']=1;
ccheck(cd_owner([$base,$historical],100037,101)===null,'reserved historical code');
$clock=time();$tx='0x'.str_repeat('a',64);$blockHash='0x'.str_repeat('b',64);$dest='0x'.str_repeat('1',40);
$fixture=['number'=>120,'time'=>$clock+1,'e4'=>100037,'head'=>140,'final'=>140,'fail'=>false,'wrong_chain'=>false,'reorg'=>false,'removed'=>false,'batch'=>false,'token'=>CD_TOKENS['USDT'],'dest'=>$dest,'logs'=>[]];
$rpc=function(string $method,array $params)use(&$fixture,$tx,$blockHash){
    if($method==='eth_chainId')return $fixture['wrong_chain']?'0x1':'0x38';
    if($method==='eth_getBlockByNumber'){
        $tag=$params[0];$num=$tag==='latest'?$fixture['head']:($tag==='finalized'?$fixture['final']:hexdec($tag));
        return ['number'=>'0x'.dechex($num),'timestamp'=>'0x'.dechex($fixture['time']),'hash'=>$fixture['reorg']?'0x'.str_repeat('c',64):$blockHash];
    }
    if($method==='eth_getLogs')return $fixture['logs'];
    if($method==='eth_getTransactionReceipt'){
        $log=['address'=>$fixture['token'],'transactionHash'=>$params[0],'blockHash'=>$blockHash,'blockNumber'=>'0x'.dechex($fixture['number']),'removed'=>$fixture['removed'],'logIndex'=>'0x0','data'=>unit_hex($fixture['e4']),'topics'=>[CD_TRANSFER,'0x'.str_repeat('0',24).str_repeat('2',40),'0x'.str_repeat('0',24).substr($fixture['dest'],2)]];
        return ['transactionHash'=>$params[0],'status'=>$fixture['fail']?'0x0':'0x1','blockNumber'=>'0x'.dechex($fixture['number']),'blockHash'=>$blockHash,'logs'=>$fixture['batch']?[$log,$log]:[$log]];
    }
    throw new RuntimeException('Unexpected test RPC');
};
$route=['destination'=>$dest,'contract_address'=>CD_TOKENS['USDT']];
ccheck(cd_inspect($tx,$route,$rpc)['amount_e4']===100037,'canonical receipt');
foreach(['wrong_chain','fail','reorg','removed','batch']as$flag){$fixture[$flag]=true;creject(fn()=>cd_inspect($tx,$route,$rpc),$flag);$fixture[$flag]=false;}
$fixture['token']=CD_TOKENS['USDC'];creject(fn()=>cd_inspect($tx,$route,$rpc),'wrong token');$fixture['token']=CD_TOKENS['USDT'];
$fixture['dest']='0x'.str_repeat('3',40);creject(fn()=>cd_inspect($tx,$route,$rpc),'wrong recipient');$fixture['dest']=$dest;
$fixture['final']=119;ccheck(!cd_inspect($tx,$route,$rpc)['finalized'],'unfinalized held');$fixture['final']=140;
if(in_array('--database',$argv,true)){
    $cfg=require __DIR__.'/../includes/config.php';if($cfg['db']['name']!=='imei_crypto_test')throw new RuntimeException('Use dedicated imei_crypto_test database');
    $db=db();$db->exec("INSERT INTO users(email) VALUES('crypto-".bin2hex(random_bytes(6))."@example.test')");$uid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO users(email) VALUES('crypto-other-".bin2hex(random_bytes(6))."@example.test')");$otherUid=(int)$db->lastInsertId();
    $fixture['head']=100;$fixture['final']=99;$fixture['time']=time();
    $key=bin2hex(random_bytes(16));$o=cd_create($uid,1000,'USDT',$key,$rpc);
    ccheck(cd_create($uid,1000,'USDT',$key,$rpc)['public_id']===$o['public_id'],'creation retry');
    creject(fn()=>cd_create($uid,1100,'USDT',$key,$rpc),'idempotency quote mismatch');
    creject(fn()=>cd_owned($o['public_id'],$otherUid),'cross-user read');
    $fixture['number']=120;$fixture['head']=130;$fixture['final']=119;$fixture['time']=(int)$o['created_epoch']+1;$fixture['e4']=(int)$o['amount_e4'];
    $balance=function()use($uid){$q=db()->prepare('SELECT cached_balance FROM users WHERE id=?');$q->execute([$uid]);return $q->fetchColumn();};
    ccheck(cd_process($tx,$o,$rpc)===$o['public_id'],'pending finality matched');
    ccheck($balance()==='0.00','pending no credit');
    ccheck(cd_owned($o['public_id'],$uid)['status']==='confirming','confirming state');
    $fixture['head']=140;$fixture['final']=140;
    ccheck(cd_process($tx,$o,$rpc)===$o['public_id'],'confirmed');
    cd_process($tx,$o,$rpc);ccheck($balance()==='10.00','replay credits once');
    // A later invoice cannot claim this public transaction, irrespective of who pasted it.
    $fixture['head']=140;$fixture['time']=time();
    $new=cd_create($otherUid,1000,'USDT',$key,$rpc);
    ccheck($new['public_id']!==$o['public_id'],'user scoped idempotency');
    ccheck((int)$new['amount_e4']%100!==(int)$o['amount_e4']%100,'never reuse nearby code');
    $fixture['time']=(int)$o['created_epoch']+1;$fixture['e4']=(int)$o['amount_e4'];
    cd_process($tx,$new,$rpc);
    ccheck(cd_owned($new['public_id'],$otherUid)['credited_cents']===null,'hash does not authorize claim');
    // Second transaction must not mint another credit for a completed deposit.
    $second='0x'.str_repeat('d',64);cd_process($second,$o,$rpc);ccheck($balance()==='10.00','different transfer cannot pay same invoice twice');
    ccheck((bool)$db->query("SELECT 1 FROM crypto_review_transfers WHERE tx_hash='$second'")->fetchColumn(),'extra transfer queued for review');
    // Failed provider range never advances scan progress.
    $before=(int)cd_owned($new['public_id'],$otherUid)['scan_block'];
    $fixture['head']=200;$fixture['final']=200;
    $broken=function($m,$p)use($rpc){if($m==='eth_getLogs')throw new RuntimeException('provider outage');return $rpc($m,$p);};
    creject(fn()=>cd_scan($new,$broken),'scanner outage');
    ccheck((int)cd_owned($new['public_id'],$otherUid)['scan_block']===$before,'outage preserves cursor');
    $fixture['logs']=[];cd_scan($new,$rpc);
    ccheck((int)cd_owned($new['public_id'],$otherUid)['scan_block']===185,'complete finalized range advances');
    // A new independent amount tests fee-deducted net credit and confirmation races.
    $fixture['head']=100;$fixture['final']=99;$fixture['time']=time();
    $fee=cd_create($uid,2500,'USDT',bin2hex(random_bytes(16)),$rpc);
    $fixture['number']=120;$fixture['head']=140;$fixture['final']=140;$fixture['time']=(int)$fee['created_epoch']+1;$fixture['e4']=(int)$fee['amount_e4']-2900;
    $feeTx='0x'.str_repeat('e',64);
    if(function_exists('pcntl_fork')){
        $db=null;db_disconnect();$children=[];
        for($i=0;$i<3;$i++){$pid=pcntl_fork();if($pid===0){try{cd_process($feeTx,$fee,$rpc);exit(0);}catch(Throwable $e){exit($e->getMessage()==='Crypto settlement busy'?0:1);}}$children[]=$pid;}
        foreach($children as$pid){pcntl_waitpid($pid,$status);ccheck(pcntl_wexitstatus($status)===0,'parallel settlement');}
        db_disconnect();$db=db();
    }
    cd_process($feeTx,$fee,$rpc);ccheck($balance()==='34.71','fee shortfall credited as actual received');
    $q=$db->prepare('SELECT SUM(amount) FROM credit_transactions WHERE user_id=?');$q->execute([$uid]);ccheck($q->fetchColumn()===$balance(),'ledger cache reconciles');
    // No customer TxID: a finalized log discovered by the worker completes the deposit.
    $fixture['head']=100;$fixture['final']=99;$fixture['time']=time();
    $auto=cd_create($uid,5000,'USDC',bin2hex(random_bytes(16)),$rpc);
    $autoTx='0x'.str_repeat('f',64);
    $fixture['token']=CD_TOKENS['USDC'];$fixture['number']=120;$fixture['head']=140;$fixture['final']=140;
    $fixture['e4']=(int)$auto['amount_e4'];$fixture['time']=(int)$auto['created_epoch']+1;
    $fixture['logs']=[['transactionHash'=>$autoTx,'blockNumber'=>'0x78']];
    cd_scan($auto,$rpc);
    ccheck(cd_owned($auto['public_id'],$uid)['status']==='credited','automatic scan without TxID');
    ccheck($balance()==='84.71','automatic credit actual amount');
    $q=$db->prepare('SELECT COUNT(*) FROM credit_transactions WHERE reference_type=? AND reference_id=?');$q->execute(['TopUpOrder',$auto['public_id']]);
    ccheck((int)$q->fetchColumn()===1,'one immutable ledger credit');
    ccheck(cd_has_history(),'legacy bare-hash claims remain disabled after rollback');
}
echo "PASS $n crypto checks\n";
