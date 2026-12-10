<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/whop.php';
$watch=in_array('--watch',$argv,true);
do {
    $failed=0; $closed=0;
    topup_expire(db());
    $orders=db()->query('SELECT w.public_id FROM whop_orders w
        JOIN topup_orders t ON t.public_id=w.public_id
        LEFT JOIN topup_checkout_meta m ON m.order_id=t.id
        LEFT JOIN whop_closed_checkouts c ON c.public_id=w.public_id
        WHERE t.status IN ("PENDING","EXPIRED","FAILED","PAID") AND c.public_id IS NULL AND w.created_at <= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        ORDER BY COALESCE(m.updated_at,w.created_at),w.public_id LIMIT 100')->fetchAll();
    foreach($orders as $o) {
        try { whop_close_checkout($o['public_id']); $closed++; }
        catch(Throwable $e) { $failed++; }
    }
    if($closed||$failed||!$watch)printf("Expired checkout sweep: closed=%d retry=%d\n",$closed,$failed);
    if($watch)sleep(1);
} while($watch);
exit($failed?1:0);
