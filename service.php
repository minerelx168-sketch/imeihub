<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/check-guides.php';
require __DIR__ . '/includes/layout.php';
$services = require __DIR__ . '/data/services.php';

$slug = isset($_GET['slug']) ? preg_replace('/[^a-z0-9-]+/i', '', (string) $_GET['slug']) : '';
$service = null;
foreach ($services as $s) {
    if ($s['slug'] === $slug) { $service = $s; break; }
}

if (!$service) {
    http_response_code(404);
    layout_head('Service not found · imeihub');
    ?>
    <section class="page-hero">
        <div class="container">
            <h1>Service not found</h1>
            <p class="lede">
                The service <code><?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?></code>
                does not exist. <a href="/services.php">See all services &rarr;</a>
            </p>
        </div>
    </section>
    <?php
    layout_foot();
    return;
}

require_once __DIR__ . '/includes/icons.php';
$name      = $service['name'];
$plainName = strip_tags(html_entity_decode($name, ENT_QUOTES, 'UTF-8'));
$siteUrl   = 'https://imeihub.net';
$pageUrl   = $siteUrl . '/service.php?slug=' . urlencode($slug);
$ogImage   = $siteUrl . '/assets/img/og-image.png';
$dateMod   = IH_GUIDE_DATE;
[$question, $answer, $followUp, $boundary, $otherChecks] = ih_topics()[$slug];
$related = ih_related_articles($slug);

// Canonical fallback prices (USD) matching index.php / sql/seed.sql
$fallbackPrices = [
    'IMEI_BASIC'          => '0.00',
    'APPLE_BASIC'         => '0.10',
    'APPLE_ICLOUD_CLEAN'  => '0.03',
    'APPLE_ICLOUD_STATUS' => '0.01',
    'APPLE_WARRANTY'      => '0.04',
    'APPLE_CARRIER_LITE'  => '0.08',
    'APPLE_SIM_LOCK'      => '0.05',
    'APPLE_MDM'           => '0.35',
    'APPLE_FULL_GSX'      => '2.30',
    'BLACKLIST_FULL'      => '0.10',
    'BLACKLIST_SIMPLE'    => '0.05',
    'SAMSUNG_INFO'        => '0.10',
    'SAMSUNG_KNOX'        => '0.20',
    'HUAWEI_INFO'         => '0.08',
    'XIAOMI_STATUS'       => '0.10',
    'PIXEL_INFO'          => '0.20',
];
$priceUsd = $fallbackPrices[$service['code']] ?? ($service['free'] ? '0.00' : '0.10');
require_once __DIR__ . '/includes/db.php';
$available = true;
try {
    $query = db()->prepare('SELECT cost, active FROM service_prices WHERE code = ?');
    $query->execute([$service['code']]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    $available = $row && (int)$row['active'] === 1;
    if ($available) $priceUsd = (string)$row['cost'];
} catch (Throwable $e) {
    // Static exports have no database. The use endpoint always enforces the live price.
}
$priceDisplay = ((float) $priceUsd === 0.0) ? 'Free ($0.00)' : '$' . number_format((float) $priceUsd, 2) . ' USD';

// Extract returned fields from data/service_result_fields.php for the Sample Report table
$fieldMap   = require __DIR__ . '/data/service_result_fields.php';
$rawFields  = $fieldMap[$service['code']] ?? [];
$fieldNames = [];
foreach ($rawFields as $f) {
    $fieldNames[] = is_array($f) ? (string) $f[0] : (string) $f;
}
if (!$fieldNames && $service['code'] === 'IMEI_BASIC') {
    $fieldNames = ['Brand / Manufacturer', 'Model Name', 'TAC (8-digit Type Allocation Code)', 'Luhn Checksum Validation', 'Basic Hardware Specifications'];
}

$serviceFaqs = [
    ['q' => $question, 'a' => $answer],
    ['q' => $followUp, 'a' => $boundary],
    [
        'q' => 'How much does the ' . $plainName . ' cost?',
        'a' => $service['free']
            ? 'The ' . $plainName . ' is 100% free ($0.00) with no account or credit card required.'
            : 'The ' . $plainName . ' costs ' . $priceDisplay . ' per lookup from your prepaid imeihub Credit Wallet, with no subscription required. If an upstream provider fails to return data, your credit is automatically refunded.',
    ],
    [
        'q' => 'How long does the ' . $plainName . ' take?',
        'a' => 'Results are delivered directly on the same page—typically in under a second for free TAC lookups and a few seconds for live carrier or manufacturer reports.',
    ],
    [
        'q' => 'Is running a ' . $plainName . ' safe?',
        'a' => 'Yes. An IMEI check only reads hardware/TAC allocation and registry status. It cannot access personal files, photos, passwords, or accounts.',
    ],
];

$jsonLdGraph = [
    '@context' => 'https://schema.org',
    '@graph'   => array_merge(
        layout_entity_nodes($siteUrl),
        [
            [
                '@type'           => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteUrl . '/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Services', 'item' => $siteUrl . '/services.php'],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $plainName, 'item' => $pageUrl],
                ],
            ],
            [
                '@type'       => 'Service',
                '@id'         => $pageUrl . '#service',
                'name'        => $plainName,
                'description' => strip_tags((string) $service['description']),
                'url'         => $pageUrl,
                'serviceType' => 'IMEI Verification & Mobile Device Lookup',
                'provider'    => ['@id' => $siteUrl . '/#organization'],
                'offers'      => [
                    '@type'         => 'Offer',
                    'price'         => number_format((float) $priceUsd, 2, '.', ''),
                    'priceCurrency' => 'USD',
                    'availability'  => $available ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    'url'           => $pageUrl,
                ],
            ],
            [
                '@type'         => 'WebPage',
                '@id'           => $pageUrl . '#page',
                'mainEntity'    => ['@id' => $pageUrl . '#service'],
                'relatedLink'   => array_map(static fn($a) => $siteUrl . '/article/' . $a['slug'], $related),
                'url'           => $pageUrl,
                'name'          => $plainName . ' · imeihub',
                'description'   => strip_tags((string) $service['tagline']),
                'isPartOf'      => ['@id' => $siteUrl . '/#website'],
                'datePublished' => $slug === 'apple-carrier-lite' ? IH_GUIDE_DATE : '2024-06-01',
                'dateModified'  => $dateMod,
                'author'        => ['@id' => $siteUrl . '/#organization'],
                'publisher'     => ['@id' => $siteUrl . '/#organization'],
            ],
            [
                '@type'      => 'FAQPage',
                'about'      => ['@id' => $pageUrl . '#service'],
                'mainEntity' => array_map(
                    static fn(array $item): array => [
                        '@type'          => 'Question',
                        'name'           => $item['q'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
                    ],
                    $serviceFaqs
                ),
            ],
        ]
    ),
];

