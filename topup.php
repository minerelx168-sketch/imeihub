<?php
declare(strict_types=1);
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/credits.php';
require __DIR__ . '/includes/topup_policy.php';

$user      = auth_require();
$balance   = credits_get_balance((int) $user['id'], true);
$cancelled = isset($_GET['cancelled']);
$methods   = require __DIR__ . '/data/payment_methods.php';
$cfg = require __DIR__ . '/includes/config.php';
topup_expire(db(), (int) $user['id']);
$remaining = max(0, TOPUP_DAILY_CENTS - topup_used_cents(db(), (int) $user['id']));
$methods = array_values(array_filter($methods, fn($m) => $m['id'] !== 'local' || topup_local_available($_SERVER, $cfg)));
$groups = [
    'card' => ['Pay by card', ['card'], 'VISA · Mastercard'],
    'wallet' => ['Apple Pay / Google Pay', ['wallet', 'paypal'], 'Apple Pay · Google Pay'],
    'local' => ['Bank / Local (min. USD 1)', ['local'], 'Eligible countries only'],
    'crypto' => ['Pay with crypto', ['crypto', 'binancepay'], 'USDT · USDC'],
];


layout_head('Top up credit · imeihub', 'Add credit to your imeihub wallet via card, PayPal or Binance Pay.');
?>
<link rel="stylesheet" href="/assets/topup-categories.css">
    <section class="topup-shell">
        <div class="container container--narrow">
            <p class="breadcrumbs"><a href="/dashboard.php">Dashboard</a> &rsaquo; Top up</p>

            <h1>Top up credit</h1>
            <p class="dashboard-subtitle">
                Current balance: <strong><?= credits_format_usd($balance) ?></strong>
            </p>

            <?php if ($cancelled): ?>
                <div class="alert alert-warning" style="margin-top:20px;">
                    Checkout was closed. Check your payment status before trying again; closing the page does not confirm cancellation.
                </div>
            <?php endif; ?>

            <div class="topup-allowance"><strong>$<?= number_format($remaining / 100, 2) ?> remaining today</strong><p>$100 daily limit for successful non-crypto credits. Pending, failed and expired attempts do not reduce this amount. Resets at midnight <?= htmlspecialchars($cfg['topup']['timezone'], ENT_QUOTES, 'UTF-8') ?>.</p><p>New payment checkouts expire after 30 minutes.</p></div>
            <form id="topup-form" data-remaining="<?= $remaining ?>" class="topup-form" autocomplete="off">
                <fieldset>
                    <legend>Choose an amount</legend>
                    <div class="topup-presets">
                        <?php foreach ([5, 10, 25, 50, 100] as $preset): ?>
                            <label>
                                <input type="radio" name="amount" value="<?= $preset ?>"<?= $preset === 25 ? ' checked' : '' ?>>
                                <span class="preset-card">
                                    <span class="preset-card-amount">$<?= number_format($preset) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <label class="topup-custom">
                        <span>Or enter a custom amount</span>
                        <input type="number" name="custom" min="1" max="3000" step="0.01" placeholder="e.g. 20">
                    </label>
                </fieldset>

                <fieldset>
                    <legend>Payment method</legend>
                    <p id="topup-error" class="field-error" hidden></p>

                    <div class="pm-list">
                        <?php foreach ($groups as [$groupLabel, $ids, $brands]):
                            $groupMethods = array_values(array_filter($methods, fn($m) => in_array($m['id'], $ids, true) && ($m['enabled'] ?? true)));
                            if (!$groupMethods) continue;
                        ?>
                        <details class="payment-category"><summary><svg aria-hidden="true" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7"><path d="<?= htmlspecialchars($groupMethods[0]['icon'], ENT_QUOTES, 'UTF-8') ?>"/></svg><span><?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?></span><small><?= htmlspecialchars($brands, ENT_QUOTES, 'UTF-8') ?></small></summary>
                        <?php foreach ($groupMethods as $m): ?>
                            <div class="pm-card" data-method="<?= htmlspecialchars((string) $m['id'], ENT_QUOTES, 'UTF-8') ?>" data-fee="<?= (float) $m['fee_pct'] ?>">
                                <span class="pm-card-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="<?= htmlspecialchars((string) $m['icon'], ENT_QUOTES, 'UTF-8') ?>"/>
                                    </svg>
                                </span>
                                <div class="pm-card-body">
                                    <div class="pm-card-title">
                                        <span class="pm-card-name"><?= htmlspecialchars((string) $m['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php foreach ((array) ($m['badges'] ?? []) as $badge): ?>
                                            <span class="pm-badge"><?= htmlspecialchars((string) $badge, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="pm-card-meta">
                                        <span><span class="pm-meta-k">Fee</span><?= (float) $m['fee_pct'] === 0.0 ? 'Free' : number_format((float) $m['fee_pct'], 0) . '%' ?></span>
                                        <span><span class="pm-meta-k">Min</span>$<?= number_format((float) $m['min_usd'], 2) ?></span>
                                        <span><span class="pm-meta-k">Max</span>$<?= number_format((float) $m['max_usd'], 0) ?></span>
                                    </div>
                                </div>
                                <?php
                                    $btnTotal = round(25 * (1 + (float) $m['fee_pct'] / 100), 2);
                                    $route    = isset($m['route']) ? (string) $m['route'] : '';
                                    // Route-based methods (e.g. crypto) skip the amount picker entirely
                                    // because the credit is whatever the user actually sends on-chain.
                                    $btnLabel = $route !== '' ? 'Continue' : 'Pay $' . number_format($btnTotal, 2);
                                ?>
                                <button type="button" class="pm-btn"
                                        data-method="<?= htmlspecialchars((string) $m['id'], ENT_QUOTES, 'UTF-8') ?>"
                                        <?php if ($route !== ''): ?>data-route="<?= htmlspecialchars($route, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>>
                                    <span class="pm-btn-label"><?= htmlspecialchars($btnLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="btn-spinner" aria-hidden="true"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                        </details>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </form>

            <p class="topup-foot">
                Non-crypto payments add a 5% processing fee &mdash; each button shows the
                exact total you'll be charged, and your wallet is credited the amount
                you picked above. Available payment options are confirmed by the payment provider for your device and country. Payments requiring review appear in your order status before any credit is added.
                Need help? <a href="/contact.php">Contact us</a>.
            </p>
        </div>
    </section>

    <script>
    (function () {
        var form    = document.getElementById('topup-form');
        var error   = document.getElementById('topup-error');
        if (!form) return;

        function selectedAmount() {
            var custom = form.elements['custom'].value.trim();
            if (custom) {
                var c = Number(custom);
                if (isFinite(c)) return c;
            }
            var radio = form.querySelector('input[name="amount"]:checked');
            return radio ? Number(radio.value) : 0;
        }

        function fmtUsd(n) {
            return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // Each method's button shows the amount actually billed = credit +
        // its fee%. Card/PayPal add 5%; Binance Pay adds nothing. Methods
        // with a data-route (e.g. crypto) have a fixed "Continue" label
        // because the amount is determined on-chain, not picked here.
        function updateTotals() {
            var amount = selectedAmount();
            form.querySelectorAll('.pm-card').forEach(function (card) {
                var label = card.querySelector('.pm-btn-label');
                var btn   = card.querySelector('.pm-btn');
                if (!label || !btn) return;
                if (btn.hasAttribute('data-route')) {
                    label.textContent = 'Continue';
                    return;
                }
                if (amount && amount >= 1) {
                    var fee = parseFloat(card.getAttribute('data-fee')) || 0;
                    var total = Math.round(amount * (1 + fee / 100) * 100) / 100;
                    label.textContent = 'Pay ' + fmtUsd(total);
                } else {
                    label.textContent = 'Top up';
                }
            });
        }

        form.elements['custom'].addEventListener('input', function () {
            var radio = form.querySelector('input[name="amount"]:checked');
            if (radio && form.elements['custom'].value.trim() !== '') radio.checked = false;
            updateTotals();
        });
        form.querySelectorAll('input[name="amount"]').forEach(function (r) {
            r.addEventListener('change', function () { form.elements['custom'].value = ''; updateTotals(); });
        });
        updateTotals();

        // Idempotency key stays stable for a given (amount, method) so a
        // network retry can't bill twice - but regenerates when the user
        // changes the amount or method, so retrying after editing the amount
        // opens a fresh order at the NEW amount instead of reusing the old one.
        function idempotencyKey(amount, method) {
            var sig = amount + ':' + method;
            var saved;
            try { saved = JSON.parse(sessionStorage.getItem('topup_idem')); } catch (e) { saved = null; }
            if (!saved || saved.sig !== sig || !saved.at || Date.now() - saved.at >= 1800000) {
                saved = {
                    sig: sig, at: Date.now(),
                    key: 'idem-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12),
                };
                sessionStorage.setItem('topup_idem', JSON.stringify(saved));
            }
            return saved.key;
        }

        function showError(msg) {
            error.textContent = msg;
            error.hidden = false;
        }
        function clearError() {
            error.textContent = '';
            error.hidden = true;
        }

        form.querySelectorAll('.pm-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                clearError();
                var method = btn.getAttribute('data-method');

                // Route-based methods (crypto) skip amount + create.php and go
                // straight to a dedicated page that handles its own flow.
                var route = btn.getAttribute('data-route');
                if (route) {
                    window.location.href = route;
                    return;
                }

                var amount = selectedAmount();
                if (!amount || amount < 1 || amount > 3000) {
                    showError('Please choose an amount between $1 and $3,000.');
                    return;
                }

                if (method !== 'binancepay' && Math.round(amount * 100) > Number(form.dataset.remaining)) {
                    showError('This amount exceeds your remaining successful-credit allowance today.'); return;
                }
                form.querySelectorAll('.pm-btn').forEach(function (b) { b.disabled = true; });
                btn.classList.add('loading');

                fetch('/api/topup/create.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Idempotency-Key': idempotencyKey(amount, method),
                    },
                    body: JSON.stringify({ amount: amount, method: method }),
                }).then(function (r) {
                    return r.json().then(function (j) { return { status: r.status, body: j }; });
                }).then(function (resp) {
                    if (!resp.body || !resp.body.ok || !resp.body.url) {
                        if (resp.status === 409) sessionStorage.removeItem('topup_idem');
                        throw new Error((resp.body && resp.body.error) || 'Top-up failed (HTTP ' + resp.status + ').');
                    }
                    window.location.href = resp.body.url;
                }).catch(function (e) {
                    showError(e.message || 'Network error.');
                    form.querySelectorAll('.pm-btn').forEach(function (b) { b.disabled = false; });
                    btn.classList.remove('loading');
                });
            });
        });
    })();
    </script>
<?php layout_foot(); ?>
