<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\TenantConfig;

/**
 * Resolves authorised organisational-unit subtrees within the active tenant
 * for ABAC field-officer incident scoping.
 */
final class OrgNodeScopeService
{
    public function isEnforcedForCurrentTenant(): bool
    {
        return (bool) (TenantConfig::query()->value('enforce_org_node_scoping') ?? false);
    }

    /**
     * Returns the node ID plus all descendant org_node IDs within the active tenant.
     *
     * @return list<int>
     */
    public function subtreeIds(int $rootOrgNodeId): array
    {
        $nodes = OrgNode::query()->select(['id', 'parent_id'])->get();
        $childrenByParent = [];
        foreach ($nodes as $node) {
            if ($node->parent_id !== null) {
                $childrenByParent[(int) $node->parent_id][] = (int) $node->id;
            }
        }

        $visited = [];
        $queue = [$rootOrgNodeId];
        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return array_keys($visited);
    }
}
