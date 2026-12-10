<?php
declare(strict_types=1);
require __DIR__.'/../includes/credits_write.php';
if (db()->query('SELECT DATABASE()')->fetchColumn() !== 'imeihub_policy_test') throw new RuntimeException('Dedicated test DB required.');
$cfg=require __DIR__.'/../includes/config.php';
$n=0;
function ok(bool $value,string $name):void{global $n;++$n;if(!$value)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name."\n";}
function req(string $path,?array $body=null, array $headers=[], string $cookie=''):array{
    $ch=curl_init('http://127.0.0.1:33309'.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>$headers,CURLOPT_COOKIE=>$cookie]);
    if($body!==null){curl_setopt($ch,CURLOPT_POST,true);curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));}
    $s=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);return [$code,$s];
}
function newUser(bool $admin):array{global $cfg;db()->prepare('INSERT INTO users(email,is_admin) VALUES (?,?)')->execute([bin2hex(random_bytes(8)).'@example.test',(int)$admin]);$u=(int)db()->lastInsertId();$sid=bin2hex(random_bytes(32));db()->prepare('INSERT INTO sessions(id,user_id,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$sid,$u]);return [$u,$cfg['session']['cookie_name'].'='.$sid];}
[$admin,$adminCookie]=newUser(true);[$member,$memberCookie]=newUser(false);
foreach(['/admin/topups.php','/admin/service-usage.php'] as $path){
    [$code]=req($path);ok($code===302,'anonymous cannot read '.$path);
    [$code]=req($path,null,[],$memberCookie);ok($code===403,'member cannot read '.$path);
    [$code,$body]=req($path,null,[],$adminCookie);ok($code===200&&!str_contains($body,'Fatal error'),'admin report renders '.$path);
}
[$code,$html]=req('/topup.php',null,[],$memberCookie);
ok($code===200&&str_contains($html,'Apple Pay / Google Pay')&&str_contains($html,'Pay with crypto'),'payment categories render');
ok(!str_contains($html,'<span>Bank / Local'),'bank/local hidden for unknown IP');
[$code]=req('/api/topup/create.php',['method'=>'local','amount'=>'5.00'],['Content-Type: application/json'],$memberCookie);ok($code===422,'direct local POST rejected for ineligible country');
[$code]=req('/api/topup/create.php',['method'=>'card','amount'=>'5.00'],['Content-Type: application/json','Origin: https://evil.example'],$memberCookie);ok($code===403,'cross-origin checkout rejected');
[$code]=req('/api/topup/create.php',['method'=>'card','amount'=>'5.00'],['Content-Type: application/json','Idempotency-Key: http-test-idempotency'],$memberCookie);ok($code===503,'disabled Whop checkout fails closed');
[$code]=req('/api/webhooks/whop.php',['id'=>'evt_test','type'=>'payment.succeeded','data'=>['id'=>'pay_test']],['Content-Type: application/json','webhook-signature: invalid']);
ok($code===401,'invalid Whop signature rejected before API calls');
[$code]=req('/api/topup/create.php',['method'=>'paypal','amount'=>'5.00'],['Content-Type: application/json','Idempotency-Key: old-lemon-paypal-request'],$memberCookie);
ok($code===422,'retired Lemon Squeezy method rejected');
$before=db()->query('SELECT COUNT(*) FROM credit_transactions')->fetchColumn();
[$code,$body]=req('/admin/topups.php?status=FAILED&q=%27%20OR%201%3D1',null,[],$adminCookie);ok($code===200&&!str_contains($body,'Fatal error'),'admin search handles SQL metacharacters');
req('/admin/service-usage.php',null,[],$adminCookie);ok(db()->query('SELECT COUNT(*) FROM credit_transactions')->fetchColumn()===$before,'admin reports never write ledger');
echo "$n HTTP assertions passed.\n";
