<?php
declare(strict_types=1);
require __DIR__.'/includes/layout.php';
require __DIR__.'/includes/auth.php';
require __DIR__.'/includes/credits.php';
require_once __DIR__.'/includes/funding_cards.php';
$user = auth_require();
$balance = credits_get_balance((int)$user['id'], true);
$methods = require __DIR__.'/data/payment_methods.php';
$cards = funding_cards($methods);
$config = require __DIR__.'/includes/config.php';
$nativeCrypto = $config['crypto_deposits']['enabled'];
$esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
header('Cache-Control: no-store');
layout_head('Add funds · IMEIHub', 'Choose a payment method and add credit for your next IMEI report.');
?>
<link rel="stylesheet" href="/assets/funding.css">
<section class="ih-funding" id="funding" data-user="<?= (int)$user['id'] ?>">
    <nav class="ih-breadcrumb" aria-label="Breadcrumb"><a href="/dashboard.php">Dashboard</a><span aria-hidden="true">/</span><span>Add funds</span></nav>
    <header class="ih-funding-hero">
        <div><p class="ih-eyebrow">SECURE ACCOUNT FUNDING</p><h1>Add credit.<br>Choose your way to pay.</h1><p>Choose a payment method, then enter your amount.<br>Your credit is added after payment verification.</p></div>
        <aside class="ih-balance" aria-label="Available credit"><span>Available credit</span><strong><?= $esc(credits_format_usd($balance)) ?></strong><small>Ready for your next IMEI report</small><a href="/dashboard.php">View your account <span aria-hidden="true">↗</span></a></aside>
    </header>
    <?php if (isset($_GET['cancelled'])): ?><p class="ih-notice" role="status">Checkout closed. Check payment status before starting another payment.</p><?php endif; ?>
    <section class="ih-method-panel" aria-labelledby="funding-title">
        <header class="ih-section-header"><div><p class="ih-eyebrow">01 / PAYMENT METHOD</p><h2 id="funding-title">How would you like to pay?</h2></div><span class="ih-secure">✓ Verified before crediting</span></header>
        <div class="ih-method-grid" role="group" aria-label="Payment methods">
        <?php foreach ($cards as $card): $crypto = $card['id'] === 'crypto'; ?>
            <button type="button" class="ih-method-card<?= $crypto ? ' ih-method-card--crypto' : '' ?>"
                data-choice="<?= $esc($card['choice']) ?>" data-method="<?= $esc($card['id']) ?>"
                data-title="<?= $esc($card['title']) ?>" data-provider="<?= $esc($card['provider']) ?>"
                data-fee="<?= $esc($card['fee_pct']) ?>" data-min="<?= $esc($card['min_usd']) ?>" data-max="<?= $esc($card['max_usd']) ?>"
                data-route="<?= $esc($card['route'] ?? '') ?>" data-native-crypto="<?= $crypto && $nativeCrypto ? 'true' : 'false' ?>"
                aria-pressed="false" aria-controls="<?= $crypto && $nativeCrypto ? 'funding-crypto-dialog' : 'funding-checkout' ?>">
                <span class="ih-card-top"><span class="ih-method-symbol" aria-hidden="true"><?= $esc($card['symbol']) ?></span><span class="ih-select-mark" aria-hidden="true">↗</span></span>
                <span class="ih-method-name"><?= $esc($card['title']) ?></span>
                <span class="ih-method-description"><?= $esc($card['description']) ?></span>
                <span class="ih-card-footer"><span><?= $crypto && $nativeCrypto ? 'Automatic transfer scan' : ($card['provider'] === 'whop' ? 'Via Whop checkout' : 'Secure checkout') ?></span><strong><?= (float)$card['fee_pct'] === 0.0 ? 'No website fee' : $esc($card['fee_pct']).'% fee' ?></strong></span>
            </button>
        <?php endforeach; ?>
        </div>
        <?php if (!$cards): ?><p class="ih-notice">Payments are currently unavailable. Please <a href="/contact.php">contact support</a>.</p><?php endif; ?>
        <p class="ih-method-help">Wallet, bank and local payment availability depends on country, device and provider eligibility. Choose your available method on the hosted checkout.</p>
    </section>
    <p id="funding-selection" class="ih-selection" role="status">Choose a payment method above to get started.</p>
    <section class="ih-checkout" id="funding-checkout" hidden aria-labelledby="funding-checkout-title">
        <header class="ih-section-header"><div><p class="ih-eyebrow">02 / CREDIT AMOUNT</p><h2 id="funding-checkout-title" tabindex="-1">Add credit</h2></div><span id="funding-provider" class="ih-secure"></span></header>
        <form id="funding-form" novalidate>
            <div class="ih-checkout-grid"><fieldset id="funding-fields"><legend>Choose an amount</legend>
                <div class="ih-quick-amounts" role="group" aria-label="Quick amounts"><?php foreach ([1,10,25,50,100] as $amount): ?><button type="button" data-amount="<?= $amount ?>" aria-pressed="<?= $amount === 10 ? 'true' : 'false' ?>">$<?= $amount ?></button><?php endforeach; ?></div>
                <label for="funding-amount">Custom amount (USD)</label><div class="ih-money-input"><span aria-hidden="true">$</span><input id="funding-amount" name="amount" inputmode="decimal" type="text" value="10.00" autocomplete="off" aria-describedby="funding-limits" required></div>
                <p id="funding-limits" class="ih-muted"></p><p class="ih-muted">One-time top-up. No subscription.</p>
            </fieldset><section class="ih-summary" aria-label="Payment summary" aria-live="polite">
                <div><span>Credit you receive</span><strong id="funding-credit">—</strong></div>
                <div><span id="funding-fee-label">Processing fee</span><strong id="funding-fee">—</strong></div>
                <div class="ih-summary-total"><span>Total before tax</span><strong id="funding-total">—</strong></div>
                <p>Review any applicable tax, provider fee or currency conversion before confirming payment.</p>
            </section></div>
            <p id="funding-error" class="ih-error" role="alert" hidden></p><button class="ih-primary" id="funding-submit" type="submit">Continue to checkout <span aria-hidden="true">→</span></button>
        </form>
    </section>
    <footer class="ih-funding-foot"><span>✓ Payment verified on the server</span><span>✓ Credit ready for IMEI reports</span><a href="/contact.php">Need help? Contact support ↗</a></footer>
</section>
<?php if ($nativeCrypto): ?>
<dialog id="funding-crypto-dialog" class="ih-crypto-dialog" aria-label="Crypto deposit">
    <button type="button" class="ih-dialog-close" id="funding-close-crypto" aria-label="Close crypto deposit">×</button>
    <?php $cryptoEmbedded = true; require __DIR__.'/includes/crypto_deposit_view.php'; ?>
</dialog>
<?php endif; ?>
<script src="/assets/funding.js"></script>
<?php layout_foot(); ?>
