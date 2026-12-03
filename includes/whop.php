<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/ulid.php';

const WHOP_API_VERSION = '2026-11-13-1';
const WHOP_INTEGRATION = 'imeihub-wallet-v1';

function whop_config(): array { return (require __DIR__ . '/config.php')['whop']; }
function whop_cents(string $amount): int {
    if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $amount, $m)) {
        throw new RuntimeException('Invalid monetary amount');
    }
    return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}
function whop_decimal(int $cents): string {
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string)(abs($cents) % 100), 2, '0', STR_PAD_LEFT);
}
function whop_money(?array $money): int {
    if ($money === null) return 0;
    if (($money['currency'] ?? '') !== 'usd' || ($money['decimals'] ?? null) !== 2) throw new RuntimeException('Unexpected currency');
    return whop_cents((string)($money['amount'] ?? ''));
}
function whop_methods(): array {
    return ['include_platform_defaults' => true, 'enabled' => [], 'disabled' => ['crypto', 'crypto_subscription']];
}
function whop_api(string $method, string $path, ?array $body = null, ?string $idempotency = null): array {
    $cfg = whop_config();
    if ($cfg['api_key'] === '' || !in_array($cfg['mode'], ['live', 'sandbox'], true)) throw new RuntimeException('Whop configuration unavailable');
    $base = $cfg['mode'] === 'live' ? 'https://api.whop.com/api/v1' : 'https://sandbox-api.whop.com/api/v1';
    $headers = ['Authorization: Bearer ' . $cfg['api_key'], 'Api-Version-Date: ' . WHOP_API_VERSION, 'Content-Type: application/json'];
    if ($idempotency !== null) $headers[] = 'Idempotency-Key: ' . $idempotency;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    // Never return provider response bodies or secrets to the customer/logs.
    if ($raw === false || $status < 200 || $status >= 300) throw new RuntimeException('Whop API request failed: HTTP ' . $status);
    $result = json_decode($raw, true, 128, JSON_THROW_ON_ERROR);
    if (!is_array($result)) throw new RuntimeException('Invalid Whop response');
    return $result;
}
function whop_create(int $userId, string $amount, string $key, ?callable $request = null): array {
    $request ??= whop_api(...);
    $cfg = whop_config();
    if (!$cfg['enabled'] || $cfg['api_key'] === '' || $cfg['webhook_secret'] === '') throw new RuntimeException('Whop is not ready');
    $cents = whop_cents($amount);
    if ($cents < 100 || $cents > 50000 || !preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $key)) throw new InvalidArgumentException('Invalid top-up request');
    $total = $cents + intdiv($cents * 5 + 50, 100);
    $idem = hash('sha256', 'whop:' . $cfg['mode'] . ':' . $userId . ':' . $key);
    $db = db();
    $lock = 'whop:' . substr($idem, 0, 50);
    $q = $db->prepare('SELECT GET_LOCK(?, 0)'); $q->execute([$lock]);
    if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Checkout already being created; retry with the same key');
    try {
        $q = $db->prepare('SELECT * FROM whop_orders WHERE idempotency_key=?'); $q->execute([$idem]); $o = $q->fetch();
        if (!$o) {
            $id = ulid();
            $db->beginTransaction();
            try {
                $db->prepare("INSERT INTO topup_orders(public_id,user_id,amount,currency,provider,idempotency_key) VALUES(?, ?, ?, 'USD', 'whop', ?)")
                    ->execute([$id, $userId, whop_decimal($cents), $idem]);
                $db->prepare('INSERT INTO whop_orders(public_id,user_id,idempotency_key,credit_cents,charge_cents,account_id,product_id,mode) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([$id, $userId, $idem, $cents, $total, $cfg['account_id'], $cfg['product_id'], $cfg['mode']]);
                $db->commit();
            } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
            $q->execute([$idem]); $o = $q->fetch();
        }
        if ((int)$o['user_id'] !== $userId || (int)$o['credit_cents'] !== $cents || $o['account_id'] !== $cfg['account_id'] || $o['product_id'] !== $cfg['product_id']) throw new InvalidArgumentException('Idempotency key already used for another quote');
        if ($o['payment_id'] !== null) return ['ok'=>true,'public_id'=>$o['public_id'],'url'=>'/topup/whop-return.php?id='.$o['public_id']];
        if ($o['checkout_url']) return ['ok'=>true,'public_id'=>$o['public_id'],'url'=>$o['checkout_url']];
        $meta = ['integration'=>WHOP_INTEGRATION,'invoice_reference'=>$o['public_id']];
        if (!$o['variant_id']) {
            $v = $request('POST', '/variants', ['account_id'=>$o['account_id'],'product_id'=>$o['product_id'],
                'billing_type'=>'one_time','currency'=>'usd','initial_price'=>$total / 100,'visibility'=>'hidden',
                'release_method'=>'buy_now','stock'=>1,'unlimited_stock'=>false,'allow_multiple_quantity'=>false,
                'adaptive_pricing_enabled'=>true,'three_ds_level'=>'mandate_challenge','title'=>'IMEI report credits',
                'metadata'=>$meta,'payment_method_configuration'=>whop_methods()], 'imeihub-variant-'.$o['public_id']);
            if (!preg_match('/^plan_[A-Za-z0-9]+$/D', $v['id'] ?? '') || ($v['account']['id'] ?? '') !== $o['account_id'] || ($v['product']['id'] ?? '') !== $o['product_id']) throw new RuntimeException('Unexpected variant');
            $o['variant_id'] = $v['id'];
            $db->prepare('UPDATE whop_orders SET variant_id=? WHERE public_id=?')->execute([$v['id'],$o['public_id']]);
        }
        $app = (require __DIR__.'/config.php')['app']['url'];
        if (!str_starts_with($app, 'https://')) throw new RuntimeException('HTTPS APP_URL is required');
        $c = $request('POST','/checkout_configurations',['account_id'=>$o['account_id'],'variant_id'=>$o['variant_id'],
            'mode'=>'payment','metadata'=>$meta,'payment_method_configuration'=>whop_methods(),
            'redirect_url'=>$app.'/topup/whop-return.php?id='.$o['public_id']], 'imeihub-checkout-'.$o['public_id']);
        $u = parse_url($c['purchase_url'] ?? '');
        $blocked = $c['effective_payment_method_configuration']['disabled'] ?? [];
        if (array_diff(['crypto','crypto_subscription'], $blocked)) throw new RuntimeException('Crypto exclusion was not applied');
        $expectedHost = $cfg['mode'] === 'live' ? 'whop.com' : 'sandbox.whop.com';
        if (($c['account_id'] ?? '') !== $o['account_id'] || ($c['variant']['id'] ?? '') !== $o['variant_id'] ||
            ($c['variant']['billing_type'] ?? '') !== 'one_time' || ($c['variant']['currency'] ?? '') !== 'usd' ||
            whop_cents(number_format((float)($c['variant']['initial_price'] ?? -1), 2, '.', '')) !== $total ||
            !preg_match('/^ch_[A-Za-z0-9]+$/D', $c['id'] ?? '') || ($u['scheme'] ?? '') !== 'https' || ($u['host'] ?? '') !== $expectedHost ||
            isset($u['user']) || isset($u['pass']) || isset($u['port'])) throw new RuntimeException('Unexpected checkout configuration');
        $db->prepare('UPDATE whop_orders SET checkout_id=?,checkout_url=? WHERE public_id=?')->execute([$c['id'],$c['purchase_url'],$o['public_id']]);
        return ['ok'=>true,'public_id'=>$o['public_id'],'url'=>$c['purchase_url']];
    } finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); }
}

