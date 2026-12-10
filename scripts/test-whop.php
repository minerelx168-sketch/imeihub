<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../includes/whop.php';
$n=0;
function check(bool $v,string $label):void {global $n;$n++;if(!$v)throw new RuntimeException($label);}
function rejects(callable $fn,string $label):void {try{$fn();}catch(Throwable $e){check(true,$label);return;}check(false,$label);}
check(whop_cents('1.79')===179,'decimal cents');
check(whop_decimal(-123)==='-1.23','negative balance');
foreach(['-1','1e3','NaN','1.001','01','1000000000']as$v)rejects(fn()=>whop_cents($v),'bad cents '.$v);
check(whop_methods()['disabled']===['crypto','crypto_subscription'],'crypto policy');
$raw='{"id":"evt_test","type":"payment.succeeded","data":{"id":"pay_test"}}';
$h=['webhook-id'=>'evt_test','webhook-timestamp'=>'1800000000','webhook-signature'=>'v1,'.base64_encode(hash_hmac('sha256','evt_test.1800000000.'.$raw,'ws_literal',true))];
check(whop_verify($raw,$h,'ws_literal',1800000000)['id']==='evt_test','signature');
rejects(fn()=>whop_verify($raw.' ',$h,'ws_literal',1800000000),'tampered body');
rejects(fn()=>whop_verify($raw,$h,'wrong',1800000000),'wrong key');
rejects(fn()=>whop_verify($raw,$h,'ws_literal',1800000301),'expired signature');
rejects(fn()=>whop_verify($raw,$h,'ws_literal',1799999699),'future signature');
$money=fn($v)=>['amount'=>$v,'currency'=>'usd','decimals'=>2];
$o=['account_id'=>'biz_test','product_id'=>'prod_test','variant_id'=>'plan_test','checkout_id'=>'ch_test','public_id'=>'order_test','charge_cents'=>1050,'credit_cents'=>1000];
$p=['id'=>'pay_test','account_id'=>'biz_test','product_id'=>'prod_test','variant_id'=>'plan_test','checkout_configuration_id'=>'ch_test','metadata'=>['integration'=>WHOP_INTEGRATION,'invoice_reference'=>'order_test'],'currency'=>'usd','billing_reason'=>'one_time','payment_method_type'=>'card','status'=>'paid','substatus'=>'succeeded','subtotal'=>$money('10.50'),'total'=>$money('10.50'),'tax_amount'=>null,'tax_behavior'=>'inclusive','refunded_amount'=>null];
check(whop_target($p,$o)===1000,'paid target');
foreach(['account_id','product_id','variant_id','checkout_configuration_id','currency']as$f){$bad=$p;$bad[$f]='wrong';rejects(fn()=>whop_target($bad,$o),'binding '.$f);}
foreach(['crypto','crypto_subscription']as$m){$bad=$p;$bad['payment_method_type']=$m;rejects(fn()=>whop_target($bad,$o),'crypto rejected');}
$bad=$p;$bad['subtotal']=$money('1.00');rejects(fn()=>whop_target($bad,$o),'underpayment');
$bad=$p;$bad['promo_code_id']='promo_bad';rejects(fn()=>whop_target($bad,$o),'discount');
$bad=$p;$bad['status']='pending';check(whop_target($bad,$o)===null,'pending no credit');
$bad=$p;$bad['status']='open';$bad['substatus']='requires_capture';check(whop_target($bad,$o)===null,'authorization no credit');
$partial=$p;$partial['refunded_amount']=$money('5.25');$partial['substatus']='partially_refunded';check(whop_target($partial,$o)===500,'partial refund');
$full=$p;$full['substatus']='refunded';$full['refunded_amount']=$money('10.50');check(whop_target($full,$o)===0,'full refund');
$dispute=$p;$dispute['substatus']='dispute_under_review';check(whop_target($dispute,$o)===0,'dispute hold');
$won=$p;$won['substatus']='dispute_won';check(whop_target($won,$o)===1000,'won restores');
$tax=$p;$tax['tax_behavior']='exclusive';$tax['tax_amount']=$money('1.05');$tax['total']=$money('11.55');check(whop_target($tax,$o)===1000,'tax not credited');
if(in_array('--database',$argv,true)){
    // Explicit dedicated test database only. Never run against production data.
    $cfg=require __DIR__.'/../includes/config.php';
    if(!str_ends_with($cfg['db']['name'],'_whop_test'))throw new RuntimeException('Use a dedicated _whop_test database');
    $db=db();
    $db->exec("INSERT INTO users(email) VALUES('whop-test-".bin2hex(random_bytes(8))."@example.test')");$uid=(int)$db->lastInsertId();
    $requests=0;
    $request=function($method,$path,$body,$idem)use(&$requests){
        $requests++;
        check($body['payment_method_configuration']['disabled']===['crypto','crypto_subscription'],'request crypto block');
        if($path==='/variants')return ['id'=>'plan_'.substr($idem,-26),'account'=>['id'=>$body['account_id']],'product'=>['id'=>$body['product_id']]];
        return ['id'=>'ch_'.substr($idem,-26),'account_id'=>$body['account_id'],'variant'=>['id'=>$body['variant_id'],'billing_type'=>'one_time','currency'=>'usd','initial_price'=>10.5],'effective_payment_method_configuration'=>whop_methods(),'purchase_url'=>'https://whop.com/checkout/test'];
    };
    $result=whop_create($uid,'10.00',str_repeat('a',20),$request);
    $again=whop_create($uid,'10.00',str_repeat('a',20),$request);
    check($result===$again&&$requests===2,'idempotent creation');
    rejects(fn()=>whop_create($uid,'11.00',str_repeat('a',20),$request),'idempotency quote binding');
    $q=$db->prepare('SELECT * FROM whop_orders WHERE public_id=?');$q->execute([$result['public_id']]);$order=$q->fetch();
    $paid=$p; $paid['paid_at']=gmdate('c');
    foreach(['account_id','product_id','variant_id']as$f)$paid[$f]=$order[$f];
    $paid['checkout_configuration_id']=$order['checkout_id'];$paid['metadata']['invoice_reference']=$order['public_id'];
    $paid['id']='pay_'.$order['public_id'];
    $settle=fn($payment)=>whop_settle($payment['id'],fn($id)=>$payment);
    $balance=function()use($uid){$q=db()->prepare('SELECT cached_balance FROM users WHERE id=?');$q->execute([$uid]);return $q->fetchColumn();};
    $settle($paid);$settle($paid);check($balance()==='10.00','duplicate payment credits once');
    // Real concurrent settlement callers serialize the read and ledger write.
    if(function_exists('pcntl_fork')){
        $q=null;$db=null;db_disconnect();$children=[];
        for($i=0;$i<3;$i++){$pid=pcntl_fork();if($pid===0){try{$settle($paid);exit(0);}catch(Throwable $e){exit($e->getMessage()==='Payment busy'?0:1);}}$children[]=$pid;}
        foreach($children as$pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'concurrent replay');}
        // Forked PDOs close inherited connections on exit; reconnect the parent as well.
        db_disconnect();$db=db();
    }
    $partial=$paid;$partial['substatus']='partially_refunded';$partial['refunded_amount']=$money('5.25');$settle($partial);$settle($partial);check($balance()==='5.00','partial reversal once');
    $hold=$partial;$hold['substatus']='dispute_under_review';$settle($hold);check($balance()==='0.00','dispute held');
    $win=$partial;$win['substatus']='dispute_won';$settle($win);check($balance()==='5.00','win restores net');
    // Simulate spending all remaining credits, then a later full refund must retain the debt.
    $db->beginTransaction();
    $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$uid]);
    $db->prepare("INSERT INTO credit_transactions(user_id,amount,type,reference_type,reference_id,balance_after) VALUES(?,-5.00,'USAGE','WhopTest',?,0.00)")->execute([$uid,$order['public_id']]);
    $db->prepare('UPDATE users SET cached_balance=0 WHERE id=?')->execute([$uid]);$db->commit();
    $full=$paid;$full['substatus']='refunded';$full['refunded_amount']=$money('10.50');$settle($full);$settle($full);check($balance()==='-5.00','spent refund retains debt once');
    $bad=$paid;$bad['id']='pay_second';rejects(fn()=>$settle($bad),'second payment cannot double credit');
    $q=$db->prepare('SELECT SUM(amount) FROM credit_transactions WHERE user_id=?');$q->execute([$uid]);check($q->fetchColumn()===$balance(),'ledger and cache agree');
}
echo "PASS $n Whop checks\n";
