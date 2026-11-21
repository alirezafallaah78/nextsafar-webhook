<?php
namespace NextSafar\Admin\PostGenerator;

if (!defined('ABSPATH')) exit;

class SettingsPage
{
    private const NONCE_ACTION = 'nextsafar_pg_settings_save';

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی غیرمجاز');
        }

        $notice = '';

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ns_pg_settings_submit'])) {
            $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
            if (wp_verify_nonce($nonce, self::NONCE_ACTION)) {
                self::saveSettings();
                $notice = '<div class="notice notice-success is-dismissible"><p>✅ تنظیمات ذخیره شد</p></div>';
            } else {
                $notice = '<div class="notice notice-error is-dismissible"><p>❌ ذخیره نشد: نشست منقضی شده. صفحه را رفرش کنید.</p></div>';
            }
        }

        wp_enqueue_style(
            'nextsafar-pg-settings',
            NEXTSAFAR_URL . 'assets/admin/css/pages/pg-settings.css',
            array('nextsafar-components'),
            NEXTSAFAR_VERSION
        );

        $s          = self::getSettings();
        $ajax_url   = admin_url('admin-ajax.php');
        $ajax_nonce = wp_create_nonce('nextsafar_post_generator');
        ?>
        <div class="wrap nextsafar-wrap">
            <h1>⚙️ تنظیمات API تولید پست</h1>
            <?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput ?>

            <style>
                .nspg-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin:16px 0;max-width:820px}
                .nspg-row{margin:14px 0}
                .nspg-row label{display:block;font-weight:600;margin-bottom:6px}
                .nspg-input{width:100%;max-width:520px;padding:8px 10px;border:1px solid #8c8f94;border-radius:4px}
                .nspg-hint{font-size:12px;color:#646970;margin-top:6px}
                .nspg-test-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:14px}
                .nspg-result{font-size:13px}
                .nspg-ok{color:#00a32a;font-weight:600}
                .nspg-err{color:#d63638;font-weight:600}
                .nspg-warn{color:#dba617;font-weight:600}
            </style>

            <form method="post" action="">
                <?php wp_nonce_field(self::NONCE_ACTION); ?>

                <div class="nspg-card">
                    <h2>🔑 کلیدهای API</h2>

                    <div class="nspg-row">
                        <label for="serpapi_key">SerpAPI Key:</label>
                        <input type="password" id="serpapi_key" name="serpapi_key" class="nspg-input" dir="ltr"
                               autocomplete="off" value="<?php echo esc_attr($s['serpapi_key']); ?>">
                    </div>

                    <div class="nspg-row">
                        <label for="searchapi_key">SearchAPI Key:</label>
                        <input type="password" id="searchapi_key" name="searchapi_key" class="nspg-input" dir="ltr"
                               autocomplete="off" value="<?php echo esc_attr($s['searchapi_key']); ?>">
                    </div>

                    <div class="nspg-row">
                        <label for="active_provider">منبع فعال (برای تولید پست):</label>
                        <select id="active_provider" name="active_provider" class="nspg-input" dir="ltr">
                            <option value="searchapi" <?php selected($s['active_provider'], 'searchapi'); ?>>SearchAPI</option>
                            <option value="serpapi" <?php selected($s['active_provider'], 'serpapi'); ?>>SerpAPI</option>
                        </select>
                        <p class="nspg-hint">این گزینه تعیین می‌کند تولید پست از کدام سرویس استفاده کند.</p>
                    </div>

                    <div class="nspg-test-row">
                        <button type="submit" name="ns_pg_settings_submit" value="1" class="button button-primary button-large">
                            💾 ذخیره تنظیمات
                        </button>
                        <button type="button" id="nspg-test" class="button">🔌 تست اتصال API</button>
                        <span id="nspg-test-result" class="nspg-result"></span>
                    </div>
                    <p class="nspg-hint">تست با کلیدهای <strong>ذخیره‌شده</strong> انجام می‌شود؛ اول ذخیره کنید، بعد تست.</p>
                </div>
            </form>
        </div>

        <script>
        document.addEventListener("DOMContentLoaded", function () {
            var CFG = <?php echo wp_json_encode(array('ajaxUrl' => $ajax_url, 'nonce' => $ajax_nonce)); ?>;
            var btn = document.getElementById("nspg-test");
            var out = document.getElementById("nspg-test-result");
            if (!btn) return;

            btn.addEventListener("click", function () {
                btn.disabled = true;
                out.className = "nspg-result";
                out.textContent = "در حال تست...";

                var fd = new FormData();
                fd.append("action", "nextsafar_pg_test_api");
                fd.append("nonce", CFG.nonce);

                fetch(CFG.ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (!d || !d.success || !d.data) {
                            out.className = "nspg-result nspg-err";
                            out.textContent = (d && d.data && d.data.message) ? d.data.message : "پاسخ نامعتبر";
                            return;
                        }
                        var parts = [];
                        ["serpapi", "searchapi"].forEach(function (p) {
                            var item = d.data[p];
                            if (!item) return;
                            var mark = item.status === "success" ? "✅" : (item.status === "warning" ? "⚠️" : "❌");
                            parts.push(mark + " " + p + ": " + item.message);
                        });
                        out.textContent = parts.join("  |  ");
                        out.className = "nspg-result";
                    })
                    .catch(function () {
                        out.className = "nspg-result nspg-err";
                        out.textContent = "خطا در اتصال";
                    })
                    .finally(function () { btn.disabled = false; });
            });
        });
        </script>
        <?php
    }

    protected static function saveSettings(): void
    {
        update_option('nextsafar_serpapi_key', sanitize_text_field(wp_unslash($_POST['serpapi_key'] ?? '')));
        update_option('nextsafar_searchapi_key', sanitize_text_field(wp_unslash($_POST['searchapi_key'] ?? '')));

        $provider = sanitize_text_field(wp_unslash($_POST['active_provider'] ?? 'searchapi'));
        if (!in_array($provider, array('serpapi', 'searchapi'), true)) {
            $provider = 'searchapi';
        }
        update_option('nextsafar_active_provider', $provider);
    }

    public static function getSettings(): array
    {
        return array(
            'serpapi_key'     => get_option('nextsafar_serpapi_key', ''),
            'searchapi_key'   => get_option('nextsafar_searchapi_key', ''),
            'active_provider' => get_option('nextsafar_active_provider', 'searchapi'),
        );
    }
}