<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/guest_checkout.php';
header('Content-Type: application/json');header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
if(($_SERVER['HTTP_ORIGIN']??'')!==(require __DIR__.'/../../includes/config.php')['app']['url']){http_response_code(403);exit;}
try{
    $b=json_decode(file_get_contents('php://input',false,null,0,2048),true,8,JSON_THROW_ON_ERROR);
    $o=guest_authorize((string)($b['reference']??''),(string)($b['token']??''));
    // Read-only: browser visits do not create provider charges or establish payment success.
    echo json_encode(guest_view($o));
}catch(Throwable $e){http_response_code(404);echo '{"ok":false,"error":"Private order not found"}';}
