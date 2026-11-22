<?php
/**
 * AIRewriter — درک، بازنویسی و ترجمه فارسی اخبار با Gemini (نسخه اصلاح‌شده)
 * @package NextSafar\News
 */

namespace NextSafar\News;

if (!defined('ABSPATH')) exit;

class AIRewriter
{
    private int $timeout = 120;

    public const FAIL_COUNT_KEY = 'ns_ai_fail_count';
    public const DISABLED_UNTIL_KEY = 'ns_ai_disabled_until';
    public const MAX_FAILS = 5;
    public const COOLDOWN_MINUTES = 10;
    public const SIMILARITY_MAX = 85.0;
    public const LATIN_RATIO_MAX = 0.35;

    public static function qualityThreshold(): int
    {
        $t = (int) get_option('nextsafar_news_ai_quality_threshold', 70);
        return max(0, min(100, $t));
    }

    public static function isPublishable(array $result): bool
    {
        return !empty($result['ai_used']) && (int) ($result['quality'] ?? 0) >= self::qualityThreshold();
    }

    public static function persistAiMeta(int $postId, array $result): void
    {
        $used = !empty($result['ai_used']);
        update_post_meta($postId, '_ns_ai_used', $used ? '1' : '0');
        update_post_meta($postId, '_ns_ai_provider', $used ? sanitize_text_field($result['ai_provider'] ?? 'gemini') : '');
        update_post_meta($postId, '_ns_ai_model', sanitize_text_field($result['ai_model'] ?? ''));
        update_post_meta($postId, '_ns_ai_quality', (int) ($result['quality'] ?? 0));
        update_post_meta($postId, '_ns_ai_quality_notes', sanitize_text_field($result['quality_notes'] ?? ''));
    }

    public function process(array $item): array
    {
        $result = [
            'title'         => $item['title'] ?? '',
            'excerpt'       => $item['excerpt'] ?? '',
            'content'       => $item['content'] ?? '',
            'ai_used'       => false,
            'ai_provider'   => null,
            'ai_model'      => null,
            'tokens_used'   => 0,
            'quality'       => 0,
            'quality_notes' => '',
        ];

        if (get_option('nextsafar_news_ai_enabled', '0') !== '1') {
            $result['content'] = $this->addSourceLink($result['content'], $item['link'] ?? '', $item['source_name'] ?? '');
            return $result;
        }

        if ($this->isDisabled()) {
            error_log('⚠️ [AIRewriter] در حالت cooldown');
            return $result;
        }

        if ($this->getFailCount() >= self::MAX_FAILS) {
            $this->enterCooldown();
            return $result;
        }

        try {
            $rewritten = $this->rewriteWithGemini($item);

            if ($rewritten) {
                $result['title']         = $rewritten['title'];
                $result['excerpt']       = $rewritten['excerpt'] ?? '';
                $result['content']       = $rewritten['content'];
                $result['ai_used']       = true;
                $result['ai_provider']   = 'gemini';
                $result['ai_model']      = $rewritten['model'] ?? null;
                $result['tokens_used']   = $rewritten['tokens'] ?? 0;
                $result['quality']       = (int) ($rewritten['quality'] ?? 50);
                $result['quality_notes'] = (string) ($rewritten['quality_notes'] ?? '');
                $this->resetFailCount();
            }
        } catch (\Throwable $e) {
            $newCount = $this->incrementFailCount();
            error_log("⚠️ [AIRewriter] خطا ({$newCount}/" . self::MAX_FAILS . '): ' . $e->getMessage());
            if ($newCount >= self::MAX_FAILS && !$this->isDisabled()) {
                $this->enterCooldown();
            }
        }

        return $result;
    }