$seoKeywords = implode(', ', array_filter([
    $plainName,
    'IMEI check',
    'IMEI lookup',
    $slug,
    str_replace('-', ' ', $slug),
    'phone check',
    'device info',
]));
$pageTitle = $plainName . ' · imeihub';
$pageDesc  = $question . ' ' . $answer;

layout_head(
    $pageTitle,
    $pageDesc,
    ih_head() . '<link rel="canonical" href="' . ih_escape($pageUrl) . '">' .
    '<meta name="keywords" content="' . htmlspecialchars($seoKeywords, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta property="og:title" content="' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta property="og:description" content="' . htmlspecialchars($pageDesc, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta property="og:type" content="website">' . "\n"
    . '<meta property="og:url" content="' . htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta property="og:site_name" content="imeihub">' . "\n"
    . '<meta property="og:image" content="' . $ogImage . '">' . "\n"
    . '<meta name="twitter:card" content="summary_large_image">' . "\n"
    . '<meta name="twitter:title" content="' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta name="twitter:description" content="' . htmlspecialchars($pageDesc, ENT_QUOTES, 'UTF-8') . '">' . "\n"
    . '<meta name="twitter:image" content="' . $ogImage . '">' . "\n"
    . '<script type="application/ld+json">' . "\n"
    . json_encode($jsonLdGraph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    . "\n</script>"
);
?>
    <section class="page-hero">
        <div class="container">
            <p class="breadcrumbs">
                <a href="/">Home</a> &rsaquo;
                <a href="/services.php">Services</a> &rsaquo;
                <?= htmlspecialchars($plainName, ENT_QUOTES, 'UTF-8') ?>
            </p>
            <div class="service-headline">
                <span class="service-headline-icon"><?= icon((string) $service['icon'], 28) ?></span>
                <h1>
                    <?= $name ?>
                    <?php if ($service['free']): ?>
                        <span class="pill pill-free">Free</span>
                    <?php else: ?>
                        <span class="pill pill-paid"><?= htmlspecialchars($priceDisplay, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </h1>
            </div>
            <p class="lede"><strong><?= ih_escape($question) ?></strong> <?= ih_escape($answer) ?></p>
            <?php if ($available): ?>

            <form id="imei-form" method="post" data-service-name="<?= ih_escape($plainName) ?>" class="lookup-form lookup-form--hero" autocomplete="off" novalidate
                  toolname="run_imei_service"
                  tooldescription="Run the <?= htmlspecialchars($plainName, ENT_QUOTES, 'UTF-8') ?> verification for a 15-digit IMEI."
                  data-code="<?= htmlspecialchars((string) $service['code'], ENT_QUOTES, 'UTF-8') ?>"
                  data-paid="<?= $service['free'] ? '0' : '1' ?>">
                <label for="imei" class="sr-only">IMEI number</label>
                <?php $prefillImei = isset($_GET['imei']) ? preg_replace('/[^0-9A-Za-z]/', '', (string) $_GET['imei']) : ''; ?>
                <input
                    id="imei"
                    name="imei"
                    type="text"
                    inputmode="numeric"
                    pattern="\d*"
                    maxlength="32"
                    value="<?= htmlspecialchars($prefillImei, ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Enter 15-digit IMEI"
                    aria-label="15-digit IMEI"
                    required>
                <button type="submit" id="submit-btn">
                    <span class="btn-label"><?= $service['free'] ? 'Check' : 'Run paid check' ?></span>
                    <span class="btn-spinner" aria-hidden="true"></span>
                </button>
            </form>

            <div id="result" class="result" hidden aria-live="polite"></div>
            <?php ih_next_checks($slug); ?>
            <?php else: ?>
                <p>Currently unavailable. <a href="/services.php">See other checks</a></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="service-body">
        <div class="container">
            <h2>About this check</h2>
            <p><?= htmlspecialchars($service['description'], ENT_QUOTES, 'UTF-8') ?></p>

            <?php if ($fieldNames): ?>
            <h2>What this report returns</h2>
            <p>Fields included when available from the registry (price per check: <strong><?= htmlspecialchars($priceDisplay, ENT_QUOTES, 'UTF-8') ?></strong>):</p>
            <div class="geo-table-wrap" style="margin:16px 0 28px">
                <table class="geo-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Report Field</th>
                            <th>Included</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fieldNames as $idx => $fname): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td class="geo-col-highlight"><?= htmlspecialchars($fname, ENT_QUOTES, 'UTF-8') ?></td>
                            <td>Yes (when returned by registry)</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <nav class="ih-reading" aria-label="Related checks and guides">
                <h2>Which check do I need?</h2>
                <p><?= ih_escape($boundary) ?></p>
                <div class="ih-options"><?php foreach ($otherChecks as $target) echo ih_link($target); ?></div>
                <ul><?php foreach ($related as $guide): ?>
                    <li><a href="/article/<?= ih_escape($guide['slug']) ?>"><?= ih_escape($guide['title']) ?></a></li>
                <?php endforeach; ?></ul>
            </nav>
            <h3>How to find your IMEI</h3>
            <ul>
                <li>Dial <code>*#06#</code> on the phone &mdash; the 15-digit IMEI shows up immediately.</li>
                <li>Or open <em>Settings &rarr; About phone &rarr; IMEI</em>.</li>
                <li>Or check the printed label inside the SIM tray / on the original retail box.</li>
            </ul>

            <div class="geo-citations" style="margin-top:24px">
                <strong>Standards &amp; authoritative references:</strong>
                IMEI numbers are validated against <a href="https://www.iso.org/standard/70484.html" target="_blank" rel="noopener noreferrer">ISO/IEC 7812-1 (Luhn checksum)</a> and decoded using the <a href="https://www.gsma.com/solutions-and-impact/technologies/device-services/imei-database/" target="_blank" rel="noopener noreferrer">GSMA TAC database</a>.
                For Apple devices, see <a href="https://support.apple.com/en-us/108794" target="_blank" rel="noopener noreferrer">Apple Activation Lock Support</a> and <a href="https://checkcoverage.apple.com/" target="_blank" rel="noopener noreferrer">Apple Check Coverage</a>.
                <?php if (!$service['free']): ?>
                Paid checks are covered by our <a href="/refund-policy">Automatic Refund Guarantee</a>.
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="faq" id="faq">
        <div class="container">
            <h2>Frequently asked questions</h2>
            <?php foreach ($serviceFaqs as $faq): ?>
            <details>
                <summary><?= htmlspecialchars($faq['q'], ENT_QUOTES, 'UTF-8') ?></summary>
                <p><?= htmlspecialchars($faq['a'], ENT_QUOTES, 'UTF-8') ?></p>
            </details>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="page-meta-bar" aria-label="Page authorship and update information">
        <div class="container page-meta-bar-inner">
            <span>
                Maintained by <a href="/about.php" rel="author">imeihub Editorial Team</a>
                &middot; Support: <a href="mailto:support@imeihub.net">support@imeihub.net</a>
            </span>
            <span>
                Last updated: <time datetime="<?= $dateMod ?>"><?= ih_escape($dateMod) ?></time>
            </span>
        </div>
    </section>
<?php layout_foot(); ?>
