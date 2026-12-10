<?php
declare(strict_types=1);
require __DIR__.'/../includes/whop.php';
if(db()->query('SELECT DATABASE()')->fetchColumn()!=='imeihub_policy_test')throw new RuntimeException('Dedicated policy test DB required');
$n=0;
function ok(bool $v,string $m):void{global $n;++$n;if(!$v)throw new RuntimeException('FAIL '.$m);echo "PASS $m\n";}
function val(string $sql,array $a=[]):mixed{$q=db()->prepare($sql);$q->execute($a);return $q->fetchColumn();}
function newUser():int{db()->prepare('INSERT INTO users(email) VALUES(?)')->execute([bin2hex(random_bytes(8)).'@example.test']);return (int)db()->lastInsertId();}
$variants=[];$requests=[];
$request=function($method,$path,$body=null,$key=null)use(&$variants,&$requests){
    $requests[]=[$method,$path,$body];
    if($method==='PATCH')return ['id'=>basename($path),'stock'=>0,'unlimited_stock'=>false];
    if($method==='DELETE')return ['id'=>basename($path),'deleted'=>true];
    if($path==='/variants'){
        $id='plan_'.substr($key,-26);$variants[$id]=$body;
        return ['id'=>$id,'account'=>['id'=>$body['account_id']],'product'=>['id'=>$body['product_id']]];
    }
    $v=$variants[$body['variant_id']];
    return ['id'=>'ch_'.substr($key,-26),'account_id'=>$body['account_id'],'variant'=>['id'=>$body['variant_id'],'billing_type'=>'one_time','currency'=>'usd','initial_price'=>$v['initial_price']],'effective_payment_method_configuration'=>whop_methods(),'purchase_url'=>'https://whop.com/checkout/'.substr($key,-26)];
};
function pay(array $result,?int $paidAt=null):array{
    $q=db()->prepare('SELECT * FROM whop_orders WHERE public_id=?');$q->execute([$result['public_id']]);$o=$q->fetch();
    $money=fn($c)=>['amount'=>whop_decimal($c),'currency'=>'usd','decimals'=>2];
    return ['id'=>'pay_'.$o['public_id'],'account_id'=>$o['account_id'],'product_id'=>$o['product_id'],'variant_id'=>$o['variant_id'],'checkout_configuration_id'=>$o['checkout_id'],'metadata'=>['integration'=>WHOP_INTEGRATION,'invoice_reference'=>$o['public_id']],'currency'=>'usd','billing_reason'=>'one_time','payment_method_type'=>'card','status'=>'paid','substatus'=>'succeeded','paid_at'=>gmdate('c',$paidAt??time()),'subtotal'=>$money((int)$o['charge_cents']),'total'=>$money((int)$o['charge_cents']),'tax_amount'=>null,'tax_behavior'=>'inclusive','refunded_amount'=>null];
}
function settle(array $p):void{whop_settle($p['id'],fn()=>$p);}
$u=newUser();$a=whop_create($u,'60.00',str_repeat('a',20),$request);$b=whop_create($u,'60.00',str_repeat('b',20),$request);
ok(topup_used_cents(db(),$u)===0,'Whop pending checkouts do not reserve allowance');
settle(pay($a));ok(topup_used_cents(db(),$u)===6000,'WhopOrder ledger credit counts in daily allowance');
settle(pay($a));ok(topup_used_cents(db(),$u)===6000,'Whop duplicate payment not counted twice');
settle(pay($b));ok(val('SELECT cached_balance FROM users WHERE id=?',[$u])==='60.00','Whop second paid checkout cannot exceed cap');
ok(val('SELECT status FROM topup_orders WHERE public_id=?',[$b['public_id']])==='PAID','Whop excess money retained for review');
$c=whop_create($u,'40.00',str_repeat('c',20),$request);settle(pay($c));ok(topup_used_cents(db(),$u)===10000,'Whop exact 100 credit allowed');
$rejected=false;try{whop_create($u,'1.00',str_repeat('d',20),$request);}catch(InvalidArgumentException $e){$rejected=true;}ok($rejected,'Whop creation checks successful allowance');
$p=pay($a);$p['substatus']='refunded';$p['refunded_amount']=$p['total'];settle($p);
ok(topup_used_cents(db(),$u)===10000,'Whop refund does not reopen daily allowance');
$u2=newUser();$expired=whop_create($u2,'10.00',str_repeat('e',20),$request);
db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 31 MINUTE) WHERE public_id=?')->execute([$expired['public_id']]);
$before=count($requests);whop_close_checkout($expired['public_id'],$request);
ok(count($requests)===$before+2&&$requests[$before][0]==='PATCH'&&$requests[$before+1][0]==='DELETE','expiry closes variant stock and deletes Whop checkout');
whop_close_checkout($expired['public_id'],$request);ok(count($requests)===$before+2,'Whop closure retry is idempotent');
ok(val('SELECT status FROM topup_orders WHERE public_id=?',[$expired['public_id']])==='EXPIRED','Whop expired attempt remains in admin history');
settle(pay($expired));ok(val('SELECT cached_balance FROM users WHERE id=?',[$u2])==='0.00','late Whop payment receives no automatic credit');
$ontime=whop_create($u2,'10.00',str_repeat('f',20),$request);
db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 31 MINUTE) WHERE public_id=?')->execute([$ontime['public_id']]);
whop_close_checkout($ontime['public_id'],$request);settle(pay($ontime,time()-120));
ok(val('SELECT cached_balance FROM users WHERE id=?',[$u2])==='10.00','on-time payment can settle after delayed Whop webhook');
$failed=whop_create($u2,'10.00',str_repeat('g',20),$request);$p=pay($failed);$p['status']='open';$p['substatus']='failed';$p['paid_at']=null;settle($p);
ok(val('SELECT status FROM topup_orders WHERE public_id=?',[$failed['public_id']])==='FAILED','failed Whop payment shown in admin');
ok(topup_used_cents(db(),$u2)===1000,'failed Whop payment excluded from allowance');
$retry=whop_create($u2,'10.00',str_repeat('h',20),$request);db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 31 MINUTE) WHERE public_id=?')->execute([$retry['public_id']]);
try{whop_close_checkout($retry['public_id'],fn()=>throw new RuntimeException('simulated provider outage'));}catch(Throwable $e){}
ok((int)val('SELECT COUNT(*) FROM whop_closed_checkouts WHERE public_id=?',[$retry['public_id']])===0,'unconfirmed provider closure is not marked complete');
ok(str_contains((string)val('SELECT last_error FROM whop_orders WHERE public_id=?',[$retry['public_id']]),'unconfirmed'),'provider expiry failure visible to admin');
whop_close_checkout($retry['public_id'],$request);ok((int)val('SELECT COUNT(*) FROM whop_closed_checkouts WHERE public_id=?',[$retry['public_id']])===1,'provider closure retried successfully');
$u3=newUser();$payments=[];for($i=0;$i<5;$i++)$payments[]=pay(whop_create($u3,'50.00',str_repeat(chr(105+$i),20),$request));db_disconnect();$children=[];
foreach($payments as $payment){$pid=pcntl_fork();if($pid===0){for($try=0;$try<4;$try++){try{settle($payment);exit(0);}catch(Throwable $e){if($try===3){fwrite(STDERR,$e->getMessage());exit(1);}usleep(50000);}}}$children[]=$pid;}
foreach($children as $pid){pcntl_waitpid($pid,$status);ok(pcntl_wexitstatus($status)===0,'concurrent Whop settlement finishes');}
ok(val('SELECT cached_balance FROM users WHERE id=?',[$u3])==='100.00','concurrent Whop credits capped at 100');
ok((int)val('SELECT COUNT(*) FROM topup_orders WHERE user_id=? AND status="PAID"',[$u3])===3,'concurrent excess Whop payments remain reviewable');
ok(val('SELECT cached_balance FROM users WHERE id=?',[$u3])===val('SELECT SUM(amount) FROM credit_transactions WHERE user_id=?',[$u3]),'Whop wallet and ledger reconcile');
echo "$n Whop policy assertions passed.\n";
