<?php
declare(strict_types=1);
if (isset($_SERVER['REQUEST_METHOD'])) exit;
chdir(dirname(__DIR__));
require 'includes/check-guides.php';
function verify(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
}
$catalog = ih_catalog();
$topics = ih_topics();
verify(ih_intent('icloud-imei-check-backup-status') === 'free-imei-check', 'Backup intent');
verify(ih_intent('iphone-imei-check-mdm-remote-management') === 'apple-mdm', 'MDM intent');
verify(ih_intent('iphone-imei-check-original-carrier') === 'apple-carrier-lite', 'Carrier intent');
$urls = ['/'];
$pages = json_decode(file_get_contents('ai/service.json'),true,512,JSON_THROW_ON_ERROR)['landing_pages'];
$docs = array_map('file_get_contents', ['llms.txt','llms-full.txt']);
verify(count($catalog) === count(require 'data/services.php'), 'Duplicate service');
verify(count($topics) === count($catalog), 'Missing question');
foreach ($catalog as $slug => $service) {
    verify(isset($topics[$slug]) && count($topics[$slug])===5, $slug);
    foreach ($topics[$slug][4] as $next) verify($next !== $slug && isset($catalog[$next]),$next);
    $urls[] = ih_url($slug);
    $url = 'https://imeihub.net' . ih_url($slug);
    verify(($pages[$service['code']] ?? '') === $url, $slug);
    foreach ($docs as $doc) verify(str_contains($doc, '(' . $url . ')'),$url);
}
foreach (require 'data/brands.php' as $b) $urls[] = '/brand.php?slug=' . $b['slug'];
foreach (require 'data/articles.php' as $a) {
    $slug = $a['slug'];
    verify(isset($catalog[ih_intent($slug)]), $slug);
    $urls[] = '/article/' . $slug;
    if (in_array($slug,['iphone-carrier-unlocked-before-activation','iphone-us-reseller-flex-policy-imei-check'],true)) {
        verify(ih_intent($slug)==='apple-carrier-lite' && str_contains($a['body'],ih_url('apple-carrier-lite')), $slug);
        verify(!empty($a['meta_title']) && $a['meta_title']!==$a['title'],$slug);
    }
}
verify(count($urls) === count(array_unique($urls)), 'Duplicate landing page');
echo json_encode($urls, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
