<?php
/**
 * NewsFilter — فیلتر اخبار با کلمات کلیدی (نسخه اصلاح‌شده)
 * @package NextSafar\News
 */

namespace NextSafar\News;

if (!defined('ABSPATH')) exit;

class NewsFilter
{
    private ?array $keywordsCache = null;

    public function filterItems(array $items): array
    {
        $this->loadKeywords();

        if (empty($this->keywordsCache)) {
            foreach ($items as &$item) {
                $item['_filter_result'] = [
                    'score' => 0, 'decision' => 'review',
                    'reason' => 'کلمات کلیدی بارگذاری نشد',
                    'positive_matches' => [], 'negative_matches' => [], 'ai_checked' => false,
                ];
            }
            return $items;
        }

        $filtered = [];
        foreach ($items as $item) {
            $result = $this->analyzeItem($item);
            $item['_filter_result'] = $result;
            $this->logFilterDecision($item);
            if ($result['decision'] !== 'delete') {
                $filtered[] = $item;
            }
        }
        return $filtered;
    }

    public function analyzeItem(array $item): array
    {
        $text = ($item['title'] ?? '') . ' ' . ($item['content'] ?? '');
        $scoreData = $this->calculateKeywordScore($text);
        $decision = $this->makeDecision($scoreData['score'], $scoreData['matches']);

        return [
            'score'            => $scoreData['score'],
            'decision'         => $decision['type'],
            'reason'           => $decision['reason'],
            'positive_matches' => $scoreData['matches']['positive'],
            'negative_matches' => $scoreData['matches']['negative'],
            'ai_checked'       => false,
        ];
    }

    private function calculateKeywordScore(string $text): array
    {
        $score = 0;
        $matches = ['positive' => [], 'negative' => []];

        if ($this->keywordsCache === null) $this->loadKeywords();
        if (empty($this->keywordsCache)) return ['score' => 0, 'matches' => $matches];

        $normalized = $this->normalizeText($text);
        if ($normalized === '') return ['score' => 0, 'matches' => $matches];

        // بلندترین کلیدواژه اول → جلوگیری از شمارش تودرتو (tour داخل tourism)
        $keywords = $this->keywordsCache;
        usort($keywords, function ($a, $b) {
            return mb_strlen($this->normalizeText($b['keyword'] ?? ''))
                 <=> mb_strlen($this->normalizeText($a['keyword'] ?? ''));
        });

        $masked = $normalized;

        foreach ($keywords as $keyword) {
            if (empty($keyword['is_active']) || empty($keyword['keyword'])) continue;
            $kw = $this->normalizeText($keyword['keyword']);
            if ($kw === '' || mb_strlen($kw) < 2) continue;

            $pattern = $this->buildKeywordPattern($kw);
            if (preg_match($pattern, $masked, $m, PREG_OFFSET_CAPTURE)) {
                $score += (int) ($keyword['weight'] ?? 0);
                $type = (($keyword['type'] ?? 'positive') === 'negative') ? 'negative' : 'positive';
                if (!in_array($keyword['keyword'], $matches[$type], true)) {
                    $matches[$type][] = $keyword['keyword'];
                }
                [$hit, $off] = $m[0];
                $masked = substr_replace($masked, str_repeat(' ', strlen($hit)), $off, strlen($hit));
            }
        }

        return ['score' => $score, 'matches' => $matches];
    }

    /** تطبیق با مرز کلمه (رفع تور/تورم، tour/tournament، war/award) */
    private function buildKeywordPattern(string $kw): string
    {
        $q = preg_quote($kw, '/');
        if (preg_match('/^[\x20-\x7E]+$/', $kw)) {
            return '/(?<![a-z0-9])' . $q . '(?:e?s)?(?![a-z0-9])/u';
        }
        return '/(?<![\p{L}\p{N}])' . $q . '(?:های|ها|گان|ان|ات)?(?![\p{L}\p{N}])/u';
    }