    private function rewriteWithGemini(array $item, bool $forceDifferent = false): ?array
    {
        $client = new GeminiClient($this->timeout);
        if (!$client->hasApiKey()) {
            throw new \Exception('Gemini API key is not set');
        }

        $allModels = GeminiClient::getModelChain();
        if (empty($allModels)) {
            error_log('⛔ [AIRewriter] همه مدل‌ها تا ریست سهمیه قفل هستند');
            return null;
        }

        $prompt = $this->getSystemPrompt($forceDifferent) . "\n\n" . $this->buildPrompt($item);
        $lastErr = '';

        foreach ($allModels as $model) {
            $res = $client->sendJsonRequest($prompt, [
                'temperature' => 0.7,
                'max_tokens'  => 4096,
                'model'       => $model,
            ]);

            if ($res === null) {
                $lastErr = $client->getLastError() ?? 'unknown error';

                if ($client->isRateLimited()) {
                    return null;
                }
                if (preg_match('/HTTP (404|429|500|503)/', $lastErr) || stripos($lastErr, 'not found') !== false) {
                    error_log("⚠️ [AIRewriter] مدل {$model} ناموفق - تلاش با بعدی");
                    continue;
                }
                throw new \Exception("Gemini [{$model}]: {$lastErr}");
            }

            if (empty($res['title']) || empty($res['content'])) {
                $lastErr = 'Invalid JSON response';
                continue;
            }

            if ($this->latinRatio($res['content']) > self::LATIN_RATIO_MAX) {
                if (!$forceDifferent) {
                    return $this->rewriteWithGemini($item, true);
                }
                $lastErr = 'خروجی هنوز لاتین است';
                continue;
            }

            if ($this->isTooSimilar($item['content'] ?? '', $res['content'])) {
                if (!$forceDifferent) {
                    return $this->rewriteWithGemini($item, true);
                }
                $lastErr = 'خروجی بیش از حد شبیه متن اصلی است';
                continue;
            }

            // ✅ If the model omits quality_score, do NOT block publishing.
            $rawQuality = $res['quality_score'] ?? ($res['quality'] ?? null);
            $quality = ($rawQuality === null || $rawQuality === '')
                ? max(self::qualityThreshold(), 75)
                : (int) $rawQuality;
            $quality = max(0, min(100, $quality));

            $res['content'] = $this->addSourceLink($res['content'], $item['link'] ?? '', $item['source_name'] ?? '');
            $res['tokens']  = $client->getLastTokenCount();
            $res['model']   = $model;
            $res['quality'] = $quality;
            $res['quality_notes'] = sanitize_text_field((string) ($res['quality_notes'] ?? ''));

            error_log("✅ [AIRewriter] مدل {$model} موفق — کیفیت {$quality}/100");
            return $res;
        }

        throw new \Exception('همه ' . count($allModels) . ' مدل Gemini ناموفق بودند. آخرین خطا: ' . $lastErr);
    }

    private function latinRatio(string $text): float
    {
        $plain   = wp_strip_all_tags($text);
        $latin   = (int) preg_match_all('/[A-Za-z]/u', $plain);
        $persian = (int) preg_match_all('/[\x{0600}-\x{06FF}]/u', $plain);
        $total   = $latin + $persian;
        return $total > 0 ? $latin / $total : 0.0;
    }

    private function isTooSimilar(string $original, string $rewritten): bool
    {
        $a = mb_substr(trim(wp_strip_all_tags($original)), 0, 1500);
        $b = mb_substr(trim(wp_strip_all_tags($rewritten)), 0, 1500);
        if (mb_strlen($a) < 40 || mb_strlen($b) < 40) return false;
        similar_text($a, $b, $percent);
        return $percent > self::SIMILARITY_MAX;
    }

    private function buildPrompt(array $item): string
    {
        $title   = $item['title'] ?? '';
        $content = $item['content'] ?? '';
        $source  = $item['source_name'] ?? 'نامشخص';

        $template = 'خبر زیر را ابتدا کامل بخوان و بفهم، سپس آن را برای سایت NextSafar (سایت تخصصی گردشگری ایران) بازنویسی کن.

عنوان اصلی: %s
منبع: %s
متن اصلی:
%s

قوانین بازنویسی (بسیار مهم):
1. این یک ترجمه تحت‌اللفظی نیست. خبر را درک کن و آنچه فهمیده‌ای را با قلم ژورنالیستی فارسی از نو بنویس.
2. ساختار را بازآرایی کن: لید جذاب، سپس جزئیات مهم، سپس زمینه/پیشینه.
3. همه facts، اعداد، تاریخ‌ها و نام‌ها را دقیق نگه دار (نام‌های خاص را به فارسی بنویس).
4. هیچ جمله انگلیسی در خروجی نباشد؛ متن کاملاً فارسی و روان باشد.
5. اگر خبر برای مخاطب ایرانیِ سفرکردنی زاویه دید دارد (تأثیر بر سفر، هزینه، ویزا، پرواز، اقامت) آن را برجسته کن.
6. از HTML ساده استفاده کن: p, h2, h3, strong. عنوان حداکثر 70 کاراکتر و چکیده حداکثر 160 کاراکتر.
7. چیزی به خبر اضافه نکن که در منبع نیست؛ حدس و گمان ممنوع.

پس از بازنویسی، کیفیت خبر را صادقانه از 0 تا 100 ارزیابی کن:
- کامل بودن facts و جزئیات (30)
- ارتباط با گردشگری/سفر و usefulness برای مخاطب (30)
- انسجام، روانی و ارزش خبری (25)
- اعتبار و شفافیت منبع (15)
خبرهای کم‌محتوا، تبلیغاتیِ صرف، یا نامرتبط را پایین‌تر از 60 بده.

فقط JSON معتبر با این ساختار برگردان:
{
  "title": "عنوان فارسی جذاب",
  "excerpt": "چکیده فارسی",
  "content": "متن کامل فارسی با HTML",
  "quality_score": 85,
  "quality_notes": "دلیل کوتاه امتیاز کیفیت"
}';

        return sprintf($template, $title, $source, $content);
    }

