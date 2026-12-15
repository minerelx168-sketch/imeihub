<?php
declare(strict_types=1);
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/icons.php';
$services = require __DIR__ . '/data/services.php';

layout_head(
    'IMEI lookup services · imeihub',
    'All IMEI lookup services — free phone info check, blacklist, carrier, iCloud activation lock, warranty status and more.',
    '<meta name="keywords" content="IMEI lookup services, IMEI check, blacklist check, iCloud check, carrier check, warranty check, phone verification, IMEI info">' .
    '<link rel="stylesheet" href="/assets/css/directory.css?v=' . filemtime(__DIR__ . '/assets/css/directory.css') . '">' .
    '<script defer src="/assets/js/directory.js?v=' . filemtime(__DIR__ . '/assets/js/directory.js') . '"></script>'
);
?>
<section class="directory">
    <div class="container">
        <header class="dir-hero">
            <svg viewBox="0 0 200 150" aria-hidden="true" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">
                <g stroke="#c7d2fe" opacity=".22">
                    <circle cx="98" cy="75" r="70"/><circle cx="98" cy="75" r="91"/>
                </g>
                <g transform="rotate(12 110 72)">
                    <rect x="72" y="11" width="74" height="124" rx="13" fill="#262462" stroke="#e0e7ff"/>
                    <rect x="78" y="17" width="62" height="112" rx="9" fill="#5756db"/>
                    <path d="M100 23h18m-19 99h20" stroke="#c7d2fe" stroke-width="4"/>
                </g><path d="M77 42l34 13v22q0 24-34 40-34-16-34-40V55z" fill="#171d58" stroke="#88f2fa" stroke-width="3"/>
                <path d="M61 77l11 11 22-25" stroke="#78f7dc" stroke-width="6"/>
                <path d="M28 29h12m-6-6v12m106 75h14m-7-7v14" stroke="#99f6ff" stroke-width="3"/>
            </svg>
            <h1>IMEI lookup services</h1>
            <p>Find a check for your device, carrier or lock status.</p>
        </header>
        <div class="dir-tools" hidden>
            <label class="dir-search">
                <?= icon('search', 21) ?>
                <input type="search" aria-label="Search services" placeholder="Search services">
            </label>
            <div class="dir-filters" role="group" aria-label="Filter by service type">
                    <button type="button" data-filter="all" aria-pressed="true">All</button>
                    <button type="button" data-filter="free" aria-pressed="false">Free</button>
                    <button type="button" data-filter="premium" aria-pressed="false">Premium</button>
                </div>
        </div>
        <div class="dir-count" role="status" data-unit="service"><?= count($services) ?> services</div>
        <div class="dir-grid dir-services">
            <?php foreach ($services as $s): ?>
                <a class="dir-card" href="/service.php?slug=<?= urlencode($s['slug']) ?>" data-type="<?= $s['free'] ? 'free' : 'premium' ?>">
                    <div class="dir-row">
                        <span class="dir-icon"><?= icon((string) $s['icon'], 23) ?></span>
                        <span class="dir-tier"><?= $s['free'] ? 'Free' : 'Premium' ?></span>
                    </div>
                    <h2><?= htmlspecialchars((string) $s['name'], ENT_QUOTES, 'UTF-8', false) ?></h2>
                    <p><?= htmlspecialchars($s['tagline'], ENT_QUOTES, 'UTF-8') ?></p>
                    <span class="dir-action">Run check <?= icon('arrow-right', 17) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="dir-empty" hidden>
            No matches found. <button type="button">Clear filters</button>
        </div>
    </div>
</section>
<?php layout_foot(); ?>