/** Verify exact bytes using Whop SDK 2.8.1 semantics (literal signing secret, prefix included). */
function whop_verify(string $raw, array $headers, string $secret, ?int $now = null): array {
    $id = $headers['webhook-id'] ?? ''; $ts = $headers['webhook-timestamp'] ?? ''; $sig = $headers['webhook-signature'] ?? '';
    if ($secret === '' || strlen($raw) > 1048576 || !preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $id) || !ctype_digit($ts) || abs(($now ?? time())-(int)$ts)>300) throw new RuntimeException('Invalid webhook');
    $expected = base64_encode(hash_hmac('sha256', $id.'.'.$ts.'.'.$raw, $secret, true));
    $valid = false;
    foreach (explode(' ', $sig) as $s) if (str_starts_with($s, 'v1,') && hash_equals($expected, substr($s, 3))) $valid = true;
    if (!$valid) throw new RuntimeException('Invalid webhook signature');
    $event = json_decode($raw, true, 128, JSON_THROW_ON_ERROR);
    if (!is_array($event) || ($event['id'] ?? '') !== $id) throw new RuntimeException('Webhook ID mismatch');
    return $event;
}

/** Only authoritative payments fetched from Whop may reach this validator. */
function whop_target(array $p, array $o): ?int {
    foreach (['account_id','product_id','variant_id'] as $f) if (($p[$f] ?? '') !== $o[$f]) throw new RuntimeException('Payment binding mismatch');
    if (($p['checkout_configuration_id'] ?? '') !== $o['checkout_id'] || ($p['metadata']['integration'] ?? '') !== WHOP_INTEGRATION || ($p['metadata']['invoice_reference'] ?? '') !== $o['public_id']) throw new RuntimeException('Payment metadata mismatch');
    if (($p['currency'] ?? '') !== 'usd' || !in_array($p['billing_reason'] ?? '', ['one_time','subscription_create'], true) || !empty($p['promo_code_id']) || in_array($p['payment_method_type'] ?? '', ['crypto','crypto_subscription'], true)) throw new RuntimeException('Payment policy mismatch');
    if (($p['status'] ?? '') !== 'paid') {
        // A formerly credited payment which is no longer paid cannot fund further service usage.
        return (int)($o['credited_cents'] ?? 0) > 0 ? 0 : null;
    }
    $total = whop_money($p['total'] ?? null); $tax = whop_money($p['tax_amount'] ?? null);
    $expected = (int)$o['charge_cents'];
    if (whop_money($p['subtotal'] ?? null) !== $expected || $total !== $expected + (($p['tax_behavior'] ?? '') === 'exclusive' ? $tax : 0)) throw new RuntimeException('Payment amount mismatch');
    $refund = whop_money($p['refunded_amount'] ?? null);
    if ($refund > $total) throw new RuntimeException('Refund exceeds payment');
    $s = $p['substatus'] ?? '';
    if (in_array($s, ['refunded','auto_refunded','dispute_lost','resolution_lost','dispute_closed'], true)) return 0;
    // Hold disputed funds. Reconciliation restores the remaining credit only after a confirmed win.
    if (str_starts_with($s,'dispute_') || str_starts_with($s,'resolution_') || in_array($s,['open_dispute','open_resolution'],true)) {
        if (!in_array($s,['dispute_won','dispute_warning_closed','resolution_won'],true)) return 0;
    } elseif (!in_array($s,['succeeded','partially_refunded'],true)) return null;
    return (int)$o['credit_cents'] - intdiv((int)$o['credit_cents'] * $refund + intdiv($total,2), $total);
}

