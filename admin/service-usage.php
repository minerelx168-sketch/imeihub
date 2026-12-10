<?php
declare(strict_types=1);
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/admin_reports.php';
admin_require(); header('Cache-Control: private, no-store');
$pdo = db(); $f = report_filters($_GET);
$statuses = ['SUCCESS','PENDING','PROCESSING','FAILED','REFUNDED'];
[$where, $args] = report_where($f, 's', 's.status', $statuses, 'CONCAT_WS(" ", s.public_id, u.email, s.service_code, p.name)');
$join = ' FROM service_usages s JOIN users u ON u.id = s.user_id LEFT JOIN service_prices p ON p.code = s.service_code ';
$kpi = report_query($pdo, 'SELECT COUNT(*) AS total, COALESCE(SUM(s.status="SUCCESS"),0) AS succeeded, COALESCE(SUM(s.status IN ("FAILED","REFUNDED")),0) AS unsuccessful, COALESCE(SUM(CASE WHEN s.status="SUCCESS" THEN s.cost ELSE 0 END),0) AS cost' . $join . 'WHERE ' . $where, $args)[0];
$total = (int) $kpi['total']; $f['page'] = min($f['page'], max(1, (int) ceil($total/50)));
$rows = report_query($pdo, 'SELECT s.public_id,s.user_id,s.service_code,s.cost,s.status,s.error_message,s.created_at,s.completed_at,u.email,p.name' . $join . 'WHERE ' . $where . ' ORDER BY s.id DESC LIMIT 50 OFFSET ' . (($f['page']-1)*50), $args);
$groups = report_query($pdo, 'SELECT s.service_code, MAX(p.name) AS name, COUNT(*) AS n, SUM(s.status="SUCCESS") AS succeeded' . $join . 'WHERE ' . $where . ' GROUP BY s.service_code ORDER BY n DESC', $args);
layout_head('Admin · All service usage'); admin_nav('usage'); ?>
<link rel="stylesheet" href="/assets/admin-reports.css">
<main class="container ar"><div class="ar-head"><div><h1>All service usage</h1><p>Recorded service orders across all members, including free and paid services. Viewing this report never runs a lookup or changes credit.</p></div><a class="ar-button" href="/admin/topups.php">Top-ups &amp; reconcile →</a></div>
<?php report_form($f, $statuses, 'Email, order ID, service name or code'); ?>
<div class="ar-grid"><?php report_card('Recorded orders', number_format($total)); report_card('Successful', number_format((int)$kpi['succeeded'])); report_card('Failed / refunded', number_format((int)$kpi['unsuccessful'])); report_card('Successful service value', '$'.number_format((float)$kpi['cost'],2), 'Recorded service cost, not top-up revenue'); ?></div>
<details class="ar-notice"><summary>Usage by service</summary><div class="ar-table-wrap"><table><tr><th>Service</th><th>Orders</th><th>Successful</th></tr><?php foreach ($groups as $g): ?><tr><td><?= admin_h($g['name'] ?: $g['service_code']) ?><small><?= admin_h($g['service_code']) ?></small></td><td><?= (int)$g['n'] ?></td><td><?= (int)$g['succeeded'] ?></td></tr><?php endforeach ?></table></div></details>
<div class="ar-table-wrap"><table><thead><tr><th>Created / Order</th><th>Customer</th><th>Service</th><th>Cost</th><th>Status</th><th>Completed / Note</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr>
<td><?= admin_h($r['created_at']) ?><small><?= admin_h($r['public_id']) ?></small></td><td><a href="/admin/user.php?id=<?= (int)$r['user_id'] ?>">#<?= (int)$r['user_id'] ?></a><small><?= admin_h($r['email']) ?></small></td>
<td><?= admin_h($r['name'] ?: $r['service_code']) ?><small><?= admin_h($r['service_code']) ?></small></td><td>$<?= number_format((float)$r['cost'],2) ?></td><td><?= report_badge($r['status']) ?></td><td><?= admin_h($r['completed_at'] ?: '—') ?><small><?= admin_h($r['error_message']) ?></small></td></tr><?php endforeach ?>
<?php if (!$rows): ?><tr><td colspan="6" class="ar-empty">No service orders match these filters.</td></tr><?php endif ?></tbody></table></div>
<?php report_pages($f,$total); ?><p>This view covers records in service_usages. Anonymous cache-only lookups are not order records and cannot be reconstructed as a complete activity log.</p></main><?php layout_foot(); ?>
