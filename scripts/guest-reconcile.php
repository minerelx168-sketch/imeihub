<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/guest_checkout.php';
require_once __DIR__.'/../includes/guest_crypto.php';
require_once __DIR__.'/../includes/analytics.php';
require_once __DIR__.'/../includes/guest_notifications.php';
$failures=0;
// Existing orders continue settling even when creation is disabled.
foreach(db()->query('SELECT * FROM guest_orders ORDER BY COALESCE(last_checked_at,created_at),public_id LIMIT 100')->fetchAll()as$o){
    try{
        if($o['method']==='card'&&$o['variant_id']){
            if($o['payment_id'])whop_settle($o['payment_id']);
            else{
                $after=null;
                do{
                    $q=['account_id'=>$o['account_id'],'variant_id'=>$o['variant_id'],'first'=>100];if($after)$q['after']=$after;
                    $page=whop_api('GET','/payments?'.http_build_query($q));foreach($page['data']??[]as$p)whop_settle($p['id']);
                    $after=($page['page_info']['has_next_page']??false)?($page['page_info']['end_cursor']??null):null;
                }while($after);
            }
        }elseif($o['method']==='crypto'&&$o['payment_status']==='pending')guest_crypto_scan($o);
        guest_fulfill($o['public_id']);
        $current=guest_order($o['public_id']);ih_analytics_purchase($current);guest_notify($current);
        db()->prepare('UPDATE guest_orders SET last_checked_at=NOW() WHERE public_id=?')->execute([$o['public_id']]);
    }catch(Throwable $e){$failures++;db()->prepare("UPDATE guest_orders SET last_checked_at=NOW(),last_error='Reconciliation requires retry/review' WHERE public_id=?")->execute([$o['public_id']]);}
}
try{ih_analytics_members();}catch(Throwable $e){$failures++;}
echo 'Guest reconciliation failures='.$failures."\n";exit($failures?1:0);