function whop_settle(string $paymentId, ?callable $retrieve = null): void {
    if (!preg_match('/^pay_[A-Za-z0-9]+$/D', $paymentId)) throw new RuntimeException('Invalid payment ID');
    $db = db();
    // Serialize the API read as well as the write, preventing stale snapshots from restoring reversed funds.
    $lock='whop-pay:'.$paymentId;
    $q=$db->prepare('SELECT GET_LOCK(?,0)'); $q->execute([$lock]);
    if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Payment busy');
    try {
        $p=$retrieve ? $retrieve($paymentId) : whop_api('GET','/payments/'.$paymentId);
        if (($p['id'] ?? '') !== $paymentId) throw new RuntimeException('Wrong payment response');
        if (($p['metadata']['integration'] ?? '') === 'imeihub-guest-v1') {
            require_once __DIR__.'/guest_checkout.php';
            guest_whop_settle($p);
            return;
        }
        if (($p['metadata']['integration'] ?? '') !== WHOP_INTEGRATION) return;
        $id=$p['metadata']['invoice_reference'] ?? '';
        $db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE'); $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT * FROM whop_orders WHERE public_id=? FOR UPDATE'); $q->execute([$id]); $o=$q->fetch();
            if (!$o) throw new RuntimeException('Unknown Whop order');
            $cfg=whop_config();
            if ($o['mode'] !== $cfg['mode'] || $o['account_id'] !== $cfg['account_id']) throw new RuntimeException('Environment mismatch');
            $target=whop_target($p,$o);
            if ($target === null) { $db->commit(); return; }
            if ($o['payment_id'] !== null && $o['payment_id'] !== $paymentId) throw new RuntimeException('Multiple payments require review');
            $q=$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE'); $q->execute([$o['user_id']]);
            if (!$q->fetch()) throw new RuntimeException('Missing user');
            $delta=$target-(int)$o['credited_cents']; $version=(int)$o['ledger_version'];
            if ($delta !== 0) {
                $version++;
                $q=$db->prepare('SELECT COALESCE(SUM(amount),0) FROM credit_transactions WHERE user_id=?'); $q->execute([$o['user_id']]);
                // Signed decimal conversion; negative balances retain debt after a spent top-up is reversed.
                $balance=(string)$q->fetchColumn(); $negative=str_starts_with($balance,'-');
                $balanceCents=whop_cents(ltrim($balance,'-'))*($negative?-1:1)+$delta;
                $db->prepare('INSERT INTO credit_transactions(user_id,amount,type,reference_type,reference_id,balance_after,description) VALUES(?,?,?,?,?,?,?)')
                    ->execute([$o['user_id'],whop_decimal($delta),$version===1 && $delta>0?'TOPUP':'ADJUSTMENT','WhopOrder',$id.':'.$version,whop_decimal($balanceCents),'Whop payment reconciliation']);
                $db->prepare('UPDATE users SET cached_balance=? WHERE id=?')->execute([whop_decimal($balanceCents),$o['user_id']]);
            }
            $db->prepare('UPDATE whop_orders SET payment_id=?,credited_cents=?,ledger_version=?,last_checked_at=NOW(),last_error=NULL WHERE public_id=?')->execute([$paymentId,$target,$version,$id]);
            $db->prepare("UPDATE topup_orders SET provider_payment_intent=?,status=?,paid_at=COALESCE(paid_at,NOW()),credited_at=IF(? > 0,COALESCE(credited_at,NOW()),credited_at) WHERE public_id=? AND provider='whop'")
                ->execute([$paymentId,$target>0?'CREDITED':'REFUNDED',$target,$id]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    } finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); }
}
