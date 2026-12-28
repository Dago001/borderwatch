<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Derives and validates TenantContext strictly from the authenticated user's
 * active authorised membership. Rejects any attempt to spoof tenant_id or X-Tenant-Code.
 */
final class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();
        $this->tenantContext->enableEnforcement();

        /** @var User|null $user */
        $user = $request->user();
        if ($user === null) {
            return ProblemDetails::response(
                $request,
                401,
                'Unauthenticated',
                'Authentication is required to resolve tenant context.',
                'unauthenticated',
            );
        }

        $requestedCode = $request->header('X-Tenant-Code');
        $requestedTenantId = $request->header('X-Tenant-Id')
            ?? $request->query('tenant_id')
            ?? $request->input('tenant_id');

        $memberships = $user->memberships()
            ->with(['tenant', 'role.permissions', 'orgNode'])
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->get()
            ->filter(fn ($m) => $m->tenant !== null && $m->tenant->status === 'active')
            ->values();

        if ($memberships->isEmpty()) {
            $this->audit->record(
                action: 'tenancy.no_active_membership',
                outcome: 'denied',
                context: ['is_platform_operator' => $user->is_platform_operator],
                actorUserId: $user->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                403,
                'Tenant Access Denied',
                'You do not have an active authorised tenant membership for this resource.',
                'tenant-access-denied',
            );
        }

        $selected = null;

        if (is_string($requestedCode) && $requestedCode !== '') {
            $selected = $memberships->first(fn ($m) => $m->tenant->code === $requestedCode);
            if ($selected === null) {
                return $this->denyCrossTenant($request, $user, ['requested_tenant_code' => $requestedCode]);
            }
        }

        if ($requestedTenantId !== null && $requestedTenantId !== '') {
            $numericId = is_numeric($requestedTenantId) ? (int) $requestedTenantId : null;
            $matched = $memberships->first(
                fn ($m) => ($numericId !== null && $m->tenant_id === $numericId)
                    || $m->tenant->uuid === (string) $requestedTenantId,
            );
            if ($matched === null) {
                return $this->denyCrossTenant($request, $user, ['requested_tenant_id' => (string) $requestedTenantId]);
            }
            if ($selected !== null && $selected->tenant_id !== $matched->tenant_id) {
                return $this->denyCrossTenant($request, $user, ['mismatch' => true]);
            }
            $selected = $matched;
        }

        if ($selected === null) {
            if ($memberships->count() === 1) {
                $selected = $memberships->first();
            } else {
                return ProblemDetails::response(
                    $request,
                    400,
                    'Tenant Context Ambiguous',
                    'Multiple active tenant memberships exist. Specify an authorised X-Tenant-Code header.',
                    'tenant-context-ambiguous',
                );
            }
        }

        /** @var Tenant $tenant */
        $tenant = $selected->tenant;
        $this->tenantContext->set($tenant, $selected);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function denyCrossTenant(Request $request, User $user, array $context): Response
    {
        $this->audit->record(
            action: 'security.cross_tenant_attempt',
            outcome: 'denied',
            context: $context,
            actorUserId: $user->id,
            request: $request,
        );

        return ProblemDetails::response(
            $request,
            403,
            'Tenant Access Denied',
            'You are not authorised to access or target the requested tenant.',
            'tenant-access-denied',
        );
    }
}