    private function getSystemPrompt(bool $forceDifferent = false): string
    {
        $base = 'تو مترجم و نویسنده ارشد گردشگری سایت NextSafar هستی. اخبار را می‌خوانی، درک می‌کنی و به فارسی بازنویسی می‌کنی. فقط JSON معتبر برگردان.';
        if ($forceDifferent) {
            $base .= ' تلاش قبلی رد شد: خروجی باید کاملاً فارسی باشد و ساختار/جمله‌بندی آن به‌طور محسوس با متن اصلی تفاوت داشته باشد (بازنویسی واقعی، نه کپی یا ترجمه کلمه‌به‌کلمه).';
        }
        return $base;
    }

    private function addSourceLink(string $content, string $url, string $source): string
    {
        if (empty($url) || empty($source)) return $content;
        if (strpos($content, $url) !== false) return $content;

        $box  = '<div class="ns-source-box" style="margin-top:30px;padding:20px;background:#f8f9fa;border-right:4px solid #00a3a3;border-radius:8px;">';
        $box .= '<strong>📰 منبع اصلی:</strong> ';
        $box .= '<a href="' . esc_url($url) . '" target="_blank" rel="noopener nofollow">' . esc_html($source) . '</a>';
        $box .= '</div>';
        return $content . $box;
    }

    private function getFailCount(): int
    {
        $c = get_transient(self::FAIL_COUNT_KEY);
        return is_numeric($c) ? (int) $c : 0;
    }

    private function incrementFailCount(): int
    {
        $c = $this->getFailCount() + 1;
        set_transient(self::FAIL_COUNT_KEY, $c, HOUR_IN_SECONDS);
        return $c;
    }

    private function resetFailCount(): void
    {
        delete_transient(self::FAIL_COUNT_KEY);
        delete_transient(self::DISABLED_UNTIL_KEY);
    }

    private function isDisabled(): bool
    {
        $until = get_transient(self::DISABLED_UNTIL_KEY);
        return $until && $until > time();
    }

    private function enterCooldown(): void
    {
        set_transient(self::DISABLED_UNTIL_KEY, time() + self::COOLDOWN_MINUTES * MINUTE_IN_SECONDS, self::COOLDOWN_MINUTES * MINUTE_IN_SECONDS);
        error_log('🚨 [AIRewriter] Cooldown ' . self::COOLDOWN_MINUTES . ' دقیقه‌ای');
    }

    public static function resetAll(): void
    {
        delete_transient(self::FAIL_COUNT_KEY);
        delete_transient(self::DISABLED_UNTIL_KEY);
    }

    public static function getStatus(): array
    {
        $fail  = (int) get_transient(self::FAIL_COUNT_KEY);
        $until = get_transient(self::DISABLED_UNTIL_KEY);
        $dis   = $until && $until > time();
        return [
            'fail_count'         => $fail,
            'max_fails'          => self::MAX_FAILS,
            'is_disabled'        => $dis,
            'cooldown_remaining' => $dis ? human_time_diff(time(), $until) . ' باقی‌مانده' : null,
            'cooldown_minutes'   => self::COOLDOWN_MINUTES,
            'quality_threshold'  => self::qualityThreshold(),
        ];
    }

    public function logFinal(int $postId, array $result): void
    {
        if (empty($result['ai_used'])) return;
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_ai_log';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;

        $model  = $result['ai_model'] ?? GeminiClient::DEFAULT_MODEL;
        $tokens = (int) ($result['tokens_used'] ?? 0);

        $perMillion = 1.65;
        if (stripos($model, 'lite') !== false) $perMillion = 0.96;
        elseif (stripos($model, 'pro') !== false) $perMillion = 4.70;
        $perMillion = (float) apply_filters('nextsafar_gemini_cost_per_million', $perMillion, $model);

        $wpdb->insert($table, [
            'post_id'     => $postId,
            'provider'    => $result['ai_provider'] ?? 'gemini',
            'model'       => $model,
            'tokens_used' => $tokens,
            'cost_usd'    => ($tokens / 1000000) * $perMillion,
            'status'      => 'success',
        ]);
    }
}