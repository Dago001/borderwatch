<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\Request;

final class AuditLogger
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'secret',
        'mfa_secret',
        'mfa_secret_encrypted',
        'authorization',
    ];

    /**
     * @param array<string, mixed> $context
     */
    public function record(
        string $action,
        string $outcome = 'success',
        ?string $targetType = null,
        ?string $targetId = null,
        array $context = [],
        ?int $tenantId = null,
        ?int $actorUserId = null,
        ?Request $request = null,
    ): AuditEvent {
        /** @var TenantContext $tenantContext */
        $tenantContext = app(TenantContext::class);
        $req = $request ?? request();

        $resolvedTenantId = $tenantId ?? $tenantContext->tenantId();
        $resolvedOrgNodeId = $tenantContext->membership()?->org_node_id;
        $resolvedActorId = $actorUserId ?? $req->user()?->id;

        return AuditEvent::withoutGlobalScopes()->create([
            'tenant_id' => $resolvedTenantId,
            'org_node_id' => $resolvedOrgNodeId,
            'actor_user_id' => $resolvedActorId,
            'actor_type' => $resolvedActorId !== null ? 'user' : 'system',
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'outcome' => $outcome,
            'correlation_id' => (string) $req->attributes->get('correlation_id', ''),
            'ip_address' => $req->ip(),
            'user_agent' => substr((string) $req->userAgent(), 0, 255),
            'context' => $this->scrub($context),
            'occurred_at' => now('UTC'),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function scrub(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            $clean[$key] = is_array($value) ? $this->scrub($value) : $value;
        }

        return $clean;
    }
}
