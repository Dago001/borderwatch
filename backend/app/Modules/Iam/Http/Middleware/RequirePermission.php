<?php

declare(strict_types=1);

namespace App\Modules\Iam\Http\Middleware;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePermission
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $membership = $this->tenantContext->membership();

        if ($membership === null || ! $membership->hasPermission($permission)) {
            $this->audit->record(
                action: 'authz.permission_denied',
                outcome: 'denied',
                context: ['required_permission' => $permission],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                403,
                'Forbidden',
                'You do not have the required permission to perform this action.',
                'permission-denied',
            );
        }

        return $next($request);
    }
}
