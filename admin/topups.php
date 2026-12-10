<?php
declare(strict_types=1);
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/admin_reports.php';
admin_require();
header('Cache-Control: private, no-store');
$pdo = db(); $f = report_filters($_GET);
$statuses = ['CREDITED', 'PENDING', 'PAID', 'FAILED', 'EXPIRED', 'REFUNDED'];
// Display expiry immediately, even between cron runs. This page performs no writes.
$statusExpr = 'CASE WHEN o.status = "PENDING" AND o.provider NOT LIKE "crypto%" AND o.created_at <= DATE_SUB(NOW(), INTERVAL 30 MINUTE) THEN "EXPIRED" ELSE o.status END';
[$where, $args] = report_where($f, 'o', $statusExpr, $statuses, 'CONCAT_WS(" ", o.public_id, u.email, o.provider, o.provider_charge_id)');
$join = ' FROM topup_orders o JOIN users u ON u.id = o.user_id LEFT JOIN topup_checkout_meta m ON m.order_id = o.id LEFT JOIN whop_orders w ON w.public_id=o.public_id ';
$summary = report_query($pdo, 'SELECT ' . $statusExpr . ' AS display_status, COUNT(*) AS n, COALESCE(SUM(o.amount),0) AS amount' . $join . 'WHERE ' . $where . ' GROUP BY display_status', $args);
$totals = []; $total = 0; foreach ($summary as $r) { $totals[$r['display_status']] = $r; $total += (int) $r['n']; }
$f['page'] = min($f['page'], max(1, (int) ceil($total / 50)));
$offset = ($f['page'] - 1) * 50;
$reviewCount = report_query($pdo, 'SELECT COUNT(*) AS n' . $join . 'WHERE ' . $where . ' AND (m.state = "REVIEW" OR w.last_error IS NOT NULL) AND o.status <> "CREDITED"', $args)[0]['n'];
$rows = report_query($pdo, 'SELECT o.*, u.email, m.state AS checkout_state, CONCAT_WS(" · ",m.reason,w.last_error) AS reason, w.payment_id AS whop_payment_id, ' . $statusExpr . ' AS display_status' . $join . 'WHERE ' . $where . ' ORDER BY o.id DESC LIMIT 50 OFFSET ' . $offset, $args);
$whopEvidence = $pdo->prepare('SELECT COUNT(*) FROM whop_events WHERE payment_id=? AND processed_at IS NOT NULL');
$verify = $pdo->prepare('SELECT COUNT(*) FROM webhook_events WHERE signature_ok = 1 AND provider = ? AND LOCATE(?, raw_body) > 0');
$drift = $pdo->query('SELECT x.* FROM (SELECT u.id, u.email, u.cached_balance AS cached, (SELECT COALESCE(SUM(amount),0) FROM credit_transactions ct WHERE ct.user_id = u.id) AS ledger FROM users u) x WHERE ABS(cached-ledger) >= 0.01 ORDER BY ABS(cached-ledger) DESC LIMIT 100')->fetchAll();
$whopPending = $pdo->query('SELECT event_id,payment_id,last_error,created_at FROM whop_events WHERE processed_at IS NULL ORDER BY created_at LIMIT 50')->fetchAll();
layout_head('Admin · Top-ups & reconcile'); admin_nav('topups');
?>
<link rel="stylesheet" href="/assets/admin-reports.css">
<main class="container ar">
<div class="ar-head"><div><h1>Top-ups &amp; reconcile</h1><p>Successful credits, open checkouts and unsuccessful attempts in one place.</p></div><a class="ar-button" href="/admin/service-usage.php">View all service usage →</a></div>
<?php report_form($f, $statuses, 'Email, order, provider or payment reference'); ?>
<div class="ar-grid">
<?php report_card('Needs review', number_format((int) $reviewCount), 'Includes unconfirmed checkout requests');
report_card('All attempts', number_format($total), 'Within the selected filters');
foreach (['CREDITED' => 'Credited', 'PENDING' => 'Pending', 'PAID' => 'Paid · awaiting credit', 'FAILED' => 'Failed', 'EXPIRED' => 'Expired', 'REFUNDED' => 'Refunded'] as $state => $label) {
    $item = $totals[$state] ?? ['n' => 0, 'amount' => 0];
    report_card($label, number_format((int) $item['n']), '$' . number_format((float) $item['amount'], 2) . ' requested credit');
} ?>
</div>
<p class="ar-notice">The $100 daily non-crypto limit counts successful TOPUP ledger credits only. Failed and expired attempts remain in history. “Paid · awaiting credit” is not wallet credit and may require review.</p>
<div class="ar-table-wrap"><table><thead><tr><th>Created / Order</th><th>Customer</th><th>Method</th><th>Credit amount</th><th>Status</th><th>Reconciliation / reference</th></tr></thead><tbody>
<?php foreach ($rows as $o): ?>
<tr><td><?= admin_h($o['created_at']) ?><small><?= admin_h($o['public_id']) ?></small></td>
<td><a href="/admin/user.php?id=<?= (int) $o['user_id'] ?>">#<?= (int) $o['user_id'] ?></a><small><?= admin_h($o['email']) ?></small></td>
<td><?= admin_h($o['provider']) ?></td><td>$<?= number_format((float) $o['amount'], 2) ?></td>
<td><?= report_badge($o['display_status']) ?><?php if ($o['checkout_state'] === 'REVIEW' && $o['display_status'] !== 'CREDITED'): ?><small>Needs review</small><?php endif ?><small><?= admin_h($o['reason']) ?></small></td>
<td><?php
if (str_starts_with($o['provider'], 'crypto-')) { echo 'On-chain reference · webhook not applicable'; }
elseif ($o['provider'] === 'whop' && $o['status'] === 'CREDITED') {
    $whopEvidence->execute([$o['whop_payment_id']]);
    echo $whopEvidence->fetchColumn() ? 'Whop signed event · API verified' : 'Whop API reconciliation · no retained signed event';
}
elseif ($o['status'] === 'CREDITED') {
    $verify->execute([$o['provider'], $o['provider_charge_id'] ?: $o['public_id']]);
    echo $verify->fetchColumn() ? 'Signed webhook found' : 'No matching webhook in retained logs · review evidence';
} else { echo 'Not credited'; }
?><small><?= admin_h($o['whop_payment_id'] ?: ($o['provider_charge_id'] ?: 'No payment reference')) ?></small></td></tr>
<?php endforeach ?>
<?php if (!$rows): ?><tr><td colspan="6" class="ar-empty">No top-ups match these filters.</td></tr><?php endif ?>
</tbody></table></div>
<?php report_pages($f, $total); ?>
<details class="ar-notice" style="margin-top:24px"><summary>Wallet integrity · <?= $drift ? count($drift) . ' discrepancies (up to 100 shown)' : 'All wallet balances match the ledger' ?></summary>
<p>This comparison is read-only. No balances are repaired or changed here.</p>
<?php if ($drift): ?><div class="ar-table-wrap"><table><tr><th>User</th><th>Cached balance</th><th>Ledger balance</th></tr><?php foreach ($drift as $d): ?><tr><td><?= admin_h($d['email']) ?></td><td><?= admin_h($d['cached']) ?></td><td><?= admin_h($d['ledger']) ?></td></tr><?php endforeach ?></table></div><?php endif ?>
</details>
<?php if ($whopPending): ?>
<details class="ar-notice" style="margin-top:20px"><summary>Whop events awaiting verification · up to 50 oldest shown</summary>
<div class="ar-table-wrap"><table><tr><th>Received</th><th>Event / Payment</th><th>Review note</th></tr><?php foreach ($whopPending as $event): ?><tr><td><?= admin_h($event['created_at']) ?></td><td><?= admin_h($event['event_id']) ?><small><?= admin_h($event['payment_id']) ?></small></td><td><?= admin_h($event['last_error'] ?: 'Awaiting API verification / retry') ?></td></tr><?php endforeach ?></table></div></details>
<?php endif ?>
<p>Report dates use the database session timezone. Daily allowance uses the configured business timezone.</p>
</main><?php layout_foot(); ?>
