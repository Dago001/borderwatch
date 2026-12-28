<?php

declare(strict_types=1);

namespace App\Modules\Shared\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProblemDetails
{
    /**
     * @param array<string, mixed> $errors
     */
    public static function response(
        Request $request,
        int $status,
        string $title,
        string $detail,
        string $typeSlug = 'about:blank',
        array $errors = [],
    ): JsonResponse {
        $type = str_starts_with($typeSlug, 'http') || $typeSlug === 'about:blank'
            ? $typeSlug
            : 'https://borderwatch.local/problems/'.$typeSlug;

        $payload = [
            'type' => $type,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
            'correlation_id' => (string) $request->attributes->get('correlation_id', ''),
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()->json(
            $payload,
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
