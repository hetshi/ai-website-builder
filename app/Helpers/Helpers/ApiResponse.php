<?php

namespace App\Helpers;

use Illuminate\Http\JsonResponse;

/**
 * Custom API Response Format (Bonus Feature #4)
 *
 * Every response follows this envelope:
 * {
 *   "success": true|false,
 *   "message": "Human-readable message",
 *   "data": { ... } | null,
 *   "meta": { "pagination": {...} } | null,
 *   "errors": { ... } | null,
 *   "timestamp": "2024-01-01T00:00:00Z"
 * }
 */
trait ApiResponse
{
    /**
     * Return a successful JSON response.
     */
    protected function successResponse(
        mixed $data = null,
        string $message = 'Success',
        int $statusCode = 200,
        array $meta = []
    ): JsonResponse {
        $response = [
            'success'   => true,
            'message'   => $message,
            'data'      => $data,
            'meta'      => empty($meta) ? null : $meta,
            'errors'    => null,
            'timestamp' => now()->toIso8601String(),
        ];

        return response()->json($response, $statusCode);
    }

    /**
     * Return an error JSON response.
     */
    protected function errorResponse(
        string $message = 'Error',
        int $statusCode = 400,
        mixed $errors = null
    ): JsonResponse {
        $response = [
            'success'   => false,
            'message'   => $message,
            'data'      => null,
            'meta'      => null,
            'errors'    => $errors,
            'timestamp' => now()->toIso8601String(),
        ];

        return response()->json($response, $statusCode);
    }

    /**
     * Return a paginated JSON response.
     */
    protected function paginatedResponse(
        mixed $paginator,
        string $message = 'Data retrieved successfully'
    ): JsonResponse {
        $meta = [
            'pagination' => [
                'current_page'  => $paginator->currentPage(),
                'per_page'      => $paginator->perPage(),
                'total'         => $paginator->total(),
                'last_page'     => $paginator->lastPage(),
                'from'          => $paginator->firstItem(),
                'to'            => $paginator->lastItem(),
                'has_more_pages' => $paginator->hasMorePages(),
            ],
        ];

        return $this->successResponse(
            $paginator->items(),
            $message,
            200,
            $meta
        );
    }

    /**
     * Return a 201 Created response.
     */
    protected function createdResponse(mixed $data = null, string $message = 'Created successfully'): JsonResponse
    {
        return $this->successResponse($data, $message, 201);
    }

    /**
     * Return a 404 Not Found response.
     */
    protected function notFoundResponse(string $message = 'Resource not found'): JsonResponse
    {
        return $this->errorResponse($message, 404);
    }

    /**
     * Return a 422 Validation error response.
     */
    protected function validationErrorResponse(mixed $errors, string $message = 'Validation failed'): JsonResponse
    {
        return $this->errorResponse($message, 422, $errors);
    }

    /**
     * Return a 429 Too Many Requests response.
     */
    protected function rateLimitResponse(string $message = 'Rate limit exceeded'): JsonResponse
    {
        return $this->errorResponse($message, 429);
    }
}
