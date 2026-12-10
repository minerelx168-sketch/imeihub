<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/credits_write.php';
require __DIR__ . '/../../includes/whop.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function fail(int $code, string $message): never { http_response_code($code); echo json_encode(['ok'=>false,'error'=>$message]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail(405,'POST only.');
$user=auth_user(); if (!$user) fail(401,'Not signed in.');
$cfg=require __DIR__.'/../../includes/config.php';
if (isset($_SERVER['HTTP_ORIGIN']) && rtrim($_SERVER['HTTP_ORIGIN'],'/')!==$cfg['app']['url']) fail(403,'Invalid origin.');
$body=json_decode(file_get_contents('php://input'),true);
if (!is_array($body) || !is_scalar($body['amount']??null) || !is_string($body['method']??null)) fail(400,'Invalid checkout request.');
$amount=trim((string)$body['amount']); $method=$body['method'];
$methods=require __DIR__.'/../../data/payment_methods.php'; $selected=null;
foreach($methods as $m) if($m['id']===$method && ($m['enabled']??true)) $selected=$m;
if (!$selected || !in_array($selected['provider'],['whop','binancepay'],true)) fail(422,'Unknown payment method.');
if ($method==='local' && !topup_local_available($_SERVER,$cfg)) fail(422,'Bank / Local is not available in your country.');
try { $cents=whop_cents($amount); } catch(Throwable $e) { fail(422,'Invalid amount.'); }
if ($cents<(int)round($selected['min_usd']*100)||$cents>(int)round($selected['max_usd']*100)) fail(422,'Amount is outside the supported range.');
$key=(string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
if(!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$key)) fail(400,'A valid Idempotency-Key is required.');
$order=null;
try {
    topup_expire(db(),(int)$user['id']);
    if($selected['provider']==='whop') {
        if(topup_used_cents(db(),(int)$user['id'])+$cents>TOPUP_DAILY_CENTS) fail(422,'Daily limit is $100 in successful non-crypto credits. Pending and failed attempts do not reserve allowance.');
        echo json_encode(whop_create((int)$user['id'],whop_decimal($cents),$key));
        exit;
    }
    // Existing Binance flow remains separate from Whop and the non-crypto allowance.
    $order=credits_create_topup_order((int)$user['id'],whop_decimal($cents),'USD',hash('sha256',$user['id'].':'.$key),'binancepay');
    if($order['status']!=='PENDING') fail(409,'This checkout is closed. Start a new top-up.');
    require_once __DIR__.'/../../includes/binancepay.php';
    $url=$cfg['app']['url'].'/topup/binancepay.php?id='.$order['public_id'];
    $data=binancepay_create_order($order['public_id'],whop_decimal($cents),$cfg['app']['url'].'/api/webhooks/binancepay.php',$url);
    if(!empty($data['prepayId']))credits_attach_charge_id((int)$order['id'],(string)$data['prepayId']);
    echo json_encode(['ok'=>true,'url'=>$url,'public_id'=>$order['public_id']]);
} catch (InvalidArgumentException $e) { fail(409,'Checkout is closed or does not match this request. Start a new top-up.');
} catch (Throwable $e) {
    if($order)topup_review(db(),(int)$order['id'],'Checkout request could not be confirmed; review required.');
    error_log('[topup-create] '.get_class($e));
    fail(503,'Unable to confirm checkout. Retry with the same request or contact support.');
}
