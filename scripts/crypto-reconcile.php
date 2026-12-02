<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/crypto_deposits.php';
$failures=0;
// Keep processing existing requests even with new-request creation disabled.
$rows=db()->query("SELECT * FROM crypto_deposits WHERE status IN ('pending','confirming') ORDER BY last_checked_epoch,created_epoch LIMIT 50")->fetchAll();
foreach($rows as$o){
    try{cd_scan($o);}
    catch(Throwable $e){
        $failures++;
        db()->prepare("UPDATE crypto_deposits SET last_error='Chain scan failed; cursor retained',last_checked_epoch=? WHERE public_id=?")->execute([time(),$o['public_id']]);
    }
}
echo 'Crypto reconciliation: checked='.count($rows).' errors='.$failures."\n";
exit($failures?1:0);
