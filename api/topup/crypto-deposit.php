<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/auth.php';
require_once __DIR__.'/../../includes/functions.php';
require_once __DIR__.'/../../includes/crypto_deposits.php';
header('Content-Type: application/json');header('Cache-Control: no-store');
function cd_fail(int $code,string $msg):never {http_response_code($code);echo json_encode(['ok'=>false,'error'=>$msg]);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')cd_fail(405,'POST only.');
$user=auth_user();if(!$user)cd_fail(401,'Please sign in.');
$cfg=require __DIR__.'/../../includes/config.php';
if(rtrim($_SERVER['HTTP_ORIGIN']??'','/')!==$cfg['app']['url']||!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))cd_fail(403,'Invalid request origin.');
if(!rate_limit_allow('crypto-deposit:'.(int)$user['id'],30))cd_fail(429,'Please wait before checking again.');
$body=json_decode(file_get_contents('php://input',false,null,0,8192),true);
if(!is_array($body))cd_fail(400,'Invalid request.');
try{
    $action=$body['action']??'';
    if($action==='create'){
        $amount=$body['amountCents']??null;if(!is_int($amount))cd_fail(400,'Invalid amount.');
        $o=cd_create((int)$user['id'],$amount,(string)($body['token']??''),(string)($body['idempotencyKey']??''));
    }else{
        $id=(string)($body['reference']??'');
        $o=cd_owned($id,(int)$user['id']); // Ownership before all chain work and status reads.
        if(!in_array($action,['check','status'],true))cd_fail(400,'Invalid action.');
        $needsReview=false;
        if($action==='check'&&in_array($o['status'],['pending','confirming','expired'],true)){
            $tx=strtolower(trim((string)($body['txid']??'')));
            if($tx!=='')$needsReview=cd_process($tx,$o)!==$id;
            // Automatic scanning is done by the durable worker, even after the customer closes this page.
            $o=cd_owned($id,(int)$user['id']);
        }
    }
    echo json_encode(['ok'=>true,'deposit'=>cd_view($o),'needsReview'=>$needsReview??false],JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException $e){cd_fail(400,$e->getMessage());}
catch(Throwable $e){error_log('Crypto deposit request: '.get_class($e));cd_fail(503,'Verification is temporarily unavailable. Keep your transaction ID and do not send again.');}
