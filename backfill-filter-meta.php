<?php
/**
 * بک‌فیل یک‌باره متای فیلتر برای پست‌های قدیمی travelnews
 * اجرا: wp eval-file backfill-filter-meta.php
 */
if (!defined('ABSPATH')) exit;

$posts = get_posts([
    'post_type'   => 'travelnews',
    'post_status' => 'any',
    'numberposts' => -1,
    'fields'      => 'ids',
    'meta_query'  => [['key' => '_ns_filter_score', 'compare' => 'NOT EXISTS']],
]);

$filter = new \NextSafar\News\NewsFilter();
$done = 0;
foreach ($posts as $pid) {
    $p = get_post($pid);
    if (!$p) continue;
    $item = ['title' => $p->post_title, 'content' => $p->post_content];
    $item['_filter_result'] = $filter->analyzeItem($item);
    $item['_filter_result']['reason'] = 'بازمحاسبه روی محتوای فعلی (بک‌فیل)';
    \NextSafar\News\NewsFilter::persistToPost($pid, $item);
    $done++;
}
WP_CLI::log("Backfilled {$done} posts.");