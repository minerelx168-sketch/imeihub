<?php
declare(strict_types=1);
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/credits.php';

$user      = auth_require();
$balance   = credits_get_balance((int) $user['id'], true);
$cancelled = isset($_GET['cancelled']);
$methods   = require __DIR__ . '/data/payment_methods.php';

layout_head(
    'Top up credit · imeihub',
    'Add credit to your imeihub wallet and review payment fees.',
    '<link rel="stylesheet" href="/assets/css/topup.css?v=' . filemtime(__DIR__ . '/assets/css/topup.css') . '">'
);
?>
    <section class="topup-shell wallet">
        <div class="container">
            <a class="wallet-back" href="/dashboard.php"><?= icon('arrow-right', 16) ?> Dashboard</a>
            <h1>Top up your wallet</h1>

            <?php if ($cancelled): ?>
                <div class="alert alert-warning" role="status">
                    Top-up cancelled. No charge was made &mdash; pick another method or try again.
                </div>
            <?php endif; ?>

            <form id="topup-form" class="topup-form" autocomplete="off">
                <div class="wallet-credit">
                    <div class="wallet-balance">
                        <svg viewBox="0 0 160 120" fill="none" aria-hidden="true" stroke-linejoin="round" stroke-linecap="round">
                            <g stroke="#c7d2fe" opacity=".22">
                                <circle cx="83" cy="60" r="54"/><circle cx="83" cy="60" r="70"/>
                            </g>
                            <g transform="rotate(-9 80 60)" stroke-width="2">
                                <rect x="37" y="35" width="88" height="59" rx="10" fill="#181953" stroke="#c7d2fe"/>
                                <g transform="rotate(-12 80 60)">
                                    <rect x="46" y="23" width="70" height="45" rx="6" fill="#69e9ee" stroke="#ceffff"/>
                                    <path d="M47 34h68" stroke="#18558b" stroke-width="7"/>
                                </g>
                                <rect x="37" y="45" width="90" height="53" rx="10" fill="#544bdb" stroke="#e0e7ff"/>
                                <path d="M49 57h33" stroke="#aaa6ff" stroke-dasharray="3 4"/>
                                <rect x="98" y="61" width="34" height="21" rx="7" stroke="#c7d2fe" fill="#232360"/>
                                <circle cx="109" cy="71.5" r="4" fill="#76f6e3"/>
                            </g>
                            <path d="M22 29h10m-5-5v10m96 62h12m-6-6v12" stroke="#99f6ff" stroke-width="2"/>
                        </svg>
                        <span>Current balance</span>
                        <strong><?= credits_format_usd($balance) ?></strong>
                    </div>
                    <fieldset>
                        <legend><span aria-hidden="true">1</span> Choose an amount</legend>
                        <div class="topup-presets">
                            <?php foreach ([5, 10, 25, 50, 100, 250] as $preset): ?>
                                <label>
                                    <input type="radio" name="amount" value="<?= $preset ?>"<?= $preset === 25 ? ' checked' : '' ?>>
                                    <span class="preset-card">
                                        <span class="preset-card-amount">$<?= number_format($preset) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <label class="topup-custom">
                            <span>Custom amount</span>
                            <span class="wallet-input">
                                <span aria-hidden="true">$</span>
                                <input type="number" name="custom" min="1" max="3000" step="1" inputmode="numeric" placeholder="Enter amount" aria-describedby="wallet-hint">
                                <span>USD</span>
                            </span>
                        </label>
                        <p id="wallet-hint">Enter a whole dollar amount. Limits vary by method.</p>
                        <div class="wallet-summary">Credit to add <output id="wallet-amount" aria-live="polite"></output></div>
                    </fieldset>
                </div>

                <fieldset class="wallet-methods">
                    <legend><span aria-hidden="true">2</span> Payment method</legend>
                    <p class="wallet-help">Pay buttons include the processing fee.</p>
                    <p id="topup-error" class="field-error" role="alert" hidden></p>

                    <div class="pm-list">
                        <?php foreach ($methods as $m): if (!($m['enabled'] ?? true)) continue; ?>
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
                                    <?php if (!empty($m['route'])): ?>
                                        <div class="wallet-route">The amount above does not apply.</div>
                                    <?php endif; ?>
                                    <div class="pm-card-meta">
                                        <span><span class="pm-meta-k">Fee</span><?= (float) $m['fee_pct'] === 0.0 ? 'Free' : (float) $m['fee_pct'] . '%' ?></span>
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
                                    <?= icon('arrow-right', 16) ?>
                                    <span class="btn-spinner" aria-hidden="true"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </form>

            <p class="topup-foot">
                Need help with a top-up? <a href="/contact.php">Contact support</a>.
            </p>
        </div>
    </section>

    <script>
    (function () {
        var form    = document.getElementById('topup-form');
        var error   = document.getElementById('topup-error');
        if (!form) return;

        function selectedAmount() {
            var field = form.elements['custom'];
            if (!field.validity.valid) return 0;
            var custom = field.value.trim();
            if (custom) {
                var c = Number(custom);
                if (isFinite(c)) return c;
            }
            var radio = form.querySelector('input[name="amount"]:checked');
            return radio ? parseInt(radio.value, 10) : 0;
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
            document.getElementById('wallet-amount').textContent = amount ? fmtUsd(amount) : '—';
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
            clearError();
            var radio = form.querySelector('input[name="amount"]:checked');
            if (radio) radio.checked = false;
            updateTotals();
        });
        form.querySelectorAll('input[name="amount"]').forEach(function (r) {
            r.addEventListener('change', function () {
                form.elements['custom'].value = '';
                clearError();
                updateTotals();
            });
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
            if (!saved || saved.sig !== sig) {
                saved = {
                    sig: sig,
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
                    showError('Choose a whole dollar amount between $1 and $3,000.');
                    return;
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
                        throw new Error((resp.body && resp.body.error) || 'Top-up failed (HTTP ' + resp.status + ').');
                    }
                    sessionStorage.removeItem('topup_idem');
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
