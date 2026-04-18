<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\GenerateWebsiteRequest;
use App\Http\Requests\UpdateWebsiteRequest;
use App\Models\AiGenerationLog;
use App\Models\GeneratedWebsite;
use App\Services\AiWebsiteGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AiWebsiteGeneratorService $generatorService
    ) {}

    // ─── POST /api/websites/generate ─────────────────────────────────────────

    /**
     * Generate a new AI website. Enforces rate limiting & caches duplicates.
     */
    public function generate(GenerateWebsiteRequest $request): JsonResponse
    {
        try {
            $result = $this->generatorService->generate(
                $request->user(),
                $request->validated()
            );

            $website  = $result['website'];
            $cacheHit = $result['cache_hit'];

            return $this->createdResponse(
                [
                    'website'    => $this->formatWebsite($website),
                    'cache_hit'  => $cacheHit,
                    'rate_limit' => $result['rate_limit'],
                ],
                $cacheHit
                    ? 'Website generated from cache (identical inputs detected).'
                    : 'Website content generated successfully by AI.'
            );
        } catch (\RuntimeException $e) {
            $code = $e->getCode();

            if ($code === 429) {
                return $this->rateLimitResponse($e->getMessage());
            }

            return $this->errorResponse($e->getMessage(), $code ?: 500);
        }
    }

    // ─── GET /api/websites ────────────────────────────────────────────────────

    /**
     * List all websites for the authenticated user (paginated).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->query('per_page', 10), 50); // cap at 50
        $status  = $request->query('status');
        $search  = $request->query('search');

        $query = $request->user()
            ->generatedWebsites()
            ->orderByDesc('created_at');

        if ($status) {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                  ->orWhere('website_title', 'like', "%{$search}%")
                  ->orWhere('business_type', 'like', "%{$search}%");
            });
        }

        $paginator = $query->paginate($perPage);

        // Transform items
        $paginator->getCollection()->transform(fn ($w) => $this->formatWebsite($w));

        return $this->paginatedResponse($paginator, 'Websites retrieved successfully.');
    }

    // ─── GET /api/websites/{id} ───────────────────────────────────────────────

    public function show(Request $request, int $id): JsonResponse
    {
        $website = $this->findOwnedWebsite($request, $id);

        if (! $website) {
            return $this->notFoundResponse('Website not found.');
        }

        return $this->successResponse(
            $this->formatWebsite($website),
            'Website retrieved successfully.'
        );
    }

    // ─── PUT /api/websites/{id} ───────────────────────────────────────────────

    public function update(UpdateWebsiteRequest $request, int $id): JsonResponse
    {
        $website = $this->findOwnedWebsite($request, $id);

        if (! $website) {
            return $this->notFoundResponse('Website not found.');
        }

        $website->update($request->validated());

        return $this->successResponse(
            $this->formatWebsite($website->fresh()),
            'Website updated successfully.'
        );
    }

    // ─── DELETE /api/websites/{id} ────────────────────────────────────────────

    public function destroy(Request $request, int $id): JsonResponse
    {
        $website = $this->findOwnedWebsite($request, $id);

        if (! $website) {
            return $this->notFoundResponse('Website not found.');
        }

        $website->delete(); // SoftDelete

        return $this->successResponse(null, 'Website deleted successfully.');
    }

    // ─── GET /api/websites/{id}/restore ──────────────────────────────────────

    public function restore(Request $request, int $id): JsonResponse
    {
        $website = $request->user()
            ->generatedWebsites()
            ->withTrashed()
            ->find($id);

        if (! $website) {
            return $this->notFoundResponse('Website not found.');
        }

        $website->restore();

        return $this->successResponse(
            $this->formatWebsite($website->fresh()),
            'Website restored successfully.'
        );
    }

    // ─── GET /api/generation-history ─────────────────────────────────────────

    /**
     * View the user's AI generation log history (prompt + response history).
     */
    public function generationHistory(Request $request): JsonResponse
    {
        $perPage = min((int) $request->query('per_page', 10), 50);

        $paginator = $request->user()
            ->aiGenerationLogs()
            ->with('generatedWebsite:id,business_name,website_title')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $paginator->getCollection()->transform(function ($log) {
            return [
                'id'              => $log->id,
                'prompt_preview'  => substr($log->prompt, 0, 200) . '...',
                'model_used'      => $log->model_used,
                'status'          => $log->status,
                'generation_date' => $log->generation_date->toDateString(),
                'created_at'      => $log->created_at->toIso8601String(),
                'website'         => $log->generatedWebsite ? [
                    'id'             => $log->generatedWebsite->id,
                    'business_name'  => $log->generatedWebsite->business_name,
                    'website_title'  => $log->generatedWebsite->website_title,
                ] : null,
            ];
        });

        return $this->paginatedResponse($paginator, 'Generation history retrieved.');
    }

    // ─── GET /api/generation-history/{id}/full ────────────────────────────────

    /**
     * View the full prompt + raw AI response for a specific log entry.
     */
    public function generationHistoryDetail(Request $request, int $id): JsonResponse
    {
        $log = $request->user()
            ->aiGenerationLogs()
            ->with('generatedWebsite')
            ->find($id);

        if (! $log) {
            return $this->notFoundResponse('Log entry not found.');
        }

        return $this->successResponse([
            'id'              => $log->id,
            'prompt'          => $log->prompt,
            'raw_response'    => json_decode($log->raw_response, true),
            'model_used'      => $log->model_used,
            'status'          => $log->status,
            'error_message'   => $log->error_message,
            'generation_date' => $log->generation_date->toDateString(),
            'created_at'      => $log->created_at->toIso8601String(),
            'website'         => $log->generatedWebsite
                ? $this->formatWebsite($log->generatedWebsite)
                : null,
        ], 'Log detail retrieved.');
    }

    // ─── GET /api/rate-limit-status ──────────────────────────────────────────

    public function rateLimitStatus(Request $request): JsonResponse
    {
        $status = $this->generatorService->checkRateLimit($request->user());

        return $this->successResponse($status, 'Rate limit status retrieved.');
    }

    // ─── Private Helpers ─────────────────────────────────────────────────────

    private function findOwnedWebsite(Request $request, int $id): ?GeneratedWebsite
    {
        return $request->user()
            ->generatedWebsites()
            ->find($id);
    }

    private function formatWebsite(GeneratedWebsite $website): array
    {
        return [
            'id'             => $website->id,
            'business_name'  => $website->business_name,
            'business_type'  => $website->business_type,
            'description'    => $website->description,
            'website_title'  => $website->website_title,
            'tagline'        => $website->tagline,
            'about_section'  => $website->about_section,
            'services_list'  => $website->services_list,
            'status'         => $website->status,
            'created_at'     => $website->created_at->toIso8601String(),
            'updated_at'     => $website->updated_at->toIso8601String(),
        ];
    }
}
