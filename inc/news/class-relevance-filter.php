<?php
/**
 * RelevanceFilter — بررسی مرتبط بودن خبر با AI (نسخه اصلاح‌شده)
 * @package NextSafar\News
 */

namespace NextSafar\News;

if (!defined('ABSPATH')) exit;

class RelevanceFilter
{
    public function isRelevant(array $item): ?bool
    {
        // پیش‌فرض روشن؛ فقط اگر صراحتاً '0' باشد غیرفعال می‌شود
        if (get_option('nextsafar_news_relevance_filter', '1') === '0') {
            return true;
        }

        $client = new GeminiClient(60);
        if (!$client->hasApiKey()) {
            error_log('⚠️ [RelevanceFilter] Gemini key not set');
            return null;
        }

        $title   = $item['title'] ?? '';
        $excerpt = mb_substr($item['excerpt'] ?? ($item['content'] ?? ''), 0, 500);

        $prompt = "You are a news classifier for a TRAVEL and TOURISM website.\n"
                . "Is this news related to: tourism, travel, hotels, flights, tours, destinations, restaurants?\n\n"
                . "Title: {$title}\n"
                . "Excerpt: {$excerpt}\n\n"
                . "Answer ONLY with one word: YES or NO";

        $models = GeminiClient::getModelChain();
        if (empty($models)) return null;

        // ✅ Prefer Lite models for the cheap YES/NO check (high free quota),
        //    so the daily Flash budget stays available for full rewrites.
        usort($models, static function ($a, $b) {
            $la = stripos($a, 'lite') !== false ? 0 : 1;
            $lb = stripos($b, 'lite') !== false ? 0 : 1;
            return $la <=> $lb;
        });

        foreach ($models as $model) {
            $answer = $client->sendRequest($prompt, [
                'temperature'   => 0.1,
                'max_tokens'    => 1024,
                'response_mime' => 'text/plain',
                'model'         => $model,
            ]);

            if ($answer !== null) {
                if (preg_match('/\b(YES|NO)\b/i', $answer, $m)) {
                    $result = strtoupper($m[1]) === 'YES';
                    error_log('🤖 [RelevanceFilter] ' . mb_substr($title, 0, 60) . ': ' . ($result ? 'YES' : 'NO') . " (model: {$model})");
                    return $result;
                }
                return null;
            }

            if ($client->isRateLimited()) return null;
        }

        error_log('⚠️ [RelevanceFilter] همه مدل‌ها ناموفق بودند');
        return null;
    }
}