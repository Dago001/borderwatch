<?php

declare(strict_types=1);

namespace App\Modules\Iam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Tenant-scoped administrative user provisioning, suspension, and password-reset workflows.
 * All actions require tenancy.org.manage (or tenant_admin) and are recorded in audit_events.
 */
final class UserAdminController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function index(): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->tenantId();

        $memberships = Membership::query()
            ->with(['user', 'role', 'orgNode'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Membership $m) => [
                'membership_uuid' => $m->uuid,
                'user_uuid' => $m->user?->uuid,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'user_status' => $m->user?->status,
                'membership_status' => $m->status,
                'mfa_enabled' => (bool) ($m->user?->mfa_enabled ?? false),
                'role_slug' => $m->role?->slug,
                'role_name' => $m->role?->name,
                'org_node_uuid' => $m->orgNode?->uuid,
                'org_node_name' => $m->orgNode?->name,
            ]);

        return response()->json(['data' => $memberships]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:128'],
            'role_slug' => ['required', 'string', 'max:64'],
            'org_node_uuid' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $tenantId = (int) $this->tenantContext->tenantId();
        $role = Role::query()
            ->where('slug', $validated['role_slug'])
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
            ->first();

        if ($role === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Role',
                'The requested role does not exist for this tenant.',
                'invalid-role',
            );
        }

        $orgNodeId = null;
        if (! empty($validated['org_node_uuid'])) {
            $node = OrgNode::query()->where('uuid', $validated['org_node_uuid'])->first();
            if ($node === null) {
                return ProblemDetails::response(
                    $request,
                    422,
                    'Invalid Organisational Unit',
                    'The specified organisational unit does not belong to your tenant.',
                    'invalid-org-node',
                );
            }
            $orgNodeId = $node->id;
        }

        [$user, $membership] = DB::transaction(function () use ($validated, $tenantId, $role, $orgNodeId): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'status' => 'active',
            ]);

            $membership = Membership::create([
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'role_id' => $role->id,
                'org_node_id' => $orgNodeId,
                'status' => 'active',
            ]);

            return [$user, $membership];
        });

        $this->audit->record(
            action: 'iam.user_provisioned',
            outcome: 'success',
            targetType: 'user',
            targetId: $user->uuid,
            context: ['role_slug' => $role->slug, 'org_node_id' => $orgNodeId],
            request: $request,
        );

        return response()->json([
            'data' => [
                'user_uuid' => $user->uuid,
                'membership_uuid' => $membership->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'role_slug' => $role->slug,
                'requires_mfa' => $role->requires_mfa,
            ],
        ], 201);
    }

    public function updateStatus(Request $request, string $userUuid): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,deactivated'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $tenantId = (int) $this->tenantContext->tenantId();
        $membership = Membership::query()
            ->with('user')
            ->where('tenant_id', $tenantId)
            ->whereHas('user', fn ($q) => $q->where('uuid', $userUuid))
            ->first();

        if ($membership === null || $membership->user === null) {
            return ProblemDetails::response(
                $request,
                404,
                'User Not Found',
                'The specified user does not belong to your tenant.',
                'user-not-found',
            );
        }

        $user = $membership->user;
        $user->forceFill(['status' => $validated['status']])->save();

        if ($validated['status'] !== 'active') {
            $membership->forceFill(['status' => 'suspended'])->save();
            $user->tokens()->delete();
        } else {
            $membership->forceFill(['status' => 'active'])->save();
        }

        $this->audit->record(
            action: 'iam.user_status_updated',
            outcome: 'success',
            targetType: 'user',
            targetId: $user->uuid,
            context: ['new_status' => $validated['status'], 'reason' => $validated['reason']],
            request: $request,
        );

        return response()->json([
            'data' => [
                'user_uuid' => $user->uuid,
                'status' => $user->status,
            ],
        ]);
    }

    public function resetPassword(Request $request, string $userUuid): JsonResponse
    {
        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:12', 'max:128'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $tenantId = (int) $this->tenantContext->tenantId();
        $membership = Membership::query()
            ->with('user')
            ->where('tenant_id', $tenantId)
            ->whereHas('user', fn ($q) => $q->where('uuid', $userUuid))
            ->first();

        if ($membership === null || $membership->user === null) {
            return ProblemDetails::response(
                $request,
                404,
                'User Not Found',
                'The specified user does not belong to your tenant.',
                'user-not-found',
            );
        }

        $user = $membership->user;
        $user->forceFill(['password' => Hash::make($validated['new_password'])])->save();
        // Force re-authentication across all devices
        $user->tokens()->delete();

        $this->audit->record(
            action: 'iam.user_password_reset',
            outcome: 'success',
            targetType: 'user',
            targetId: $user->uuid,
            context: ['reason' => $validated['reason'], 'sessions_revoked' => true],
            request: $request,
        );

        return response()->json([
            'data' => [
                'user_uuid' => $user->uuid,
                'password_reset' => true,
                'sessions_revoked' => true,
            ],
        ]);
    }
}
