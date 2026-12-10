<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/topup_policy.php';
header('Cache-Control: no-store');
$user=auth_require();
topup_expire(db(),(int)$user['id']);
$id=(string)($_GET['id'] ?? '');
$q=db()->prepare("SELECT t.public_id,t.status,w.credited_cents,m.state AS review_state FROM topup_orders t JOIN whop_orders w ON w.public_id=t.public_id LEFT JOIN topup_checkout_meta m ON m.order_id=t.id WHERE t.public_id=? AND t.user_id=? AND t.provider='whop'");
$q->execute([$id,$user['id']]); $o=$q->fetch();
if (!$o) { http_response_code(404); exit('Top-up not found'); }
layout_head('Payment status · IMEIHub','Your IMEI report credit payment status.');
?>
<section class="container container--narrow">
<?php $review=$o['review_state']==='REVIEW' && $o['status']!=='CREDITED'; ?>
<h1><?= $o['status']==='CREDITED' ? 'Payment confirmed' : ($review ? 'Payment needs review' : match($o['status']) {'EXPIRED'=>'Checkout expired', 'FAILED'=>'Payment unsuccessful', 'REFUNDED'=>'Payment refunded or under review', default=>'Waiting for payment confirmation'}) ?></h1>
<p><?= $o['status']==='CREDITED' ? 'Your wallet credit has been updated.' : ($review ? 'No new credit has been added. Contact support with this order ID before paying again.' : ($o['status']==='EXPIRED' ? 'This checkout has passed its 30-minute deadline. If you already paid, contact support before making another payment.' : 'Your wallet updates only after verified payment. Do not pay again while confirmation is pending.')) ?></p>
<p>Order: <?= htmlspecialchars($id,ENT_QUOTES,'UTF-8') ?> · <a href="/contact.php">Contact support</a></p>
<p><a href="/dashboard.php">View wallet</a> · <a href="/topup.php">Top up</a></p>
</section>
<script>
const currentStatus=<?= json_encode($o['status']) ?>;
if(currentStatus==='CREDITED') sessionStorage.removeItem('topup_idem');
let checks=0;
async function poll(){
 try { const r=await fetch('/api/topup/status.php?id='+encodeURIComponent(<?= json_encode($id) ?>),{credentials:'same-origin'});
 const p=await r.json(); if(p.ok && (p.status!==currentStatus||p.review_required)){location.reload();return;} } catch(e){}
 if(++checks<30) setTimeout(poll,5000);
}
if(!<?= json_encode($review) ?> && (currentStatus==='PENDING'||currentStatus==='PAID'))setTimeout(poll,3000);
</script>
<?php layout_foot(); ?>
