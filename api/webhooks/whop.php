<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/whop.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
try {
    $raw = file_get_contents('php://input', false, null, 0, 1048577);
    $event = whop_verify($raw, [
        'webhook-id'=>$_SERVER['HTTP_WEBHOOK_ID'] ?? '',
        'webhook-timestamp'=>$_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '',
        'webhook-signature'=>$_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '',
    ], whop_config()['webhook_secret']);
} catch (Throwable $e) { http_response_code(401); echo '{"ok":false}'; exit; }
$type = (string)($event['type'] ?? '');
$data = $event['data'] ?? [];
// Only use the payload to locate the payment; never trust event amounts/status/identity.
$payment = str_starts_with($type, 'payment.') ? ($data['id'] ?? '') : ($data['payment_id'] ?? $data['payment']['id'] ?? '');
if (!preg_match('/^(payment|refund|dispute|dispute_alert|resolution_center_case)\./', $type)) { echo '{"ok":true}'; exit; }
if (!is_string($payment) || !preg_match('/^pay_[A-Za-z0-9]+$/D', $payment)) { http_response_code(422); echo '{"ok":false}'; exit; }
try {
    db()->prepare('INSERT IGNORE INTO whop_events(event_id,payment_id) VALUES(?,?)')->execute([$event['id'],$payment]);
    // Durable inbox first. The CLI worker retries failed processing even if this request times out.
    whop_settle($payment);
    db()->prepare('UPDATE whop_events SET processed_at=NOW(),last_error=NULL WHERE event_id=?')->execute([$event['id']]);
    echo '{"ok":true}';
} catch (Throwable $e) {
    try { db()->prepare("UPDATE whop_events SET attempts=attempts+1,last_error='Payment verification requires retry/review' WHERE event_id=?")->execute([$event['id']]); } catch (Throwable $_) {}
    error_log('Whop webhook processing requires retry: ' . get_class($e));
    http_response_code(503); echo '{"ok":false}';
}
