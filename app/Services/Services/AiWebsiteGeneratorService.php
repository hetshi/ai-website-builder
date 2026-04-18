<?php

namespace App\Services;

use App\Models\AiGenerationLog;
use App\Models\GeneratedWebsite;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiWebsiteGeneratorService
{
    private string $apiKey;
    private string $model;
    private int $dailyLimit;

    public function __construct()
    {
        $this->apiKey   = config('services.anthropic.api_key', env('ANTHROPIC_API_KEY', ''));
        $this->model    = config('services.anthropic.model', env('ANTHROPIC_MODEL', 'claude-sonnet-4-20250514'));
        $this->dailyLimit = (int) env('AI_DAILY_LIMIT', 5);
    }

    // ─── Rate Limiting (Bonus Feature #1) ────────────────────────────────────

    /**
     * Check if the user has exceeded their daily AI generation limit.
     */
    public function checkRateLimit(User $user): array
    {
        $used      = $user->todayGenerationCount();
        $remaining = max(0, $this->dailyLimit - $used);

        return [
            'allowed'   => $used < $this->dailyLimit,
            'used'      => $used,
            'limit'     => $this->dailyLimit,
            'remaining' => $remaining,
            'resets_at' => now()->endOfDay()->toIso8601String(),
        ];
    }

    // ─── Main Generation Method ───────────────────────────────────────────────

    /**
     * Generate website content for a user.
     * Implements: rate limiting, cache deduplication, prompt history logging.
     */
    public function generate(User $user, array $input): array
    {
        // 1. Rate limit check
        $rateLimit = $this->checkRateLimit($user);
        if (! $rateLimit['allowed']) {
            throw new \RuntimeException(
                "Daily AI generation limit of {$this->dailyLimit} reached. Resets at midnight.",
                429
            );
        }

        // 2. Build the prompt
        $prompt = $this->buildPrompt($input);

        // 3. Cache deduplication (Bonus Feature #3)
        //    Key = hash of the prompt text so identical inputs return cached output
        $cacheKey    = 'ai_gen_' . md5($prompt);
        $cacheHit    = false;
        $rawResponse = '';

        $generated = Cache::remember($cacheKey, now()->addHours(24), function () use ($prompt, $user, $input, &$rawResponse, &$cacheHit) {
            $cacheHit = false;
            return null; // Force actual generation
        });

        // Check cache manually so we can set the flag
        if (Cache::has($cacheKey)) {
            $cached   = Cache::get($cacheKey);
            if ($cached !== null) {
                $cacheHit    = true;
                $rawResponse = $cached['raw_response'];
                $generated   = $cached['data'];
            }
        }

        if (! $cacheHit) {
            // 4. Call the AI API
            [$generated, $rawResponse] = $this->callAnthropicApi($prompt);

            // Store in cache for 24 hours
            Cache::put($cacheKey, [
                'data'         => $generated,
                'raw_response' => $rawResponse,
            ], now()->addHours(24));
        }

        // 5. Persist the generated website to DB
        $website = GeneratedWebsite::create([
            'user_id'        => $user->id,
            'business_name'  => $input['business_name'],
            'business_type'  => $input['business_type'],
            'description'    => $input['description'],
            'website_title'  => $generated['website_title'],
            'tagline'        => $generated['tagline'],
            'about_section'  => $generated['about_section'],
            'services_list'  => $generated['services_list'],
        ]);

        // 6. Log the prompt + response (Bonus Feature #2)
        AiGenerationLog::create([
            'user_id'              => $user->id,
            'generated_website_id' => $website->id,
            'prompt'               => $prompt,
            'raw_response'         => $rawResponse,
            'model_used'           => $this->model,
            'generation_date'      => today()->toDateString(),
            'status'               => 'success',
        ]);

        return [
            'website'    => $website,
            'cache_hit'  => $cacheHit,
            'rate_limit' => $this->checkRateLimit($user),
        ];
    }

    // ─── Prompt Builder ───────────────────────────────────────────────────────

    private function buildPrompt(array $input): string
    {
        return <<<PROMPT
You are a professional web copywriter. Generate website content for a business.

Business Details:
- Business Name: {$input['business_name']}
- Business Type: {$input['business_type']}
- Description: {$input['description']}

You MUST respond with ONLY valid JSON — no explanation, no markdown, no extra text.

Return exactly this JSON structure:
{
  "website_title": "A compelling SEO-friendly title for the website (include business name)",
  "tagline": "A short punchy tagline (max 12 words)",
  "about_section": "A professional about section paragraph (3-5 sentences)",
  "services_list": [
    {"name": "Service Name", "description": "Brief service description (1-2 sentences)"},
    {"name": "Service Name", "description": "Brief service description"},
    {"name": "Service Name", "description": "Brief service description"},
    {"name": "Service Name", "description": "Brief service description"},
    {"name": "Service Name", "description": "Brief service description"}
  ]
}
PROMPT;
    }

    // ─── Anthropic API Call ───────────────────────────────────────────────────

    private function callAnthropicApi(string $prompt): array
    {
        if (empty($this->apiKey)) {
            // No API key configured — return a realistic mock response
            return $this->getMockResponse($prompt);
        }

        try {
            $response = Http::withHeaders([
                'x-api-key'         => $this->apiKey,
                'anthropic-version' => '2023-06-01',
                'content-type'      => 'application/json',
            ])->post('https://api.anthropic.com/v1/messages', [
                'model'      => $this->model,
                'max_tokens' => 1024,
                'messages'   => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

            if ($response->failed()) {
                Log::error('Anthropic API error', ['status' => $response->status(), 'body' => $response->body()]);
                throw new \RuntimeException('AI API request failed: ' . $response->body(), 502);
            }

            $body        = $response->json();
            $rawResponse = json_encode($body);
            $text        = $body['content'][0]['text'] ?? '';

            $parsed = json_decode($text, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('AI returned invalid JSON: ' . $text, 502);
            }

            return [$parsed, $rawResponse];
        } catch (\Exception $e) {
            if ($e->getCode() === 502 || $e->getCode() === 429) {
                throw $e;
            }
            Log::error('Anthropic API exception', ['message' => $e->getMessage()]);
            throw new \RuntimeException('Failed to connect to AI service: ' . $e->getMessage(), 502);
        }
    }

    // ─── Mock Response (when no API key is set) ────────────────────────────────

    private function getMockResponse(string $prompt): array
    {
        // Extract business name from prompt for realistic mock
        preg_match('/Business Name: (.+)/', $prompt, $nameMatch);
        preg_match('/Business Type: (.+)/', $prompt, $typeMatch);

        $name = trim($nameMatch[1] ?? 'Your Business');
        $type = trim($typeMatch[1] ?? 'business');

        $data = [
            'website_title' => "{$name} — Premium {$type} Services",
            'tagline'       => "Delivering excellence in {$type} — trusted by thousands.",
            'about_section' => "Welcome to {$name}, your trusted partner for top-quality {$type} solutions. "
                . "Founded with a passion for excellence, we bring years of industry experience to every project we undertake. "
                . "Our dedicated team works tirelessly to ensure your satisfaction, combining innovative approaches with time-tested methodologies. "
                . "At {$name}, we believe that every client deserves personalised attention and results that exceed expectations.",
            'services_list' => [
                ['name' => 'Consultation',       'description' => "Expert one-on-one consultations tailored to your specific {$type} needs."],
                ['name' => 'Strategy Planning',  'description' => 'Comprehensive planning sessions to map out your path to success.'],
                ['name' => 'Implementation',     'description' => 'Hands-on execution of strategies with a focus on quality and efficiency.'],
                ['name' => 'Ongoing Support',    'description' => '24/7 support to ensure smooth operations and quick issue resolution.'],
                ['name' => 'Performance Review', 'description' => 'Regular performance assessments with actionable improvement recommendations.'],
            ],
        ];

        $rawResponse = json_encode([
            'id'      => 'mock_' . uniqid(),
            'type'    => 'message',
            'model'   => 'mock-response',
            'content' => [['type' => 'text', 'text' => json_encode($data)]],
            'note'    => 'This is a mock response. Set ANTHROPIC_API_KEY in .env for real AI generation.',
        ]);

        return [$data, $rawResponse];
    }
}
