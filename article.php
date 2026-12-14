<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/check-guides.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/markdown.php';

$articles = require __DIR__ . '/data/articles.php';
$slug = isset($_GET['slug']) ? preg_replace('/[^a-z0-9-]+/i', '', (string) $_GET['slug']) : '';

$article = null;
foreach ($articles as $a) {
    if ($a['slug'] === $slug) { $article = $a; break; }
}

if (!$article) {
    http_response_code(404);
    layout_head('Article not found · imeihub');
    ?>
    <section class="page-hero">
        <div class="container">
            <h1>Article not found</h1>
            <p class="lede">
                <a href="/articles.php">Browse all articles &rarr;</a>
            </p>
        </div>
    </section>
    <?php
    layout_foot();
    return;
}

// Build canonical URL
$canonicalUrl = 'https://imeihub.net/article/' . urlencode($article['slug']);

$target = ih_intent($article['slug']);
$tool = ih_catalog()[$target];
$toolUrl = 'https://imeihub.net' . ih_url($target);
$modified = max($article['date'], IH_GUIDE_DATE);
[$question, $answer, $followUp, $boundary] = ih_topics()[$target];

// AI Content Negotiation: serve clean Markdown when AI agents request Accept: text/markdown
header('Vary: Accept', false);
$acceptHeader = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
if (stripos($acceptHeader, 'text/markdown') !== false) {
    header('Content-Type: text/markdown; charset=utf-8');

    echo "---\n";
    echo 'title: "' . str_replace('"', '\"', (string) $article['title']) . "\"\n";
    echo 'description: "' . str_replace('"', '\"', (string) $article['excerpt']) . "\"\n";
    echo 'date: ' . $article['date'] . "\n";
    echo 'modified: ' . $modified . "\n";
    echo 'canonical: ' . $canonicalUrl . "\n";
    echo "publisher: imeihub (https://imeihub.net)\n";
    echo "---\n\n";
    echo '# ' . $article['title'] . "\n\n";
    echo 'Related check: [' . html_entity_decode(strip_tags($tool['name']), ENT_QUOTES, 'UTF-8') . '](' . $toolUrl . ")\n\n";
    echo trim((string) $article['body']) . "\n\n## " . $question . "\n" . $answer . "\n\n## " . $followUp . "\n" . $boundary . "\n";
    return;
}

if (!headers_sent()) {

}

// Build extra head tags: canonical + Open Graph + Twitter + JSON-LD
$siteUrl  = 'https://imeihub.net';
$ogImage  = $siteUrl . '/assets/img/og-image.png';
$titleEsc = htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8');
$descEsc  = htmlspecialchars($article['excerpt'], ENT_QUOTES, 'UTF-8');
$dateEsc  = htmlspecialchars($article['date'], ENT_QUOTES, 'UTF-8');

// Standard article FAQs rendered in both visible HTML and FAQPage JSON-LD
$articleFaqs = [
    ['q' => $question, 'a' => $answer],
    ['q' => $followUp, 'a' => $boundary],
];

$extraHead = <<<HTML
<link rel="canonical" href="{$canonicalUrl}">
<meta property="og:type" content="article">
<meta property="og:title" content="{$titleEsc}">
<meta property="og:description" content="{$descEsc}">
<meta property="og:url" content="{$canonicalUrl}">
<meta property="og:site_name" content="imeihub">
<meta property="og:image" content="{$ogImage}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="article:modified_time" content="{$modified}">
<meta property="article:published_time" content="{$dateEsc}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{$titleEsc}">
<meta name="twitter:description" content="{$descEsc}">
<meta name="twitter:image" content="{$ogImage}">
HTML;

// JSON-LD Structured Data (@graph: Organization + WebSite + BreadcrumbList + Article + FAQPage)
$jsonLd = json_encode([
    '@context' => 'https://schema.org',
    '@graph'   => array_merge(
        layout_entity_nodes($siteUrl),
        [
            [
                '@type'           => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteUrl . '/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Articles', 'item' => $siteUrl . '/articles.php'],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $article['title'], 'item' => $canonicalUrl],
                ],
            ],
            [
                '@type'            => 'Article',
                'headline'         => $article['title'],
                'description'      => $article['excerpt'],
                'datePublished'    => $article['date'],
                'dateModified'     => $modified,
                'mentions'         => ['@type' => 'Service', '@id' => $toolUrl . '#service', 'url' => $toolUrl, 'name' => html_entity_decode(strip_tags($tool['name']), ENT_QUOTES, 'UTF-8')],
                'inLanguage'       => 'en',
                'image'            => [
                    '@type'  => 'ImageObject',
                    'url'    => $ogImage,
                    'width'  => 1200,
                    'height' => 630,
                ],
                'author'           => [
                    '@type' => 'Organization',
                    'name'  => 'imeihub Editorial Team',
                    'url'   => $siteUrl . '/about.php',
                ],
                'publisher'        => ['@id' => $siteUrl . '/#organization'],
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id'   => $canonicalUrl,
                ],
            ],
            [
                '@type'      => 'FAQPage',
                'mainEntity' => array_map(
                    static fn(array $item): array => [
                        '@type'          => 'Question',
                        'name'           => $item['q'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
                    ],
                    $articleFaqs
                ),
            ],
        ]
    ),
], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$extraHead .= ih_head() . "\n<script type=\"application/ld+json\">{$jsonLd}</script>";

layout_head(
    $article['meta_title'] ?? ($article['title'] . ' · imeihub'),
    $article['excerpt'],
    $extraHead
);
?>
    <article class="article-page">
        <header class="page-hero">
            <div class="container">
                <p class="breadcrumbs">
                    <a href="/">Home</a> &rsaquo;
                    <a href="/articles.php">Articles</a> &rsaquo;
                    <?= htmlspecialchars($article['tag'], ENT_QUOTES, 'UTF-8') ?>
                </p>
                <h1><?= htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="lede"><?= htmlspecialchars($article['excerpt'], ENT_QUOTES, 'UTF-8') ?></p>
                <p class="article-date">
                    By <a href="/about.php" rel="author">imeihub Editorial Team</a>
                    &middot; Published <time datetime="<?= $dateEsc ?>"><?= $dateEsc ?></time>
                    <?php if ($modified !== $article['date']): ?> · Updated <time datetime="<?= ih_escape($modified) ?>"><?= ih_escape($modified) ?></time><?php endif; ?>
                </p>
            </div>
        </header>

        <section class="article-body">
            <div class="container container--prose">
                <?php ih_article_tool($target); ?>
                <?= md_render((string) $article['body']) ?>

                <hr>
                <p class="article-cta">
                    <?= ih_link($target) ?>
                    &middot; <a href="/widget">Embed free widget</a>
                </p>
            </div>
        </section>

        <section class="faq" id="faq">
            <div class="container container--prose">
                <h2>Frequently asked questions</h2>
                <?php foreach ($articleFaqs as $faq): ?>
                <details>
                    <summary><?= htmlspecialchars($faq['q'], ENT_QUOTES, 'UTF-8') ?></summary>
                    <p><?= htmlspecialchars($faq['a'], ENT_QUOTES, 'UTF-8') ?></p>
                </details>
                <?php endforeach; ?>
            </div>
        </section>
    </article>
<?php layout_foot(); ?>
