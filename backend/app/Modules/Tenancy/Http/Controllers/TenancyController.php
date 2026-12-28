<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\TenantConfig;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TenancyController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function showConfig(): JsonResponse
    {
        $tenant = $this->tenantContext->tenant();
        $config = TenantConfig::query()->first();

        return response()->json([
            'data' => [
                'tenant_uuid' => $tenant?->uuid,
                'tenant_code' => $tenant?->code,
                'tenant_name' => $tenant?->name,
                'deployment_model' => $tenant?->deployment_model,
                'data_residency_region' => $tenant?->data_residency_region,
                'theme_key' => $config?->theme_key ?? 'default',
                'institution_name' => $config?->institution_name ?? 'BORDERWATCH',
                'primary_color_hex' => $config?->primary_color_hex ?? '#1B365D',
                'default_locale' => $config?->default_locale ?? 'en',
                'supported_locales' => $config?->supported_locales ?? ['en'],
                'timezone' => $config?->timezone ?? 'UTC',
                'terminology' => $config?->terminology ?? [],
                'is_official_government_deployment' => (bool) ($config?->is_official_government_deployment ?? false),
                'enforce_org_node_scoping' => (bool) ($config?->enforce_org_node_scoping ?? false),
                'community_policy' => $config?->community_policy ?? ['allow_anonymous_public' => true],
                'pilot_notice' => $config?->pilot_notice,
            ],
        ]);
    }

    public function updateConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme_key' => ['sometimes', 'string', 'max:64'],
            'institution_name' => ['sometimes', 'string', 'max:160'],
            'primary_color_hex' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'default_locale' => ['sometimes', 'string', 'max:16'],
            'supported_locales' => ['sometimes', 'array', 'min:1'],
            'supported_locales.*' => ['string', 'max:16'],
            'timezone' => ['sometimes', 'timezone'],
            'terminology' => ['sometimes', 'array'],
            'enforce_org_node_scoping' => ['sometimes', 'boolean'],
            'community_policy' => ['sometimes', 'array'],
        ]);

        $config = TenantConfig::query()->firstOrFail();
        $config->fill($validated);
        $config->save();

        $this->audit->record(
            action: 'tenancy.config_updated',
            outcome: 'success',
            targetType: 'tenant_config',
            targetId: (string) $this->tenantContext->tenant()?->uuid,
            context: ['updated_fields' => array_keys($validated)],
            request: $request,
        );

        return $this->showConfig();
    }

    public function listOrgNodes(): JsonResponse
    {
        $nodes = OrgNode::query()
            ->orderBy('node_type')
            ->orderBy('name')
            ->get()
            ->map(fn (OrgNode $node) => $this->formatOrgNode($node));

        return response()->json(['data' => $nodes]);
    }

    public function showOrgNode(Request $request, string $uuid): JsonResponse
    {
        $node = OrgNode::query()->where('uuid', $uuid)->first();

        if ($node === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Organisational Unit Not Found',
                'The requested organisational unit does not exist within your tenant.',
                'org-node-not-found',
            );
        }

        return response()->json(['data' => $this->formatOrgNode($node)]);
    }

    public function createOrgNode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_uuid' => ['sometimes', 'nullable', 'uuid'],
            'node_type' => ['required', 'string', 'in:organisation,agency,department,command,unit,border_post'],
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        $parentId = null;
        if (! empty($validated['parent_uuid'])) {
            $parent = OrgNode::query()->where('uuid', $validated['parent_uuid'])->first();
            if ($parent === null) {
                return ProblemDetails::response(
                    $request,
                    422,
                    'Invalid Parent Unit',
                    'The specified parent unit does not exist within your tenant.',
                    'invalid-parent-org-node',
                );
            }
            $parentId = $parent->id;
        }

        $node = OrgNode::create([
            'parent_id' => $parentId,
            'node_type' => $validated['node_type'],
            'code' => $validated['code'],
            'name' => $validated['name'],
            'metadata' => $validated['metadata'] ?? null,
        ]);

        $this->audit->record(
            action: 'tenancy.org_node_created',
            outcome: 'success',
            targetType: 'org_node',
            targetId: $node->uuid,
            context: ['node_type' => $node->node_type, 'code' => $node->code],
            request: $request,
        );

        return response()->json(['data' => $this->formatOrgNode($node)], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrgNode(OrgNode $node): array
    {
        return [
            'uuid' => $node->uuid,
            'node_type' => $node->node_type,
            'code' => $node->code,
            'name' => $node->name,
            'status' => $node->status,
            'parent_id' => $node->parent_id,
            'metadata' => $node->metadata,
            'created_at' => $node->created_at?->toISOString(),
        ];
    }
}
