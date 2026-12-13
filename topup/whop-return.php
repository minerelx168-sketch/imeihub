<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/layout.php';
header('Cache-Control: no-store');
$user=auth_require();
$id=(string)($_GET['id'] ?? '');
$q=db()->prepare("SELECT t.public_id,t.status,w.credited_cents FROM topup_orders t JOIN whop_orders w ON w.public_id=t.public_id WHERE t.public_id=? AND t.user_id=? AND t.provider='whop'");
$q->execute([$id,$user['id']]); $o=$q->fetch();
if (!$o) { http_response_code(404); exit('Top-up not found'); }
layout_head('Payment status · IMEIHub','Your IMEI report credit payment status.');
?>
<section class="container container--narrow">
<h1><?= $o['status']==='CREDITED' ? 'Payment confirmed' : ($o['status']==='REFUNDED' ? 'Payment refunded or under review' : 'Waiting for payment confirmation') ?></h1>
<p><?= $o['status']==='CREDITED' ? 'Your wallet credit has been updated.' : 'We will update your wallet after verification. Some local payment methods take longer. Do not pay again while confirmation is pending.' ?></p>
<p><a href="/dashboard.php">View wallet</a> · <a href="/topup.php">Top up</a></p>
</section>
<script>
const currentStatus=<?= json_encode($o['status']) ?>;
if(currentStatus==='CREDITED') sessionStorage.removeItem('topup_idem');
let checks=0;
async function poll(){
 try { const r=await fetch('/api/topup/status.php?id='+encodeURIComponent(<?= json_encode($id) ?>),{credentials:'same-origin'});
 const p=await r.json(); if(p.ok && p.status!==currentStatus){location.reload();return;} } catch(e){}
 if(++checks<30) setTimeout(poll,5000);
}
if(currentStatus==='PENDING'||currentStatus==='PAID')setTimeout(poll,3000);
</script>
<?php layout_foot(); ?>
