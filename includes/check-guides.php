<?php
declare(strict_types=1);

const IH_GUIDE_DATE = '2026-12-14';

function ih_topics(): array
{
    static $topics;
    return $topics ??= require __DIR__ . '/../data/check-questions.php';
}

function ih_catalog(): array
{
    static $catalog;
    return $catalog ??= array_column(require __DIR__ . '/../data/services.php', null, 'slug');
}

function ih_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Existing homepage options without a standalone landing page on imeihub.net.
const IH_CHECKER_OPTIONS = [
    'apple-carrier-lite' => ['APPLE_CARRIER_LITE', 'Apple Carrier (Lite)'],
    'samsung-knox' => ['SAMSUNG_KNOX', 'Samsung Knox Guard / Samsung Lock'],
    'motorola-info' => ['MOTOROLA_INFO', 'Motorola Info'],
];

// Match the reader's question, not every brand mentioned in a troubleshooting guide.
function ih_intent(string $slug): string
{
    // Account recovery, software and location questions cannot be answered by a paid report.
    if (preg_match('~ios-compatibility|backup-status|screen-time|family-location|apple-account-locked|locked-replacement-part|track-lost-phone|stolen-device-protection|change-sim|imei1-imei2|trade-in-kit~', $slug)) {
        return 'free-imei-check';
    }
    if (preg_match('~^(?:samsung|galaxy).*knox-guard~', $slug)) return 'samsung-knox';
    if (str_contains($slug, 'knox-warranty-bit')) return 'free-imei-check';
    if (preg_match('~^(?:samsung|galaxy).*?(?:warranty|carrier|refurbished|imei-number|box-match)~', $slug)) return 'samsung-info';
    $matches = [
        'apple-carrier-lite' => 'carrier-unlocked-before-activation|original-carrier|reseller-flex|purchase-country|find-carrier|carrier-lock-vs-activation',
        'apple-mdm' => 'mdm|remote-management',
        'apple-icloud' => 'lost-mode|clean-lost',
        'blacklist' => 'blacklist|stolen|lost-phone|imei-block|blocked-imei',
        'apple-sim-lock' => '^(?:iphone|gsma-.*iphone).*(?:carrier-lock|sim-lock|unlock)',
        'apple-icloud-status' => 'icloud|find-my|activation-lock|apple-id',
        'huawei-info' => 'huawei',
        'pixel-info' => 'google-pixel',
        'xiaomi-status' => 'xiaomi|redmi|mi-account',
        'apple-warranty' => '(?:apple|iphone).*(?:warranty|coverage|applecare|purchase-date)',
        'apple-full-gsx' => 'replacement-flag|express-replacement|gsx',
        'apple-basic' => 'used-iphone|iphone.*(?:refurbished|trade-in|model-number|serial-number-vs-imei)',
    ];
    foreach ($matches as $target => $pattern) {
        if (preg_match('~' . $pattern . '~', $slug)) return $target;
    }
    return 'free-imei-check';
}

function ih_related_articles(string $slug): array
{
    $articles = require __DIR__ . '/../data/articles.php';
    $matches = array_filter($articles, static fn($a) => ih_intent($a['slug']) === $slug);
    return array_slice(array_values($matches), 0, 5);
}

function ih_link(string $slug, ?string $label = null): string
{
    if (isset(IH_CHECKER_OPTIONS[$slug])) {
        [$code, $name] = IH_CHECKER_OPTIONS[$slug];
        $url = '/?check=' . rawurlencode($code) . '#checker';
    } else {
        $s = ih_catalog()[$slug] ?? null;
        if (!$s) return '';
        $code = $s['code'];
        $name = match ($code) {
            'SAMSUNG_INFO' => 'Samsung Info',
            'BLACKLIST_FULL' => 'WorldWide Blacklist (Full)',
            default => html_entity_decode(strip_tags($s['name']), ENT_QUOTES, 'UTF-8'),
        };
        $url = '/service.php?slug=' . rawurlencode($slug);
    }
    return '<a class="ih-choice" data-service-code="' . ih_escape($code) . '" href="' . ih_escape($url) . '">'
        . ih_escape($label ?? $name) . ' <span aria-hidden="true">→</span></a>';
}

function ih_head(): string
{
    return '<link rel="stylesheet" href="/assets/css/check-guides.css?v=1">'
        . '<script defer src="/assets/js/check-guides.js?v=2"></script>';
}

function ih_article_tool(string $target): void
{
    $paid = $target !== 'free-imei-check';
    ?>
    <section class="ih-guide" aria-labelledby="ih-title">
        <h2 id="ih-title"><?= $paid ? 'Check the IMEI' : 'Check the IMEI for free' ?></h2>
        <p>Free lookup shows the model only. Lock and blacklist reports are separate.</p>
        <form id="imei-form" class="lookup-form ih-form" action="/service.php?slug=free-imei-check" method="post"
              autocomplete="off" novalidate data-code="IMEI_BASIC" data-paid="0" data-service-name="Free IMEI check">
            <input id="imei" aria-label="15-digit IMEI" inputmode="numeric" type="text" maxlength="32" placeholder="15-digit IMEI" required>
            <button id="submit-btn" type="submit"><span class="btn-label">Check free</span><span class="btn-spinner" aria-hidden="true"></span></button>
        </form>
        <div id="result" class="result" hidden aria-live="polite"></div>
        <?php if ($paid): ?>
            <div class="ih-options">
                <?= ih_link($target) ?>
                <?php if ($target === 'samsung-info') echo ih_link('samsung-knox'); ?>
            </div>
            <small>Paid report. Review the price on the next page before ordering.</small>
        <?php else: ih_next_checks($target); ?>
        <?php endif; ?>
    </section>
    <?php
}

function ih_next_checks(string $slug): void
{
    $targets = ih_topics()[$slug][4]; ?>
    <aside class="ih-next" hidden aria-label="Other checks">
        <strong>What else do you need to verify?</strong>
        <div class="ih-options"><?php foreach ($targets as $target) echo ih_link($target); ?></div>
        <small>Opening a report page does not use credit.</small>
    </aside>
    <?php
}
