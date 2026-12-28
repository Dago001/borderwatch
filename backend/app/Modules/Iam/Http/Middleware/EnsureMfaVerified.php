<?php

declare(strict_types=1);

namespace App\Modules\Iam\Http\Middleware;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks restricted mfa:setup tokens from accessing operational, administrative,
 * or tenant endpoints until MFA enrollment and TOTP verification are completed.
 */
final class EnsureMfaVerified
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return ProblemDetails::response(
                $request,
                401,
                'Unauthenticated',
                'Authentication is required.',
                'unauthenticated',
            );
        }

        $token = $user->currentAccessToken();
        $isRestrictedSetupToken = $token !== null && ! $user->tokenCan('*') && $user->tokenCan('mfa:setup');

        if ($isRestrictedSetupToken) {
            $this->audit->record(
                action: 'auth.mfa_bypass_blocked',
                outcome: 'denied',
                targetType: 'user',
                targetId: (string) $user->uuid,
                context: ['attempted_uri' => $request->getRequestUri()],
                actorUserId: $user->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                403,
                'MFA Enrollment Required',
                'Your role requires multi-factor authentication. Complete MFA setup and verification before accessing operational endpoints.',
                'mfa-enrollment-required',
            );
        }

        return $next($request);
    }
}
