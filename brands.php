<?php
declare(strict_types=1);
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/icons.php';
$brands = require __DIR__ . '/data/brands.php';

layout_head(
    'Phone brands · imeihub',
    'Browse mobile phone brands. Pick a brand to see common models and their IMEI/TAC info.',
    '<meta name="keywords" content="phone brands, IMEI check by brand, Apple IMEI, Samsung IMEI, Huawei IMEI, Xiaomi IMEI, phone models, TAC lookup">' .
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
                </g><g transform="rotate(-12 76 82)">
                    <rect x="43" y="33" width="63" height="105" rx="12" fill="#171e5b" stroke="#a5f3fc"/>
                    <rect x="49" y="39" width="51" height="93" rx="8" fill="#3178c2"/>
                    <path d="M55 105l38-46m-30 58 31-37" stroke="#88f2fa" stroke-width="4"/>
                    <circle cx="74" cy="46" r="2" fill="#fff"/>
                </g>
                <path d="M28 29h12m-6-6v12m106 75h14m-7-7v14" stroke="#99f6ff" stroke-width="3"/>
            </svg>
            <h1>Mobile phone brands</h1>
            <p>Choose a brand to explore models or <a href="/">check an IMEI</a>.</p>
        </header>
        <div class="dir-tools" hidden>
            <label class="dir-search">
                <?= icon('search', 21) ?>
                <input type="search" aria-label="Search by brand or model" placeholder="Search by brand or model">
            </label>

        </div>
        <div class="dir-count" role="status" data-unit="brand"><?= count($brands) ?> brands</div>
        <div class="dir-grid dir-brands">
            <?php foreach ($brands as $b): ?>
                <a class="dir-card" href="/brand.php?slug=<?= urlencode($b['slug']) ?>"
                   data-models="<?= htmlspecialchars(implode(' ', $b['models']), ENT_QUOTES, 'UTF-8') ?>">
                    <span class="dir-icon" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($b['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                    <div>
                        <h2><?= htmlspecialchars($b['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <p><?= count($b['models']) ?> models</p>
                    </div>
                    <?= icon('arrow-right', 19) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="dir-empty" hidden>
            No matches found. <button type="button">Clear filters</button>
        </div>
    </div>
</section>
<?php layout_foot(); ?>
