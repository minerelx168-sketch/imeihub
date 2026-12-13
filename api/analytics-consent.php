<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/guest_checkout.php';
require_once __DIR__.'/../includes/analytics.php';
header('Content-Type: application/json');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!==(require __DIR__.'/../includes/config.php')['app']['url']){http_response_code(403);exit;}
try{
    $b=json_decode(file_get_contents('php://input',false,null,0,4096),true);
    $oldExpiry=ih_consent_expiry();$allow=($b['choice']??'')==='granted';
    if(($b['action']??'')==='sync'&&!$oldExpiry){http_response_code(401);echo '{"ok":false}';exit;}
    $expires=$oldExpiry?:time()+30*86400;
    $value=$allow?$expires.'.'.hash_hmac('sha256','analytics:'.$expires,guest_secret()):'';
    setcookie('imeihub_analytics',$value,['expires'=>$allow?$expires:time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    $attribution=$allow?ih_attribution_next($b['attribution']??[],ih_attribution_read((string)($_COOKIE['imeihub_attribution']??''))):null;
    setcookie('imeihub_attribution',$attribution?ih_attribution_sign($attribution):'',['expires'=>$attribution?min($expires,$attribution['expires_at']):time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    if($allow&&!preg_match('/^[a-f0-9]{64}$/D',(string)($_COOKIE['imeihub_guest']??'')))setcookie('imeihub_guest',bin2hex(random_bytes(32)),['expires'=>$expires,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    if(!$allow&&preg_match('/^[a-f0-9]{64}$/D',(string)($_COOKIE['imeihub_guest']??''))){
        $visitor=hash_hmac('sha256','visitor:'.$_COOKIE['imeihub_guest'],guest_secret());
        db()->prepare('UPDATE guest_orders SET analytics_context=NULL WHERE analytics_visitor=?')->execute([$visitor]);
        db()->prepare('DELETE FROM imeihub_ga4_member_context WHERE visitor_hash=?')->execute([$visitor]);
    }
    echo json_encode(['ok'=>true,'expires_at'=>$allow?$expires:time()+30*86400]);
}catch(Throwable $e){http_response_code(503);echo '{"ok":false}';}
