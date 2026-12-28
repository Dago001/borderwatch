<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Community\Models\CommunitySubmission;
use App\Modules\Evidence\Models\EvidenceItem;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Lifecycle\Models\LegalHold;
use App\Modules\Tenancy\Services\OrgNodeScopeService;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly OrgNodeScopeService $orgScope,
    ) {}

    /**
     * Real database-derived operational metrics only (zero hardcoded/sample statistics).
     * Strictly tenant-scoped and org-node ABAC aware.
     */
    public function summary(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->tenantId();
        $membership = $this->tenantContext->membership();
        $userId = (int) $request->user()->id;
        $canReviewCommunity = $membership?->hasPermission('community.review') ?? false;
        $orgScopingEnforced = $this->orgScope->isEnforcedForCurrentTenant();
        $canViewTenantWide = $membership === null
            || $membership->hasPermission('incidents.review')
            || ! $orgScopingEnforced;

        $subtreeIds = ($membership !== null && $membership->org_node_id !== null)
            ? $this->orgScope->subtreeIds((int) $membership->org_node_id)
            : [];

        $applyIncidentScope = function ($query) use ($canViewTenantWide, $subtreeIds, $userId): void {
            if ($canViewTenantWide) {
                return;
            }
            $query->where(function ($sub) use ($subtreeIds, $userId): void {
                if ($subtreeIds !== []) {
                    $sub->whereIn('incidents.reporting_org_node_id', $subtreeIds)
                        ->orWhere('incidents.reporting_user_id', $userId);
                } else {
                    $sub->where('incidents.reporting_user_id', $userId);
                }
            });
        };

        $incidentQuery = Incident::query();
        $applyIncidentScope($incidentQuery);
        $scopedIncidentCount = $incidentQuery->count();

        if ($canViewTenantWide) {
            $scopedEvidenceCount = EvidenceItem::query()->count();
            $scopedLegalHoldCount = LegalHold::query()->whereNull('released_at')->count();
        } else {
            $scopedIncidentIds = Incident::query();
            $applyIncidentScope($scopedIncidentIds);
            $ids = $scopedIncidentIds->pluck('id');

            $scopedEvidenceCount = $ids->isEmpty()
                ? 0
                : EvidenceItem::query()->whereIn('incident_id', $ids)->count();

            $scopedLegalHoldCount = $ids->isEmpty()
                ? 0
                : LegalHold::query()
                    ->whereNull('released_at')
                    ->where('target_type', 'incident')
                    ->whereIn('target_id', $ids)
                    ->count();
        }

        $byStageQuery = DB::table('incidents')
            ->join('workflow_stages', 'workflow_stages.id', '=', 'incidents.current_stage_id')
            ->where('incidents.tenant_id', $tenantId);
        $applyIncidentScope($byStageQuery);
        $byStage = $byStageQuery
            ->selectRaw('workflow_stages.code AS stage_code, workflow_stages.name AS stage_name, COUNT(*) AS count')
            ->groupBy('workflow_stages.code', 'workflow_stages.name')
            ->get();

        $byCategoryQuery = DB::table('incidents')
            ->join('incident_categories', 'incident_categories.id', '=', 'incidents.category_id')
            ->where('incidents.tenant_id', $tenantId);
        $applyIncidentScope($byCategoryQuery);
        $byCategory = $byCategoryQuery
            ->selectRaw('incident_categories.code AS category_code, incident_categories.name AS category_name, COUNT(*) AS count')
            ->groupBy('incident_categories.code', 'incident_categories.name')
            ->get();

        // When a user is permitted to view tenant-wide totals AND is assigned to an org unit,
        // also compute their authorised unit totals so the UI can distinguish unit vs tenant figures.
        $unitTotals = null;
        if ($canViewTenantWide && $subtreeIds !== []) {
            $unitIncidentIds = Incident::query()
                ->where(function ($sub) use ($subtreeIds, $userId): void {
                    $sub->whereIn('reporting_org_node_id', $subtreeIds)
                        ->orWhere('reporting_user_id', $userId);
                })
                ->pluck('id');

            $unitTotals = [
                'incidents' => $unitIncidentIds->count(),
                'evidence_items' => $unitIncidentIds->isEmpty()
                    ? 0
                    : EvidenceItem::query()->whereIn('incident_id', $unitIncidentIds)->count(),
            ];
        }

        $orgNode = ($membership !== null && $membership->org_node_id !== null)
            ? \App\Modules\Tenancy\Models\OrgNode::query()->find($membership->org_node_id)
            : null;

        return response()->json([
            'data' => [
                'tenant_code' => $this->tenantContext->tenant()?->code,
                'generated_at_utc' => now('UTC')->toISOString(),
                'scope' => $canViewTenantWide ? 'tenant' : 'org_unit',
                'org_node_scoping_enforced' => $orgScopingEnforced,
                'org_node' => $orgNode ? [
                    'uuid' => $orgNode->uuid,
                    'code' => $orgNode->code,
                    'name' => $orgNode->name,
                ] : null,
                'totals' => [
                    'incidents' => $scopedIncidentCount,
                    'evidence_items' => $scopedEvidenceCount,
                    'active_legal_holds' => $scopedLegalHoldCount,
                    'unverified_community_submissions' => $canReviewCommunity
                        ? CommunitySubmission::query()->where('verification_status', 'UNVERIFIED')->count()
                        : null,
                ],
                'unit_totals' => $unitTotals,
                'incidents_by_stage' => $byStage,
                'incidents_by_category' => $byCategory,
            ],
        ]);
    }
}
