<?php

declare(strict_types=1);

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Workflow\Models\ReviewAction;
use App\Modules\Workflow\Models\WorkflowStage;
use App\Modules\Workflow\Models\WorkflowTransition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkflowReviewController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function listStages(): JsonResponse
    {
        $stages = WorkflowStage::query()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (WorkflowStage $s) => [
                'uuid' => $s->uuid,
                'code' => $s->code,
                'name' => $s->name,
                'sort_order' => $s->sort_order,
                'is_initial' => $s->is_initial,
                'is_terminal' => $s->is_terminal,
                'requires_separation_of_duties' => $s->requires_separation_of_duties,
            ]);

        return response()->json(['data' => $stages]);
    }

    public function transition(Request $request, string $uuid): JsonResponse
    {
        $incident = Incident::query()->with('currentStage')->where('uuid', $uuid)->first();
        if ($incident === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Incident Not Found',
                'The requested incident does not exist within your tenant.',
                'incident-not-found',
            );
        }

        $validated = $request->validate([
            'to_stage_code' => ['required', 'string', 'max:64'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $targetStage = WorkflowStage::query()->where('code', $validated['to_stage_code'])->first();
        if ($targetStage === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Workflow Stage',
                'The target workflow stage is not configured for this tenant.',
                'invalid-workflow-stage',
            );
        }

        $transition = WorkflowTransition::query()
            ->where('from_stage_id', $incident->current_stage_id)
            ->where('to_stage_id', $targetStage->id)
            ->first();

        if ($transition === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Workflow Transition Not Permitted',
                sprintf(
                    'Transition from "%s" to "%s" is not allowed by this tenant\'s workflow configuration.',
                    $incident->currentStage?->code,
                    $targetStage->code,
                ),
                'workflow-transition-denied',
            );
        }

        if (! ($this->tenantContext->membership()?->hasPermission($transition->required_permission) ?? false)) {
            return ProblemDetails::response(
                $request,
                403,
                'Forbidden',
                'You do not have the required permission for this workflow transition.',
                'workflow-permission-denied',
            );
        }

        if ($transition->requires_reason && empty(trim((string) ($validated['notes'] ?? '')))) {
            return ProblemDetails::response(
                $request,
                422,
                'Review Reason Required',
                'A documented reason in "notes" is required for this workflow transition.',
                'review-reason-required',
            );
        }

        $reviewerId = (int) $request->user()->id;

        // Enforce Separation of Duties when configured on the target stage
        if ($targetStage->requires_separation_of_duties && $incident->reporting_user_id === $reviewerId) {
            $this->audit->record(
                action: 'workflow.separation_of_duties_blocked',
                outcome: 'denied',
                targetType: 'incident',
                targetId: $incident->uuid,
                context: ['target_stage' => $targetStage->code],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                403,
                'Separation of Duties Violation',
                'The reporting officer cannot independently verify or reject their own incident report.',
                'separation-of-duties',
            );
        }

        $reviewAction = DB::transaction(function () use ($incident, $targetStage, $transition, $reviewerId, $validated): ReviewAction {
            $fromStageId = $incident->current_stage_id;

            $action = ReviewAction::create([
                'tenant_id' => $incident->tenant_id,
                'incident_id' => $incident->id,
                'reviewer_user_id' => $reviewerId,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $targetStage->id,
                'action_code' => $transition->action_code,
                'notes' => $validated['notes'] ?? null,
                'recorded_at' => now('UTC'),
            ]);

            $incident->forceFill([
                'current_stage_id' => $targetStage->id,
                'is_draft' => $targetStage->code === 'draft',
                'version' => $incident->version + 1,
            ])->save();

            return $action;
        });

        $this->audit->record(
            action: 'workflow.transition_applied',
            outcome: 'success',
            targetType: 'incident',
            targetId: $incident->uuid,
            context: [
                'action_code' => $transition->action_code,
                'to_stage' => $targetStage->code,
                'review_action_uuid' => $reviewAction->uuid,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'review_action_uuid' => $reviewAction->uuid,
                'incident_uuid' => $incident->uuid,
                'action_code' => $reviewAction->action_code,
                'to_stage_code' => $targetStage->code,
                'notes' => $reviewAction->notes,
                'recorded_at' => $reviewAction->recorded_at?->toISOString(),
            ],
        ], 201);
    }
}
