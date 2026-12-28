<?php

declare(strict_types=1);

namespace App\Modules\Iam\Http\Middleware;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantees that a suspended, deactivated, or soft-deleted user cannot continue
 * using an active Sanctum token or session.
 */
final class EnsureActiveUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ProblemDetails::response(
                $request,
                401,
                'Unauthenticated',
                'Authentication is required to access this resource.',
                'unauthenticated',
            );
        }

        // Refresh from DB so suspension takes effect immediately across active tokens
        $freshUser = User::withTrashed()->find($user->id);
        if ($freshUser === null || ! $freshUser->isActive()) {
            $token = $user->currentAccessToken();
            if ($token !== null && method_exists($token, 'delete')) {
                $token->delete();
            }

            $this->audit->record(
                action: 'auth.suspended_session_blocked',
                outcome: 'denied',
                targetType: 'user',
                targetId: (string) $user->uuid,
                actorUserId: $user->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                401,
                'Account Inactive',
                'Your account is suspended or deactivated and cannot access this resource.',
                'account-inactive',
            );
        }

        return $next($request);
    }
}
