<?php
/**
 * GeminiClient — کلاینت Gemini API (نسخه اصلاح‌شده)
 * @package NextSafar\News
 */

namespace NextSafar\News;

if (!defined('ABSPATH')) exit;

class GeminiClient
{
    public const VALID_MODELS = [
        'gemini-3.8-flash',
        'gemini-3.6-flash',
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
    ];

    public const DEFAULT_MODEL = 'gemini-3.8-flash';
    public const API_URL = 'https://generativelanguage.googleapis.com/v1beta/models';
    public const MAX_HTTP_RETRIES = 2;
    public const RETRYABLE_CODES = [429, 500, 503];
    public const MIN_REQUEST_INTERVAL = 8.0;
    public const MODELS_CACHE_KEY = 'ns_gemini_models_cache';
    public const MODELS_CACHE_TTL = 43200;
    public const RATE_LIMIT_PREFIX = 'rate_limited:';

    private string $api_key;
    private int $timeout;
    private ?string $lastResponse = null;
    private ?string $lastError = null;
    private float $retryAfter = 0;

    public function __construct(int $timeout = 45)
    {
        $this->api_key = (string) get_option('nextsafar_gemini_api_key', '');
        $this->timeout = max(10, min(60, $timeout));
    }

    public function hasApiKey(): bool { return !empty($this->api_key); }
    public function getLastError(): ?string { return $this->lastError; }
    public function getRetryAfter(): float { return $this->retryAfter; }
    public function isRateLimited(): bool { return str_starts_with((string) $this->lastError, self::RATE_LIMIT_PREFIX); }

    public function getActiveModel(): string
    {
        $model = (string) get_option('nextsafar_news_ai_model_main', '');
        if ($model === '') {
            $model = (string) get_option('nextsafar_news_ai_model', self::DEFAULT_MODEL);
        }
        return preg_match('/^gemini-[a-z0-9.\-]+$/i', $model) ? $model : self::DEFAULT_MODEL;
    }

