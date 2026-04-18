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
        $this->apiKey     = env('GROQ_API_KEY', '');
        $this->model      = env('GROQ_MODEL', 'llama-3.3-70b-versatile');
        $this->dailyLimit = (int) env('AI_DAILY_LIMIT', 5);
    }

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

        // 2. Build prompt
        $prompt = $this->buildPrompt($input);

        // 3. Cache deduplication
        $cacheKey = 'ai_gen_' . md5($prompt);
        $cacheHit = false;
        $rawResponse = '';
        $generated = null;

        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                $cacheHit    = true;
                $rawResponse = $cached['raw_response'];
                $generated   = $cached['data'];
            }
        }

        if (! $cacheHit) {
            [$generated, $rawResponse] = $this->callGroqApi($prompt);

            Cache::put($cacheKey, [
                'data'         => $generated,
                'raw_response' => $rawResponse,
            ], now()->addHours(24));
        }

        // 4. Save to database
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

        // 5. Log prompt + response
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

    private function callGroqApi(string $prompt): array
    {
        if (empty($this->apiKey)) {
            return $this->getMockResponse($prompt);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type'  => 'application/json',
            ])->post('https://api.groq.com/openai/v1/chat/completions', [
                'model'    => $this->model,
                'messages' => [
                    [
                        'role'    => 'system',
                        'content' => 'You are a professional web copywriter. Always respond with valid JSON only.',
                    ],
                    [
                        'role'    => 'user',
                        'content' => $prompt,
                    ],
                ],
                'temperature' => 0.7,
                'max_tokens'  => 1024,
            ]);

            if ($response->failed()) {
                Log::error('Groq API error', ['status' => $response->status(), 'body' => $response->body()]);
                throw new \RuntimeException('AI API request failed: ' . $response->body(), 502);
            }

            $body        = $response->json();
            $rawResponse = json_encode($body);
            $text        = $body['choices'][0]['message']['content'] ?? '';

            // Clean up markdown if present
            $text = preg_replace('/```json|```/', '', $text);
            $text = trim($text);

            $parsed = json_decode($text, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('AI returned invalid JSON: ' . $text, 502);
            }

            return [$parsed, $rawResponse];

        } catch (\Exception $e) {
            Log::error('Groq API exception', ['message' => $e->getMessage()]);
            // Fall back to mock on error
            return $this->getMockResponse($prompt);
        }
    }

    private function getMockResponse(string $prompt): array
    {
        preg_match('/Business Name: (.+)/', $prompt, $nameMatch);
        preg_match('/Business Type: (.+)/', $prompt, $typeMatch);

        $name = trim($nameMatch[1] ?? 'Your Business');
        $type = trim($typeMatch[1] ?? 'business');

        $data = [
            'website_title' => "{$name} — Premium {$type} Services",
            'tagline'       => "Delivering excellence in {$type} — trusted by thousands.",
            'about_section' => "Welcome to {$name}, your trusted partner for top-quality {$type} solutions. "
                . "Founded with a passion for excellence, we bring years of industry experience to every project. "
                . "Our dedicated team works tirelessly to ensure your satisfaction. "
                . "At {$name}, every client deserves personalised attention and results that exceed expectations.",
            'services_list' => [
                ['name' => 'Consultation',       'description' => "Expert consultations tailored to your {$type} needs."],
                ['name' => 'Strategy Planning',  'description' => 'Comprehensive planning sessions to map out your success.'],
                ['name' => 'Implementation',     'description' => 'Hands-on execution with a focus on quality and efficiency.'],
                ['name' => 'Ongoing Support',    'description' => '24/7 support to ensure smooth operations.'],
                ['name' => 'Performance Review', 'description' => 'Regular assessments with actionable recommendations.'],
            ],
        ];

        $rawResponse = json_encode(['mock' => true, 'note' => 'Set GROQ_API_KEY in .env for real AI generation.']);

        return [$data, $rawResponse];
    }
}