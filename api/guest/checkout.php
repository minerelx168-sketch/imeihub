<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/guest_checkout.php';
header('Content-Type: application/json');header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
$app=(require __DIR__.'/../../includes/config.php')['app']['url'];
if(($_SERVER['HTTP_ORIGIN']??'')!==$app){http_response_code(403);exit;}
try{
    if(!rate_limit_allow(client_ip(),10)){http_response_code(429);echo '{"ok":false,"error":"Please wait before trying again"}';exit;}
    $b=json_decode(file_get_contents('php://input',false,null,0,16385),true,16,JSON_THROW_ON_ERROR);
    if(!is_array($b))throw new InvalidArgumentException('Invalid request');
    // Admin sessions must not create production analytics conversions.
    require_once __DIR__.'/../../includes/auth.php';$user=auth_user();
    if($user){ require_once __DIR__.'/../../includes/admin.php'; if(admin_is_current())unset($b['analytics']); }
    echo json_encode(guest_create($b,(string)($_COOKIE['imeihub_guest']??'')));
}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);}
catch(Throwable $e){http_response_code(503);echo '{"ok":false,"error":"Checkout is temporarily unavailable. Retry with the same details; do not create another payment."}';}