    public static function getModelChain(): array
    {
        $main  = (string) get_option('nextsafar_news_ai_model_main', self::DEFAULT_MODEL);
        $back1 = (string) get_option('nextsafar_news_ai_model_backup1', 'gemini-3.6-flash');
        $back2 = (string) get_option('nextsafar_news_ai_model_backup2', 'gemini-3.5-flash-lite');

        $chain = array_values(array_unique(array_filter(
            [$main, $back1, $back2, 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite']
        )));

        return array_values(array_filter($chain, static function ($m) {
            return GeminiQuota::canCall($m);
        }));
    }

    public function ping(): bool
    {
        if (!$this->hasApiKey()) {
            $this->lastError = 'Gemini API key تنظیم نشده است';
            return false;
        }

        $response = wp_remote_get(self::API_URL . '?pageSize=1', [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json', 'x-goog-api-key' => $this->api_key],
        ]);

        if (is_wp_error($response)) {
            $this->lastError = 'خطای شبکه: ' . $response->get_error_message() . ' (احتمالاً مشکل VPN/اتصال به سرور گوگل)';
            return false;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200) {
            if (!isset($body['models'])) {
                $this->lastError = 'پاسخ نامعتبر از سرور — احتمال تداخل VPN یا پروکسی';
                return false;
            }
            return true;
        }

        $msg = $body['error']['message'] ?? 'نامشخص';
        if ($code === 400)      $this->lastError = 'کلید API نامعتبر است (HTTP 400): ' . $msg;
        elseif ($code === 403)  $this->lastError = 'کلید API مجوز ندارد یا محدود شده است (HTTP 403): ' . $msg;
        else                    $this->lastError = "HTTP {$code}: " . $msg;

        return false;
    }

    public static function isBackgroundContext(): bool
    {
        return (defined('DOING_CRON') && DOING_CRON)
            || (defined('DOING_AJAX') && DOING_AJAX)
            || (defined('WP_CLI') && WP_CLI)
            || PHP_SAPI === 'cli';
    }

    private function rateLimitWait(): bool
    {
        $delay = RateLimiter::secondsUntilAllowed('gemini', self::MIN_REQUEST_INTERVAL);

        if ($delay <= 0) {
            RateLimiter::markRequest('gemini');
            return true;
        }

        if (self::isBackgroundContext()) {
            $sleep = min($delay, self::MIN_REQUEST_INTERVAL);
            if ($sleep > 0.05) usleep((int) ($sleep * 1000000));
            RateLimiter::markRequest('gemini');
            return true;
        }

        $this->retryAfter = $delay;
        $this->lastError  = self::RATE_LIMIT_PREFIX . ' حداقل فاصله بین درخواست‌ها رعایت نشده (' . (int) ceil($delay) . ' ثانیه)';
        return false;
    }

    public function sendRequest(string $prompt, array $options = []): ?string
    {
        if (!$this->hasApiKey()) {
            $this->lastError = 'Gemini API key تنظیم نشده است';
            return null;
        }

        $this->retryAfter = 0;
        $model = $options['model'] ?? $this->getActiveModel();

        if (!GeminiQuota::canCall($model)) {
            $this->lastError = 'HTTP 429 (local quota): سهمیه امروز مدل ' . $model . ' تمام شده یا به سقف امن رسیده';
            return null;
        }

        if (!$this->rateLimitWait()) return null;

        $temperature  = $options['temperature'] ?? 0.7;
        $maxTokens    = max(1024, (int) ($options['max_tokens'] ?? 2048));
        $responseMime = $options['response_mime'] ?? 'application/json';

        $url = self::API_URL . '/' . $model . ':generateContent';

        $requestBody = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature'      => $temperature,
                'maxOutputTokens'  => $maxTokens,
                'responseMimeType' => $responseMime,
            ],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT',       'threshold' => 'BLOCK_NONE'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH',       'threshold' => 'BLOCK_NONE'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_NONE'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_NONE'],
            ],
        ];

        $attempt   = 0;
        $httpTries = 0;

        while (true) {
            $response = wp_remote_post($url, [
                'timeout' => $this->timeout,
                'headers' => [
                    'Content-Type'   => 'application/json',
                    'Accept'         => 'application/json',
                    'x-goog-api-key' => $this->api_key,
                ],
                'body' => wp_json_encode($requestBody),
            ]);

            if (is_wp_error($response)) {
                $this->lastError  = 'HTTP Error: ' . $response->get_error_message();
                $this->retryAfter = 30;
                return null;
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $raw  = wp_remote_retrieve_body($response);
            $this->lastResponse = $raw;

            if ($code === 429) {
                $err = json_decode($raw, true);
                $msg = $err['error']['message'] ?? '';
                $isDaily = stripos($msg, 'PerDay') !== false
                    || stripos($msg, 'free_tier_requests') !== false
                    || (preg_match('/retry in ([\d.]+)s/i', $msg, $m) && (float) $m[1] > 300);

                if ($isDaily) {
                    GeminiQuota::markExhausted($model);
                    $this->lastError = 'HTTP 429 (daily quota): سهمیه روزانه مدل ' . $model . ' تمام شده است. ' . $msg;
                    return null;
                }

                $this->retryAfter = 30;
                if (preg_match('/retry in (\d+(?:\.\d+)?)s/i', $msg, $m)) {
                    $this->retryAfter = min(120, max(5, (float) $m[1]));
                }
                $this->lastError = 'HTTP 429: ' . $msg;
                if (self::isBackgroundContext() && $httpTries < self::MAX_HTTP_RETRIES) {
                    $httpTries++;
                    $wait = min(30, max(5, (int) $this->retryAfter));
                    error_log("⏳ [GeminiClient] HTTP 429 — retry {$httpTries}/" . self::MAX_HTTP_RETRIES . " (wait {$wait}s, model {$model})");
                    sleep($wait);
                    continue;
                }
                return null;
            }

            if (in_array($code, self::RETRYABLE_CODES, true)) {
                $err = json_decode($raw, true);
                $this->retryAfter = ($code === 503) ? 60 : 30;
                $this->lastError  = "HTTP {$code}: " . ($err['error']['message'] ?? mb_substr($raw, 0, 200));
                if (self::isBackgroundContext() && $httpTries < self::MAX_HTTP_RETRIES) {
                    $httpTries++;
                    $wait = ($code === 503) ? 10 * $httpTries : 5 * $httpTries;
                    error_log("⏳ [GeminiClient] HTTP {$code} — retry {$httpTries}/" . self::MAX_HTTP_RETRIES . " (wait {$wait}s, model {$model})");
                    sleep($wait);
                    continue;
                }
                return null;
            }

            if ($code !== 200) {
                $err = json_decode($raw, true);
                $this->lastError = "HTTP {$code}: " . ($err['error']['message'] ?? mb_substr($raw, 0, 300));
                return null;
            }

            GeminiQuota::record($model);

            $data = json_decode($raw, true);
            if (empty($data['candidates'][0])) {
                $this->lastError = 'No candidates. Block: ' . ($data['promptFeedback']['blockReason'] ?? 'Unknown');
                return null;
            }

            $candidate    = $data['candidates'][0];
            $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';

            if (empty($candidate['content']['parts'][0]['text'])) {
                $this->lastError = "Empty text. Reason: {$finishReason}";
                if ($finishReason === 'MAX_TOKENS' && $attempt < self::MAX_HTTP_RETRIES) {
                    $attempt++;
                    $requestBody['generationConfig']['maxOutputTokens'] = $maxTokens * 2;
                    continue;
                }
                return null;
            }

            return $candidate['content']['parts'][0]['text'];
        }
    }

    public function sendJsonRequest(string $prompt, array $options = []): ?array
    {
        $text = $this->sendRequest($prompt, $options);
        return $text === null ? null : $this->extractJson($text);
    }

    public function extractJson(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^`{3}json\s*/i', '', $text);
        $text = preg_replace('/\s*`{3}\s*$/i', '', $text);

        $result = json_decode($text, true);
        if (is_array($result)) return $result;

        if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
            $result = json_decode($m[0], true);
            if (is_array($result)) return $result;
        }
        return null;
    }

    public function getLastTokenCount(): int
    {
        if (empty($this->lastResponse)) return 0;
        $data = json_decode($this->lastResponse, true);
        return (int) ($data['usageMetadata']['totalTokenCount'] ?? 0);
    }

    public static function getModelsList(bool $force = false): array
    {
        $apiKey = (string) get_option('nextsafar_gemini_api_key', '');
        if (empty($apiKey)) {
            return ['error' => 'Gemini API key تنظیم نشده است', 'models' => []];
        }

        if (!$force) {
            $cached = get_transient(self::MODELS_CACHE_KEY);
            if (is_array($cached) && !empty($cached['models'])) {
                return $cached;
            }
        }

        $response = wp_remote_get(self::API_URL . '?pageSize=200', [
            'timeout' => 12,
            'headers' => ['Accept' => 'application/json', 'x-goog-api-key' => $apiKey],
        ]);

        $models = [];
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!empty($data['models']) && is_array($data['models'])) {
                foreach ($data['models'] as $model) {
                    $name = str_replace('models/', '', $model['name'] ?? '');
                    if ($name === '' || stripos($name, 'gemini-') !== 0) continue;
                    if (empty($model['supportedGenerationMethods']) ||
                        !in_array('generateContent', $model['supportedGenerationMethods'], true)) continue;

                    $skip = ['-image', '-tts', '-live', '-transcribe', 'embedding', 'nano-banana',
                             'omni', 'computer-use', 'deep-research', 'antigravity', 'robotics', 'decision'];
                    $excluded = false;
                    foreach ($skip as $frag) {
                        if (stripos($name, $frag) !== false) { $excluded = true; break; }
                    }
                    if ($excluded) continue;

                    $models[] = [
                        'name'         => $name,
                        'display_name' => $model['displayName'] ?? $name,
                        'is_flash'     => stripos($name, 'flash') !== false,
                        'is_pro'       => stripos($name, 'pro') !== false,
                    ];
                }
            }
        }

        if (empty($models)) {
            foreach (self::VALID_MODELS as $m) {
                $models[] = [
                    'name'         => $m,
                    'display_name' => ucwords(str_replace('-', ' ', $m)) . ' (آفلاین)',
                    'is_flash'     => stripos($m, 'flash') !== false,
                    'is_pro'       => false,
                ];
            }
        }

        usort($models, static function ($a, $b) {
            $va = preg_match('/gemini-(\d+(?:\.\d+)?)/', $a['name'], $ma) ? (float) $ma[1] : 0;
            $vb = preg_match('/gemini-(\d+(?:\.\d+)?)/', $b['name'], $mb) ? (float) $mb[1] : 0;
            return $vb <=> $va ?: strcmp($a['name'], $b['name']);
        });

        $result = ['models' => $models];
        set_transient(self::MODELS_CACHE_KEY, $result, self::MODELS_CACHE_TTL);
        return $result;
    }
}