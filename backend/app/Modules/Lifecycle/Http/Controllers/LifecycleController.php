<?php

declare(strict_types=1);

namespace App\Modules\Lifecycle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Lifecycle\Models\LegalHold;
use App\Modules\Lifecycle\Models\RetentionPolicy;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LifecycleController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function listPolicies(): JsonResponse
    {
        return response()->json([
            'data' => RetentionPolicy::query()->orderBy('record_type')->get(),
        ]);
    }

    public function upsertPolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'record_type' => ['required', 'in:incident,evidence_item,community_submission,audit_event'],
            'data_classification' => ['required', 'in:public,internal,restricted,confidential'],
            'lawful_purpose' => ['required', 'string', 'max:255'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:36500'],
            'archive_before_delete' => ['sometimes', 'boolean'],
        ]);

        $tenantId = (int) $this->tenantContext->tenantId();
        $policy = RetentionPolicy::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $tenantId, 'record_type' => $validated['record_type']],
            [
                'data_classification' => $validated['data_classification'],
                'lawful_purpose' => $validated['lawful_purpose'],
                'retention_days' => $validated['retention_days'],
                'archive_before_delete' => (bool) ($validated['archive_before_delete'] ?? true),
            ],
        );

        $this->audit->record(
            action: 'lifecycle.retention_policy_updated',
            outcome: 'success',
            targetType: 'retention_policy',
            targetId: $policy->uuid,
            context: ['record_type' => $policy->record_type, 'retention_days' => $policy->retention_days],
            request: $request,
        );

        return response()->json(['data' => $policy], 201);
    }

    public function placeLegalHold(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'in:incident,evidence_item'],
            'target_uuid' => ['required', 'uuid'],
            'reference_code' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $exists = $validated['target_type'] === 'incident'
            ? \App\Modules\Incidents\Models\Incident::query()->where('uuid', $validated['target_uuid'])->exists()
            : \App\Modules\Evidence\Models\EvidenceItem::query()->where('uuid', $validated['target_uuid'])->exists();

        if (! $exists) {
            return ProblemDetails::response(
                $request,
                404,
                'Target Record Not Found',
                'The specified incident or evidence item does not exist within your tenant.',
                'legal-hold-target-not-found',
            );
        }

        $hold = LegalHold::create([
            'tenant_id' => (int) $this->tenantContext->tenantId(),
            'target_type' => $validated['target_type'],
            'target_uuid' => $validated['target_uuid'],
            'reference_code' => $validated['reference_code'],
            'reason' => $validated['reason'],
            'placed_by_user_id' => (int) $request->user()->id,
            'placed_at' => now('UTC'),
        ]);

        $this->audit->record(
            action: 'lifecycle.legal_hold_placed',
            outcome: 'success',
            targetType: $validated['target_type'],
            targetId: $validated['target_uuid'],
            context: ['legal_hold_uuid' => $hold->uuid, 'reference_code' => $hold->reference_code],
            request: $request,
        );

        return response()->json(['data' => $hold], 201);
    }

    public function checkDeletionEligibility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'in:incident,evidence_item'],
            'target_uuid' => ['required', 'uuid'],
        ]);

        $tenantId = (int) $this->tenantContext->tenantId();
        if (LegalHold::hasActiveHold($tenantId, $validated['target_type'], $validated['target_uuid'])) {
            $this->audit->record(
                action: 'lifecycle.deletion_blocked_legal_hold',
                outcome: 'denied',
                targetType: $validated['target_type'],
                targetId: $validated['target_uuid'],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                409,
                'Protected by Active Legal Hold',
                'This record cannot be archived or deleted while an active legal hold is in effect.',
                'legal-hold-active',
            );
        }

        return response()->json([
            'data' => [
                'eligible_for_retention_action' => true,
                'target_type' => $validated['target_type'],
                'target_uuid' => $validated['target_uuid'],
            ],
        ]);
    }
}
