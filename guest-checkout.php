<?php
declare(strict_types=1);
require_once __DIR__.'/includes/guest_checkout.php';
$cfg=guest_config();
if(!$cfg['enabled']){http_response_code(404);exit('Guest checkout is not enabled.');}
try{$s=guest_quote((string)($_GET['code']??''));guest_secret();}catch(Throwable $e){http_response_code(404);exit('Report unavailable.');}
$visitor=(string)($_COOKIE['imeihub_guest']??'');
if(!preg_match('/^[a-f0-9]{64}$/D',$visitor))setcookie('imeihub_guest',bin2hex(random_bytes(32)),['expires'=>time()+86400,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex');
function gh(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
$whop=whop_config();$card=$whop['enabled']&&$s['cents']>=100;
$crypto=$cfg['crypto_enabled'];
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Guest checkout · IMEIHub</title><link rel="stylesheet" href="/assets/funding.css"></head>
<body><main class="ih-funding" style="max-width:720px;margin:32px auto;padding:20px">
<a href="/services.php">← Services</a><h1>Check your IMEI without an account</h1><h2><?= gh($s['name']) ?></h2><p>Report: <strong>$<?= whop_decimal($s['cents']) ?> USD</strong>. Your existing member credit is unchanged.</p>
<form id="guest-form" data-code="<?= gh($s['code']) ?>" data-cents="<?= $s['cents'] ?>">
<fieldset><legend>Payment method</legend>
<?php if($card): ?><label><input type="radio" name="method" value="card" checked> Card / Apple Pay / Google Pay / bank methods</label><p>Service + 5% fee: $<?= whop_decimal($s['cents']+intdiv($s['cents']*5+50,100)) ?> USD before applicable tax. Available methods depend on Whop eligibility.</p><?php else: ?><p>Guest card checkout requires a report priced at least $1. <a href="/login.php">Sign in to use existing credits</a> for smaller reports.</p><?php endif; ?>
<?php if($crypto): ?><label><input type="radio" name="method" value="crypto" <?= !$card?'checked':'' ?>> Crypto — automatic transfer verification</label><select name="token" aria-label="Token"><option>USDT</option><option>USDC</option></select><p>BNB Smart Chain only. Send the exact four-decimal invoice amount. No merchant fee; network fees are your responsibility.</p><?php endif; ?>
</fieldset><p><label>IMEI <input name="imei" required pattern="[0-9]{15}" maxlength="15" inputmode="numeric" autocomplete="off"></label></p><p><label>Email <input name="email" type="email" required maxlength="254" autocomplete="email"></label></p>
<p><label><input name="terms" type="checkbox" required> I accept the <a href="/terms.php">terms</a> and <a href="/refund-policy">refund policy</a>. Results appear after payment verification and provider processing.</label></p>
<p>Keep the private order link shown next. Supplier failures or uncertain transfers require support review; refunds are not instant.</p><button type="submit" <?= !$card&&!$crypto?'disabled':'' ?>>Continue to payment</button><p id="guest-error" role="alert"></p></form>
<section id="guest-ready" hidden><h2>Your private order link</h2><p>Save this link before paying. Anyone with it can view your report.</p><a id="guest-receipt">Open private order</a><p><a id="guest-pay">Continue to secure payment</a></p></section></main>
<?php require_once __DIR__.'/includes/analytics.php';ih_analytics_head(); ?><script defer src="/assets/guest-checkout.js"></script></body></html>