    private function normalizeText(string $text): string
    {
        if ($text === '') return '';
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = str_replace(['ي', 'ئ', 'ؤ', 'ة', 'ك', 'أ', 'إ', 'ٱ'], ['ی', 'ی', 'و', 'ه', 'ک', 'ا', 'ا', 'ا'], $text);
        $text = str_replace(["\u{200C}", "\u{FEFF}"], ' ', $text);
        $text = mb_strtolower($text, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function makeDecision(int $score, array $matches): array
    {
        $publishThreshold = (int) get_option('nextsafar_news_filter_publish_threshold', 20);
        $deleteThreshold  = (int) get_option('nextsafar_news_filter_delete_threshold', -10);
        $positiveCount = count($matches['positive']);
        $negativeCount = count($matches['negative']);

        if ($negativeCount >= 2) {
            return ['type' => 'delete', 'reason' => 'کلمات منفی: ' . implode(', ', $matches['negative'])];
        }
        if ($score <= $deleteThreshold) {
            return ['type' => 'delete', 'reason' => "امتیاز خیلی پایین ({$score}) - حذف قطعی"];
        }
        if ($score >= $publishThreshold) {
            return ['type' => 'publish', 'reason' => 'امتیاز عالی (' . $score . '): ' . implode(', ', $matches['positive'])];
        }
        if ($score >= 10 && $positiveCount >= 2) {
            return ['type' => 'publish', 'reason' => "امتیاز متوسط ({$score}) با {$positiveCount} کلمه مثبت"];
        }
        return ['type' => 'review', 'reason' => "امتیاز {$score} - نیاز به بررسی AI"];
    }

    private function logFilterDecision(array $item): void
    {
        if (empty($item['_filter_result'])) return;
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_filter_log';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;

        $r = $item['_filter_result'];
        $wpdb->insert($table, [
            'news_title'       => sanitize_text_field(mb_substr($item['title'] ?? '', 0, 200)),
            'source_name'      => sanitize_text_field($item['source_name'] ?? ''),
            'score'            => (int) ($r['score'] ?? 0),
            'decision'         => sanitize_text_field($r['decision'] ?? 'unknown'),
            'reason'           => sanitize_text_field(mb_substr($r['reason'] ?? '', 0, 500)),
            'positive_matches' => maybe_serialize($r['positive_matches'] ?? []),
            'negative_matches' => maybe_serialize($r['negative_matches'] ?? []),
            'ai_checked'       => !empty($r['ai_checked']) ? 1 : 0,
        ]);
    }

    public function updateFilterLog(array $item): void
    {
        if (empty($item['_filter_result'])) return;
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_filter_log';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return;

        $r = $item['_filter_result'];
        $title = sanitize_text_field(mb_substr($item['title'] ?? '', 0, 200));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET decision = %s, reason = %s, ai_checked = %d
             WHERE news_title = %s ORDER BY created_at DESC LIMIT 1",
            sanitize_text_field($r['decision'] ?? 'review'),
            sanitize_text_field(mb_substr($r['reason'] ?? '', 0, 500)),
            !empty($r['ai_checked']) ? 1 : 0,
            $title
        ));
    }

    public static function persistToPost(int $postId, array $item): void
    {
        $fr = $item['_filter_result'] ?? [];
        update_post_meta($postId, '_ns_filter_score', (int) ($fr['score'] ?? 0));
        update_post_meta($postId, '_ns_filter_decision', sanitize_key($fr['decision'] ?? 'review'));
        update_post_meta($postId, '_ns_filter_reason', sanitize_text_field($fr['reason'] ?? ''));
        update_post_meta($postId, '_ns_filter_ai_checked', !empty($fr['ai_checked']) ? '1' : '0');
        update_post_meta($postId, '_ns_filter_positive', wp_json_encode($fr['positive_matches'] ?? [], JSON_UNESCAPED_UNICODE));
        update_post_meta($postId, '_ns_filter_negative', wp_json_encode($fr['negative_matches'] ?? [], JSON_UNESCAPED_UNICODE));
    }

