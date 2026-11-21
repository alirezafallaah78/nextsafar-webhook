<?php

namespace NextSafar\MetaBoxes;

if (!defined('ABSPATH')) exit;

class TravelNewsMetaBox {

    public static function register() {
        add_meta_box('nextsafar_news_source_info', __('📰 اطلاعات منبع خبر', 'nextsafar'),
            [__CLASS__, 'render_source_info'], 'travelnews', 'side', 'high');
        add_meta_box('nextsafar_news_filter_info', __('🤖 اطلاعات فیلتر هوشمند', 'nextsafar'),
            [__CLASS__, 'render_filter_info'], 'travelnews', 'side', 'default');
    }

    public static function register_hooks() {
        add_action('add_meta_boxes', [__CLASS__, 'register']);
    }

    public static function render_source_info($post) {
        wp_nonce_field('nextsafar_news_meta', 'nextsafar_news_meta_nonce');

        $source_url   = get_post_meta($post->ID, '_ns_source_url', true);
        $source_name  = get_post_meta($post->ID, '_ns_source_name', true);
        $source_group = get_post_meta($post->ID, '_ns_source_group', true);
        $pub_date     = get_post_meta($post->ID, '_ns_original_pub_date', true);
        $image_credit = get_post_meta($post->ID, '_ns_image_credit', true);
        $fetch_type   = get_post_meta($post->ID, '_ns_fetch_type', true);
        $ai_used      = get_post_meta($post->ID, '_ns_ai_used', true);
        $ai_provider  = get_post_meta($post->ID, '_ns_ai_provider', true);
        $ai_model     = get_post_meta($post->ID, '_ns_ai_model', true);
        $fetched_at   = get_post_meta($post->ID, '_ns_fetched_at', true);

        $group_labels = [
            'travel_specialized' => '🎯 تخصصی گردشگری',
            'official_news'      => '📰 خبرگزاری رسمی',
            'international'      => '🌐 بین‌المللی',
            'general'            => '📋 عمومی',
        ];
        $fetch_labels = ['rss' => '📡 RSS Feed', 'api' => '🌐 API'];
        ?>
        <div class="ns-news-metabox" style="padding:10px;">
            <p><strong>📡 نام منبع خبر:</strong><br>
                <?php echo $source_name ? '<span style="color:#00a32a;">' . esc_html($source_name) . '</span>' : '<span style="color:#d63638;">نامشخص</span>'; ?>
            </p>
            <p><strong>📂 گروه:</strong><br><?php echo esc_html($group_labels[$source_group] ?? 'عمومی'); ?></p>
            <p><strong>🔗 لینک خبر اصلی:</strong><br>
                <?php if ($source_url): ?>
                    <a href="<?php echo esc_url($source_url); ?>" target="_blank" rel="noopener nofollow" style="word-break:break-all;"><?php echo esc_html(mb_substr($source_url, 0, 50)); ?>...</a>
                <?php else: ?>
                    <span style="color:#d63638;">لینک ثبت نشده</span>
                <?php endif; ?>
            </p>
            <p><strong>📅 تاریخ انتشار خبر:</strong><br><?php echo $pub_date ? esc_html($pub_date) : '<span style="color:#d63638;">نامشخص</span>'; ?></p>
            <p><strong>📷 اعتبار عکس:</strong><br><?php echo $image_credit ? esc_html($image_credit) : '<span style="color:#999;">ثبت نشده</span>'; ?></p>
            <p><strong>🔄 روش دریافت:</strong><br><?php echo esc_html($fetch_labels[$fetch_type] ?? 'نامشخص'); ?></p>
            <p><strong>🤖 بازنویسی با AI:</strong><br>
                <?php if ($ai_used === '1'): ?>
                    <span style="color:#00a32a;">✅ بله<?php echo $ai_provider ? ' (' . esc_html($ai_provider) . ')' : ''; ?></span>
                    <?php if ($ai_model): ?><br><small style="color:#666;" dir="ltr"><?php echo esc_html($ai_model); ?></small><?php endif; ?>
                <?php else: ?>
                    <span style="color:#999;">❌ خیر</span>
                <?php endif; ?>
            </p>
            <p><strong>🕐 زمان دریافت:</strong><br><?php echo $fetched_at ? esc_html($fetched_at) : 'نامشخص'; ?></p>
        </div>
        <style>
            .ns-news-metabox p{margin:10px 0;padding:8px;background:#f8f9fa;border-radius:4px;border-right:3px solid #0073aa;}
        </style>
        <?php
    }

    public static function render_filter_info($post) {
        $has_score  = metadata_exists('post', $post->ID, '_ns_filter_score');
        $score      = (int) get_post_meta($post->ID, '_ns_filter_score', true);
        $decision   = get_post_meta($post->ID, '_ns_filter_decision', true);
        $reason     = get_post_meta($post->ID, '_ns_filter_reason', true);
        $ai_checked = get_post_meta($post->ID, '_ns_filter_ai_checked', true) === '1';
        $positive   = json_decode((string) get_post_meta($post->ID, '_ns_filter_positive', true), true) ?: [];
        $negative   = json_decode((string) get_post_meta($post->ID, '_ns_filter_negative', true), true) ?: [];
        $quality    = (int) get_post_meta($post->ID, '_ns_ai_quality', true);
        $q_notes    = get_post_meta($post->ID, '_ns_ai_quality_notes', true);
        $q_draft    = get_post_meta($post->ID, '_ns_quality_draft', true) === '1';
        $needs      = get_post_meta($post->ID, '_ns_needs_rewrite', true) === '1';

        $decision_labels = [
            'publish' => '🟢 انتشار مستقیم',
            'review'  => '🤖 ارسال به بررسی AI',
            'draft'   => '🟡 پیش‌نویس',
            'delete'  => '🔴 حذف شده',
        ];
        ?>
        <div class="ns-filter-metabox" style="padding:10px;">
            <p><strong>📊 امتیاز گردشگری:</strong><br>
                <?php if ($has_score): ?>
                    <span style="font-size:24px;font-weight:bold;color:<?php echo $score >= 0 ? '#00a32a' : '#d63638'; ?>;"><?php echo $score; ?></span>
                <?php else: ?>
                    <span style="color:#999;">— (قبل از اصلاح ثبت نشده)</span>
                <?php endif; ?>
            </p>
            <p><strong>✅ تصمیم فیلتر:</strong><br><?php echo esc_html($decision_labels[$decision] ?? 'نامشخص'); ?>
                <?php if ($ai_checked): ?><br><small style="color:#0073aa;">🤖 ارتباط توسط Gemini تأیید شد</small><?php endif; ?>
            </p>
            <?php if ($reason): ?>
                <p><strong>📝 دلیل:</strong><br><small style="color:#666;"><?php echo esc_html($reason); ?></small></p>
            <?php endif; ?>
            <?php if ($positive): ?>
                <p><strong>➕ کلمات مثبت:</strong><br><small style="color:#00a32a;"><?php echo esc_html(implode('، ', $positive)); ?></small></p>
            <?php endif; ?>
            <?php if ($negative): ?>
                <p><strong>➖ کلمات منفی:</strong><br><small style="color:#d63638;"><?php echo esc_html(implode('، ', $negative)); ?></small></p>
            <?php endif; ?>
            <?php if ($quality > 0): ?>
                <p><strong>⭐ کیفیت AI:</strong><br>
                    <span style="font-size:18px;font-weight:bold;color:<?php echo $quality >= 70 ? '#00a32a' : ($quality >= 50 ? '#dba617' : '#d63638'); ?>;"><?php echo $quality; ?>/100</span>
                    <?php if ($q_notes): ?><br><small style="color:#666;"><?php echo esc_html($q_notes); ?></small><?php endif; ?>
                </p>
            <?php endif; ?>
            <?php if ($q_draft): ?>
                <p style="border-right:3px solid #dba617;"><strong>🟡 پیش‌نویسِ کیفیت:</strong><br><small>کیفیت زیر آستانه بود؛ برای بررسی انسانی نگه داشته شد.</small></p>
            <?php elseif ($needs): ?>
                <p style="border-right:3px solid #0073aa;"><strong>⏳ در صف بازنویسی:</strong><br><small>AI هنوز موفق نشده؛ cron بعداً تلاش می‌کند.</small></p>
            <?php endif; ?>
        </div>
        <style>
            .ns-filter-metabox p{margin:10px 0;padding:8px;background:#f0f0f1;border-radius:4px;}
        </style>
        <?php
    }
}