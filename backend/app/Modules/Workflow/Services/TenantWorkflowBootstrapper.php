<?php

declare(strict_types=1);

namespace App\Modules\Workflow\Services;

use App\Modules\Incidents\Models\IncidentCategory;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Workflow\Models\WorkflowStage;
use App\Modules\Workflow\Models\WorkflowTransition;

/**
 * Bootstraps configurable default workflow stages, transitions, and categories
 * for a newly provisioned tenant without hardcoding country-specific terminology.
 */
final class TenantWorkflowBootstrapper
{
    public function bootstrap(Tenant $tenant): void
    {
        $stageSpecs = [
            ['code' => 'draft', 'name' => 'Draft', 'sort_order' => 10, 'is_initial' => true, 'is_terminal' => false, 'sod' => false],
            ['code' => 'submitted', 'name' => 'Submitted', 'sort_order' => 20, 'is_initial' => true, 'is_terminal' => false, 'sod' => false],
            ['code' => 'received', 'name' => 'Received', 'sort_order' => 30, 'is_initial' => false, 'is_terminal' => false, 'sod' => false],
            ['code' => 'initial_review', 'name' => 'Initial Review', 'sort_order' => 40, 'is_initial' => false, 'is_terminal' => false, 'sod' => false],
            ['code' => 'clarification_required', 'name' => 'Additional Information Required', 'sort_order' => 50, 'is_initial' => false, 'is_terminal' => false, 'sod' => false],
            ['code' => 'referred', 'name' => 'Referred', 'sort_order' => 60, 'is_initial' => false, 'is_terminal' => false, 'sod' => false],
            ['code' => 'under_assessment', 'name' => 'Under Assessment', 'sort_order' => 70, 'is_initial' => false, 'is_terminal' => false, 'sod' => false],
            ['code' => 'verified', 'name' => 'Verified', 'sort_order' => 80, 'is_initial' => false, 'is_terminal' => false, 'sod' => true],
            ['code' => 'rejected', 'name' => 'Rejected', 'sort_order' => 90, 'is_initial' => false, 'is_terminal' => true, 'sod' => true],
            ['code' => 'closed', 'name' => 'Closed', 'sort_order' => 100, 'is_initial' => false, 'is_terminal' => true, 'sod' => false],
        ];

        $stages = [];
        foreach ($stageSpecs as $spec) {
            $stages[$spec['code']] = WorkflowStage::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $spec['code']],
                [
                    'name' => $spec['name'],
                    'sort_order' => $spec['sort_order'],
                    'is_initial' => $spec['is_initial'],
                    'is_terminal' => $spec['is_terminal'],
                    'requires_separation_of_duties' => $spec['sod'],
                ],
            );
        }

        $transitions = [
            ['draft', 'submitted', 'submit', 'incidents.create', false],
            ['submitted', 'received', 'receive', 'incidents.review', false],
            ['submitted', 'initial_review', 'review', 'incidents.review', false],
            ['received', 'initial_review', 'review', 'incidents.review', false],
            ['initial_review', 'clarification_required', 'request_clarification', 'incidents.review', true],
            ['clarification_required', 'initial_review', 'resubmit', 'incidents.create', false],
            ['initial_review', 'referred', 'refer', 'incidents.review', true],
            ['initial_review', 'under_assessment', 'assess', 'incidents.review', false],
            ['initial_review', 'verified', 'verify', 'incidents.review', false],
            ['under_assessment', 'verified', 'verify', 'incidents.review', false],
            ['initial_review', 'rejected', 'reject', 'incidents.review', true],
            ['verified', 'closed', 'close', 'incidents.review', false],
            ['closed', 'initial_review', 'reopen', 'incidents.review', true],
        ];

        foreach ($transitions as [$from, $to, $action, $permission, $requiresReason]) {
            WorkflowTransition::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'from_stage_id' => $stages[$from]->id,
                    'to_stage_id' => $stages[$to]->id,
                ],
                [
                    'action_code' => $action,
                    'required_permission' => $permission,
                    'requires_reason' => $requiresReason,
                ],
            );
        }

        $categories = [
            ['code' => 'suspicious_activity', 'name' => 'Suspicious Border-Related Activity', 'audience' => 'both'],
            ['code' => 'suspected_trafficking', 'name' => 'Suspected Trafficking or Smuggling', 'audience' => 'both'],
            ['code' => 'irregular_crossing', 'name' => 'Suspected Irregular Border Crossing', 'audience' => 'both'],
            ['code' => 'infrastructure_damage', 'name' => 'Damage to Border Infrastructure', 'audience' => 'both'],
            ['code' => 'abandoned_items', 'name' => 'Abandoned or Suspicious Items', 'audience' => 'both'],
            ['code' => 'officer_patrol_log', 'name' => 'Officer Patrol Observation', 'audience' => 'officer'],
        ];

        foreach ($categories as $cat) {
            IncidentCategory::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'audience' => $cat['audience'],
                    'is_active' => true,
                ],
            );
        }
    }
}
