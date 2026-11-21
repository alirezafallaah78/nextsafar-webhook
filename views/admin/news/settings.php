<?php
if (!defined('ABSPATH')) exit;

$settings     = isset($settings) && is_array($settings) ? $settings : array();
$message      = isset($message) ? (string) $message : '';
$messageType  = isset($messageType) ? (string) $messageType : '';
$geminiModels = isset($geminiModels) ? $geminiModels : array();

$s = function ($key, $default = '') use ($settings) {
    return $settings[$key] ?? $default;
};

// ✅ لیست مدل‌ها از کلید models خوانده می‌شود
$models = (isset($geminiModels['models']) && is_array($geminiModels['models'])) ? $geminiModels['models'] : array();
$model_names = array();
foreach ($models as $m) {
    if (!empty($m['name'])) $model_names[] = $m['name'];
}
$model_names = array_values(array_unique($model_names));

$render_select = function ($name, $current) use ($models, $model_names) {
    echo '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" class="ns-input ns-model-select" dir="ltr">';
    if ($current !== '' && !in_array($current, $model_names, true)) {
        echo '<option value="' . esc_attr($current) . '" selected>' . esc_html($current) . ' (ذخیره‌شده)</option>';
    }
    foreach ($models as $m) {
        $mn = $m['name'] ?? '';
        if ($mn === '') continue;
        echo '<option value="' . esc_attr($mn) . '" ' . selected($mn, $current, false) . '>' . esc_html($m['display_name'] ?? $mn) . '</option>';
    }
    echo '</select>';
};
?>
<div class="wrap nextsafar-wrap">
    <?php if ($message !== '') : ?>
        <div class="notice notice-<?php echo $messageType === 'success' ? 'success' : 'error'; ?> is-dismissible">
            <p><?php echo esc_html($message); ?></p>
        </div>
    <?php endif; ?>

    <style>
        .ns-test-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:8px}
        .ns-test-result{font-size:12px;color:#6b7280}
        .ns-test-result.is-ok{color:#059669;font-weight:600}
        .ns-test-result.is-err{color:#dc2626;font-weight:600}
        .ns-hint{font-size:11.5px;color:#6b7280;margin:6px 0 0}
    </style>

    <form method="post" action="">
        <?php wp_nonce_field('nextsafar_news_settings'); ?>

        <div class="ns-card">
            <h2>🤖 دریافت خودکار</h2>
            <div class="ns-toggle-row">
                <div class="ns-toggle-info">
                    <div class="ns-toggle-label">فعال‌سازی دریافت خودکار اخبار</div>
                    <div class="ns-toggle-desc">در ساعات مشخص شده، سیستم به صورت خودکار اخبار جدید را دریافت می‌کند</div>
                </div>
                <label class="ns-switch">
                    <input type="checkbox" name="news_auto" value="1" <?php checked($s('news_auto', '0'), '1'); ?>>
                    <span class="ns-slider"></span>
                </label>
            </div>
        </div>

        <div class="ns-card">
            <h2>🕐 زمان‌بندی دریافت</h2>
            <div class="ns-hours-grid">
                <?php for ($i = 0; $i < 24; $i++) :
                    $checked = in_array($i, (array) $s('sync_hours', array()), true); ?>
                    <label class="ns-hour-cell <?php echo $checked ? 'checked' : ''; ?>">
                        <input type="checkbox" name="sync_hours[]" value="<?php echo (int) $i; ?>" <?php checked($checked, true); ?>>
                        <span><?php echo str_pad((string) $i, 2, '0', STR_PAD_LEFT); ?>:00</span>
                    </label>
                <?php endfor; ?>
            </div>
        </div>

        <div class="ns-card">
            <h2>📦 بودجه و محدودیت هر اجرا</h2>
            <div class="ns-form-row">
                <label for="time_window_hours">بازه زمانی خبر (ساعت):</label>
                <input type="number" min="1" max="168" id="time_window_hours" name="time_window_hours"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('time_window_hours', 24)); ?>">
            </div>
            <div class="ns-form-row">
                <label for="max_publish_per_run">حداکثر انتشار در هر اجرا:</label>
                <input type="number" min="0" max="50" id="max_publish_per_run" name="max_publish_per_run"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('max_publish_per_run', 5)); ?>">
            </div>
            <div class="ns-form-row">
                <label for="max_draft_per_run">حداکثر پیش‌نویس در هر اجرا:</label>
                <input type="number" min="0" max="50" id="max_draft_per_run" name="max_draft_per_run"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('max_draft_per_run', 3)); ?>">
            </div>
            <div class="ns-form-row">
                <label for="max_ai_review_per_run">حداکثر بررسی AI در هر اجرا:</label>
                <input type="number" min="0" max="50" id="max_ai_review_per_run" name="max_ai_review_per_run"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('max_ai_review_per_run', 2)); ?>">
            </div>
        </div>

        <div class="ns-card">
            <h2>🧠 هوش مصنوعی Gemini</h2>

            <div class="ns-toggle-row">
                <div class="ns-toggle-info">
                    <div class="ns-toggle-label">فعال‌سازی بازنویسی با AI</div>
                    <div class="ns-toggle-desc">خبرها خوانده، درک و به فارسی بازنویسی می‌شوند؛ انتشار فقط با کیفیت بالا</div>
                </div>
                <label class="ns-switch">
                    <input type="checkbox" name="ai_enabled" value="1" <?php checked($s('ai_enabled', '0'), '1'); ?>>
                    <span class="ns-slider"></span>
                </label>
            </div>

            <div class="ns-toggle-row">
                <div class="ns-toggle-info">
                    <div class="ns-toggle-label">فیلتر ارتباط با AI (Relevance)</div>
                    <div class="ns-toggle-desc">خبرهای مشکوک قبل از بازنویسی توسط Gemini تأیید/رد شوند (توصیه: روشن)</div>
                </div>
                <label class="ns-switch">
                    <input type="checkbox" name="relevance_filter" value="1" <?php checked($s('relevance_filter', '1'), '1'); ?>>
                    <span class="ns-slider"></span>
                </label>
            </div>

            <div class="ns-form-row">
                <label for="gemini_api_key">کلید Gemini API:</label>
                <input type="password" id="gemini_api_key" name="gemini_api_key"
                       value="<?php echo esc_attr($s('gemini_api_key')); ?>"
                       class="ns-input" dir="ltr" autocomplete="off">
            </div>

            <div class="ns-form-row">
                <label for="ai_model_main">مدل اصلی:</label>
                <?php $render_select('ai_model_main', $s('ai_model_main', 'gemini-3.8-flash')); ?>
            </div>
            <div class="ns-form-row">
                <label for="ai_model_backup1">مدل پشتیبان ۱:</label>
                <?php $render_select('ai_model_backup1', $s('ai_model_backup1', 'gemini-3.6-flash')); ?>
            </div>
            <div class="ns-form-row">
                <label for="ai_model_backup2">مدل پشتیبان ۲:</label>
                <?php $render_select('ai_model_backup2', $s('ai_model_backup2', 'gemini-3.5-flash-lite')); ?>
            </div>
            <div class="ns-test-row">
                <button type="button" id="ns-refresh-models" class="button">🔄 دریافت لیست مدل‌ها از Gemini</button>
                <span class="ns-test-result" id="ns-models-status"></span>
            </div>

            <div class="ns-form-row">
                <label for="ai_quality_threshold">آستانه کیفیت برای انتشار (0 تا 100):</label>
                <input type="number" min="0" max="100" id="ai_quality_threshold" name="ai_quality_threshold"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('ai_quality_threshold', 70)); ?>">
            </div>
            <p class="ns-hint">کیفیت >= آستانه → انتشار خودکار؛ کمتر از آن → پیش‌نویس برای بررسی انسانی.</p>

            <div class="ns-test-row">
                <button type="button" class="button ns-test-btn" data-service="gemini">🔌 تست اتصال Gemini</button>
                <span class="ns-test-result" data-service="gemini"></span>
            </div>
            <p class="ns-hint">تست با کلید <strong>ذخیره‌شده</strong> انجام می‌شود؛ اول ذخیره کنید، بعد تست.</p>
        </div>

        <div class="ns-card">
            <h2>🎚️ آستانه‌های فیلتر امتیاز</h2>
            <div class="ns-form-row">
                <label for="publish_threshold">آستانه انتشار:</label>
                <input type="number" id="publish_threshold" name="publish_threshold"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('publish_threshold', 20)); ?>">
            </div>
            <div class="ns-form-row">
                <label for="delete_threshold">آستانه حذف:</label>
                <input type="number" id="delete_threshold" name="delete_threshold"
                       class="ns-input ns-input-small" value="<?php echo esc_attr($s('delete_threshold', -10)); ?>">
            </div>
        </div>

        <div class="ns-submit-row">
            <button type="submit" name="save_news_settings" class="button button-primary button-large">
                💾 ذخیره تنظیمات
            </button>
        </div>
    </form>

    <form method="post" action="">
        <?php wp_nonce_field('nextsafar_news_settings'); ?>
        <div class="ns-card">
            <h2>🔑 کلیدهای API منابع خبری</h2>
            <div class="ns-form-row">
                <label for="gnews_api_key">GNews API Key:</label>
                <input type="password" id="gnews_api_key" name="gnews_api_key"
                       value="<?php echo esc_attr($s('gnews_api_key')); ?>" class="ns-input" dir="ltr" autocomplete="off">
            </div>
            <div class="ns-test-row">
                <button type="button" class="button ns-test-btn" data-service="gnews">🔌 تست GNews</button>
                <span class="ns-test-result" data-service="gnews"></span>
            </div>
            <div class="ns-form-row">
                <label for="newsdata_api_key">NewsData API Key:</label>
                <input type="password" id="newsdata_api_key" name="newsdata_api_key"
                       value="<?php echo esc_attr($s('newsdata_api_key')); ?>" class="ns-input" dir="ltr" autocomplete="off">
            </div>
            <div class="ns-test-row">
                <button type="button" class="button ns-test-btn" data-service="newsdata">🔌 تست NewsData</button>
                <span class="ns-test-result" data-service="newsdata"></span>
            </div>
            <div class="ns-form-row">
                <label for="currents_api_key">Currents API Key:</label>
                <input type="password" id="currents_api_key" name="currents_api_key"
                       value="<?php echo esc_attr($s('currents_api_key')); ?>" class="ns-input" dir="ltr" autocomplete="off">
            </div>
            <div class="ns-test-row">
                <button type="button" class="button ns-test-btn" data-service="currents">🔌 تست Currents</button>
                <span class="ns-test-result" data-service="currents"></span>
            </div>
            <div class="ns-submit-row">
                <button type="submit" name="save_api_keys" class="button button-primary">💾 ذخیره کلیدها</button>
            </div>
        </div>
    </form>

    <div class="ns-card">
        <h2>📡 تست منابع RSS</h2>
        <div class="ns-test-row">
            <button type="button" class="button ns-test-btn" data-service="rss">🔌 تست اولین منبع RSS فعال</button>
            <span class="ns-test-result" data-service="rss"></span>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    "use strict";

    function cfg() { return window.nextsafarNews || {}; }

    function postAjax(action, extra) {
        var c = cfg();
        if (!c.ajaxUrl || !c.nonce) return Promise.reject(new Error("nonce بارگذاری نشد؛ صفحه را رفرش کنید"));
        var fd = new FormData();
        fd.append("action", action);
        fd.append("nonce", c.nonce);
        Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
        return fetch(c.ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
            .then(function (r) { return r.json(); });
    }

    document.querySelectorAll(".ns-test-btn").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var service = btn.getAttribute("data-service");
            var out = document.querySelector('.ns-test-result[data-service="' + service + '"]');
            btn.disabled = true;
            if (out) { out.textContent = "در حال تست..."; out.className = "ns-test-result"; }
            postAjax("nextsafar_news_test_connection", { service: service })
                .then(function (d) {
                    var msg = (d && d.data && d.data.message) ? d.data.message : "پاسخ نامعتبر";
                    if (out) { out.textContent = msg; out.className = "ns-test-result " + (d && d.success ? "is-ok" : "is-err"); }
                })
                .catch(function (e) { if (out) { out.textContent = e.message || "خطا در اتصال"; out.className = "ns-test-result is-err"; } })
                .finally(function () { btn.disabled = false; });
        });
    });

    var refresh = document.getElementById("ns-refresh-models");
    if (refresh) {
        refresh.addEventListener("click", function () {
            var status = document.getElementById("ns-models-status");
            refresh.disabled = true;
            if (status) { status.textContent = "در حال دریافت..."; status.className = "ns-test-result"; }
            postAjax("nextsafar_news_get_models", { force: "1" })
                .then(function (d) {
                    var models = (d && d.success && d.data && d.data.models) ? d.data.models : [];
                    if (!models.length) {
                        if (status) { status.textContent = (d && d.data && d.data.error) ? d.data.error : "لیست دریافت نشد"; status.className = "ns-test-result is-err"; }
                        return;
                    }
                    document.querySelectorAll(".ns-model-select").forEach(function (sel) {
                        var cur = sel.value;
                        sel.innerHTML = "";
                        models.forEach(function (m) {
                            var opt = document.createElement("option");
                            opt.value = m.name; opt.textContent = m.display_name || m.name;
                            sel.appendChild(opt);
                        });
                        sel.value = cur;
                        if (sel.value !== cur && cur) {
                            var o = document.createElement("option");
                            o.value = cur; o.textContent = cur + " (ذخیره‌شده)"; o.selected = true;
                            sel.insertBefore(o, sel.firstChild);
                        }
                    });
                    if (status) { status.textContent = "✅ " + models.length + " مدل دریافت شد"; status.className = "ns-test-result is-ok"; }
                })
                .catch(function (e) { if (status) { status.textContent = e.message || "خطا"; status.className = "ns-test-result is-err"; } })
                .finally(function () { refresh.disabled = false; });
        });
    }
});
</script>