    private function loadKeywords(): void
    {
        if ($this->keywordsCache !== null) return;
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_keywords';
        $rows = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            $rows = $wpdb->get_results(
                "SELECT keyword, type, weight, category, is_active FROM {$table} WHERE is_active = 1",
                ARRAY_A
            ) ?: [];
        }
        if (empty($rows)) $rows = self::getDefaultKeywordRows();
        $this->keywordsCache = $rows;
    }

    public static function getDefaultKeywordRows(): array
    {
        $w = [
            'positive' => [
                'گردشگری' => ['w' => 25, 'c' => 'core'], 'سفر' => ['w' => 15, 'c' => 'core'],
                'تور' => ['w' => 20, 'c' => 'core'], 'تور مسافرتی' => ['w' => 25, 'c' => 'core'],
                'مسافر' => ['w' => 15, 'c' => 'core'], 'هتل' => ['w' => 20, 'c' => 'core'],
                'اقامت' => ['w' => 15, 'c' => 'core'], 'ویلا' => ['w' => 20, 'c' => 'core'],
                'بوم‌گردی' => ['w' => 25, 'c' => 'eco'], 'بومگردی' => ['w' => 20, 'c' => 'eco'],
                'طبیعت‌گردی' => ['w' => 20, 'c' => 'eco'], 'گردشگری سلامت' => ['w' => 15, 'c' => 'health'],
                'پرواز' => ['w' => 20, 'c' => 'transport'], 'بلیط' => ['w' => 15, 'c' => 'transport'],
                'فرودگاه' => ['w' => 15, 'c' => 'transport'], 'ایرلاین' => ['w' => 20, 'c' => 'transport'],
                'ساحل' => ['w' => 15, 'c' => 'nature'], 'سواحل' => ['w' => 15, 'c' => 'nature'],
                'جزیره' => ['w' => 15, 'c' => 'nature'], 'جزایر' => ['w' => 15, 'c' => 'nature'],
                'دریاچه' => ['w' => 15, 'c' => 'nature'], 'جنگل' => ['w' => 10, 'c' => 'nature'],
                'موزه' => ['w' => 10, 'c' => 'culture'], 'جاذبه' => ['w' => 20, 'c' => 'culture'],
                'میراث فرهنگی' => ['w' => 20, 'c' => 'culture'], 'تاریخی' => ['w' => 10, 'c' => 'culture'],
                'رستوران' => ['w' => 15, 'c' => 'food'], 'غذای محلی' => ['w' => 15, 'c' => 'food'],
                'کافه' => ['w' => 10, 'c' => 'food'],
                'travel' => ['w' => 20, 'c' => 'en'], 'tourism' => ['w' => 20, 'c' => 'en'],
                'hotel' => ['w' => 20, 'c' => 'en'], 'resort' => ['w' => 20, 'c' => 'en'],
                'vacation' => ['w' => 20, 'c' => 'en'], 'holiday' => ['w' => 15, 'c' => 'en'],
                'destination' => ['w' => 15, 'c' => 'en'], 'flight' => ['w' => 15, 'c' => 'en'],
                'airline' => ['w' => 15, 'c' => 'en'], 'airport' => ['w' => 15, 'c' => 'en'],
                'tour' => ['w' => 20, 'c' => 'en'], 'cruise' => ['w' => 20, 'c' => 'en'],
                'backpacking' => ['w' => 15, 'c' => 'en'], 'adventure' => ['w' => 15, 'c' => 'en'],
                'beach' => ['w' => 15, 'c' => 'en'], 'paradise' => ['w' => 15, 'c' => 'en'],
                'unesco' => ['w' => 20, 'c' => 'en'], 'heritage' => ['w' => 15, 'c' => 'en'],
                'honeymoon' => ['w' => 20, 'c' => 'en'], 'luxury travel' => ['w' => 20, 'c' => 'en'],
                'budget travel' => ['w' => 15, 'c' => 'en'], 'travel blogger' => ['w' => 15, 'c' => 'en'],
                'itinerary' => ['w' => 15, 'c' => 'en'], 'sustainable travel' => ['w' => 20, 'c' => 'en'],
                'medical tourism' => ['w' => 20, 'c' => 'en'], 'northern lights' => ['w' => 20, 'c' => 'en'],
                'santorini' => ['w' => 15, 'c' => 'en'], 'maldives' => ['w' => 20, 'c' => 'en'],
                'machu picchu' => ['w' => 25, 'c' => 'en'],
            ],
            'negative' => [
                'جنگ' => ['w' => -30, 'c' => 'military'], 'حمله' => ['w' => -30, 'c' => 'military'],
                'بمباران' => ['w' => -30, 'c' => 'military'], 'موشک' => ['w' => -30, 'c' => 'military'],
                'ترور' => ['w' => -30, 'c' => 'military'], 'تروریسم' => ['w' => -30, 'c' => 'military'],
                'انفجار' => ['w' => -30, 'c' => 'military'], 'کشته' => ['w' => -25, 'c' => 'accident'],
                'زخمی' => ['w' => -20, 'c' => 'accident'], 'تصادف' => ['w' => -20, 'c' => 'accident'],
                'سقوط' => ['w' => -25, 'c' => 'accident'], 'سقوط هواپیما' => ['w' => -30, 'c' => 'accident'],
                'آتش‌سوزی' => ['w' => -25, 'c' => 'accident'], 'فوتبال' => ['w' => -30, 'c' => 'sports'],
                'جام جهانی' => ['w' => -25, 'c' => 'sports'], 'سیل' => ['w' => -20, 'c' => 'disaster'],
                'زلزله' => ['w' => -25, 'c' => 'disaster'], 'توفان' => ['w' => -20, 'c' => 'disaster'],
                'طوفان' => ['w' => -20, 'c' => 'disaster'], 'سونامی' => ['w' => -30, 'c' => 'disaster'],
                'انتخابات' => ['w' => -30, 'c' => 'politics'], 'استیضاح' => ['w' => -25, 'c' => 'politics'],
                'دلار' => ['w' => -25, 'c' => 'finance'], 'تورم' => ['w' => -25, 'c' => 'finance'],
                'بورس' => ['w' => -20, 'c' => 'finance'], 'سهام' => ['w' => -30, 'c' => 'finance'],
                'کرونا' => ['w' => -15, 'c' => 'health'], 'پاندمی' => ['w' => -25, 'c' => 'health'],
                'قتل' => ['w' => -30, 'c' => 'crime'], 'سرقت' => ['w' => -25, 'c' => 'crime'],
                'تظاهرات' => ['w' => -25, 'c' => 'politics'], 'شورش' => ['w' => -30, 'c' => 'politics'],
                'سینما' => ['w' => -15, 'c' => 'entertainment'], 'بازیگر' => ['w' => -15, 'c' => 'entertainment'],
                'سلبریتی' => ['w' => -15, 'c' => 'entertainment'],
                'war' => ['w' => -30, 'c' => 'en_neg'], 'attack' => ['w' => -30, 'c' => 'en_neg'],
                'bombing' => ['w' => -30, 'c' => 'en_neg'], 'terrorist' => ['w' => -30, 'c' => 'en_neg'],
                'killed' => ['w' => -25, 'c' => 'en_neg'], 'dead' => ['w' => -20, 'c' => 'en_neg'],
                'crash' => ['w' => -25, 'c' => 'en_neg'], 'plane crash' => ['w' => -30, 'c' => 'en_neg'],
                'earthquake' => ['w' => -25, 'c' => 'en_neg'], 'tsunami' => ['w' => -30, 'c' => 'en_neg'],
                'protest' => ['w' => -15, 'c' => 'en_neg'], 'riot' => ['w' => -25, 'c' => 'en_neg'],
                'recession' => ['w' => -20, 'c' => 'en_neg'], 'pandemic' => ['w' => -25, 'c' => 'en_neg'],
                'travel ban' => ['w' => -25, 'c' => 'en_neg'], 'travel warning' => ['w' => -25, 'c' => 'en_neg'],
                'bed bugs' => ['w' => -25, 'c' => 'en_neg'], 'food poisoning' => ['w' => -25, 'c' => 'en_neg'],
                'celebrity' => ['w' => -15, 'c' => 'en_neg'], 'scandal' => ['w' => -15, 'c' => 'en_neg'],
                'divorce' => ['w' => -15, 'c' => 'en_neg'], 'murder' => ['w' => -30, 'c' => 'en_neg'],
                'shooting' => ['w' => -25, 'c' => 'en_neg'], 'election' => ['w' => -30, 'c' => 'en_neg'],
                'football' => ['w' => -30, 'c' => 'en_neg'], 'soccer' => ['w' => -30, 'c' => 'en_neg'],
                'nba' => ['w' => -30, 'c' => 'en_neg'], 'nfl' => ['w' => -30, 'c' => 'en_neg'],
            ],
        ];

        $rows = [];
        foreach ($w as $type => $list) {
            foreach ($list as $kw => $meta) {
                $rows[] = ['keyword' => $kw, 'type' => $type, 'weight' => $meta['w'], 'category' => $meta['c'], 'is_active' => 1];
            }
        }
        return $rows;
    }

    public static function saveKeywords(array $positive, array $negative): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_keywords';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            \NextSafar\Database\NewsTables::createKeywordsTable();
        }

        $desired = [];
        foreach (array_filter($positive) as $kw) {
            $kw = sanitize_text_field(trim($kw));
            if ($kw !== '') $desired[$kw] = 'positive';
        }
        foreach (array_filter($negative) as $kw) {
            $kw = sanitize_text_field(trim($kw));
            if ($kw !== '') $desired[$kw] = 'negative';
        }

        $existing = $wpdb->get_results("SELECT id, keyword, type FROM {$table}", ARRAY_A) ?: [];
        $byKw = [];
        foreach ($existing as $row) $byKw[$row['keyword']] = $row;

        foreach ($existing as $row) {
            if (!isset($desired[$row['keyword']])) {
                $wpdb->delete($table, ['id' => $row['id']], ['%d']);
            }
        }

        $canon = [];
        foreach (self::getDefaultKeywordRows() as $r) $canon[$r['type']][$r['keyword']] = $r;

        foreach ($desired as $kw => $type) {
            if (isset($byKw[$kw])) {
                if ($byKw[$kw]['type'] !== $type) {
                    $wpdb->update($table, ['type' => $type], ['id' => $byKw[$kw]['id']], ['%s'], ['%d']);
                }
                continue;
            }
            $c = $canon[$type][$kw] ?? null;
            $wpdb->insert($table, [
                'keyword' => $kw, 'type' => $type,
                'weight' => $c['weight'] ?? ($type === 'negative' ? -20 : 10),
                'category' => $c['category'] ?? 'general', 'is_active' => 1,
            ]);
        }
    }

    public static function addKeyword(string $kw, string $type, int $weight = 10, string $cat = 'general'): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_keywords';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            \NextSafar\Database\NewsTables::createKeywordsTable();
        }
        return $wpdb->insert($table, [
            'keyword' => sanitize_text_field($kw), 'type' => $type,
            'weight' => $weight, 'category' => $cat, 'is_active' => 1,
        ]) !== false;
    }

    public static function deleteKeyword(int $id): bool
    {
        global $wpdb;
        return $wpdb->delete($wpdb->prefix . 'ns_news_keywords', ['id' => $id], ['%d']) !== false;
    }

    public static function getAllKeywords(): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_keywords';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];
        return $wpdb->get_results("SELECT * FROM {$table} ORDER BY type, category, keyword", ARRAY_A) ?: [];
    }

    public static function getFilterHistory(int $limit = 20): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ns_news_filter_log';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT news_title, source_name, score, decision, reason,
                    positive_matches, negative_matches, ai_checked, created_at
             FROM {$table} ORDER BY created_at DESC LIMIT %d", $limit
        ), ARRAY_A);

        if (empty($results)) return [];
        foreach ($results as &$row) {
            $row['positive_matches'] = maybe_unserialize($row['positive_matches']) ?: [];
            $row['negative_matches'] = maybe_unserialize($row['negative_matches']) ?: [];
            $row['ai_checked'] = (bool) $row['ai_checked'];
            $row['score'] = (int) $row['score'];
        }
        return $results;
    }
}