<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/whop.php';
$failures=0;
// Process queued events even when new checkout creation is disabled.
foreach (db()->query('SELECT event_id,payment_id FROM whop_events WHERE processed_at IS NULL ORDER BY created_at LIMIT 100')->fetchAll() as $e) {
    try {
        whop_settle($e['payment_id']);
        db()->prepare('UPDATE whop_events SET processed_at=NOW(),last_error=NULL WHERE event_id=?')->execute([$e['event_id']]);
    } catch (Throwable $error) {
        $failures++;
        db()->prepare("UPDATE whop_events SET attempts=attempts+1,last_error='Payment verification requires retry/review' WHERE event_id=?")->execute([$e['event_id']]);
    }
}
// Scan oldest checked orders, including credited ones: refunds/disputes can arrive later.
foreach (db()->query('SELECT * FROM whop_orders WHERE variant_id IS NOT NULL ORDER BY COALESCE(last_checked_at,created_at),public_id LIMIT 100')->fetchAll() as $o) {
    try {
        $cfg=whop_config();
        if ($o['mode'] !== $cfg['mode'] || $o['account_id'] !== $cfg['account_id']) continue;
        if ($o['payment_id']) whop_settle($o['payment_id']);
        else {
            $after=null;
            do {
                $query=['account_id'=>$o['account_id'],'variant_id'=>$o['variant_id'],'first'=>100];
                if ($after) $query['after']=$after;
                $page=whop_api('GET','/payments?'.http_build_query($query));
                foreach ($page['data'] ?? [] as $p) whop_settle($p['id']);
                $after=($page['page_info']['has_next_page'] ?? false) ? ($page['page_info']['end_cursor'] ?? null) : null;
            } while ($after);
        }
        db()->prepare('UPDATE whop_orders SET last_checked_at=NOW(),last_error=NULL WHERE public_id=?')->execute([$o['public_id']]);
    } catch (Throwable $error) {
        $failures++;
        db()->prepare("UPDATE whop_orders SET last_checked_at=NOW(),last_error='Payment verification requires retry/review' WHERE public_id=?")->execute([$o['public_id']]);
    }
}
fwrite(STDOUT, "Whop reconciliation finished; failures=".$failures."\n");
exit($failures ? 1 : 0);
