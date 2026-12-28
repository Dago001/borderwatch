<?php

declare(strict_types=1);

namespace App\Modules\Incidents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentCategory;
use App\Modules\Incidents\Models\IncidentLocation;
use App\Modules\Incidents\Models\IncidentRevision;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Sync\Models\SyncIdempotencyKey;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Workflow\Models\WorkflowStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IncidentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
        private readonly \App\Modules\Tenancy\Services\OrgNodeScopeService $orgScope,
    ) {}

    public function listCategories(): JsonResponse
    {
        $categories = IncidentCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (IncidentCategory $c) => [
                'uuid' => $c->uuid,
                'code' => $c->code,
                'name' => $c->name,
                'description' => $c->description,
                'audience' => $c->audience,
            ]);

        return response()->json(['data' => $categories]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Incident::query()
            ->with(['category', 'currentStage', 'location', 'reportingOrgNode'])
            ->orderByDesc('received_at');

        $this->applyOrgNodeAbac($query, $request);

        if ($stageCode = $request->query('stage')) {
            $query->whereHas('currentStage', fn ($q) => $q->where('code', (string) $stageCode));
        }

        if ($categoryCode = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('code', (string) $categoryCode));
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Incident $i) => $this->formatIncident($i))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $query = Incident::query()
            ->with(['category', 'currentStage', 'location', 'reportingOrgNode', 'revisions', 'reviewActions.fromStage', 'reviewActions.toStage'])
            ->where('uuid', $uuid);

        $this->applyOrgNodeAbac($query, $request);

        $incident = $query->first();

        if ($incident === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Incident Not Found',
                'The requested incident does not exist within your authorised scope.',
                'incident-not-found',
            );
        }

        $payload = $this->formatIncident($incident);
        $payload['revisions'] = $incident->revisions->map(fn (IncidentRevision $r) => [
            'uuid' => $r->uuid,
            'version' => $r->version,
            'change_reason' => $r->change_reason,
            'recorded_at' => $r->recorded_at?->toISOString(),
        ])->values()->all();

        $payload['review_actions'] = $incident->reviewActions->map(fn ($a) => [
            'uuid' => $a->uuid,
            'action_code' => $a->action_code,
            'from_stage' => $a->fromStage?->code,
            'to_stage' => $a->toStage?->code,
            'notes' => $a->notes,
            'recorded_at' => $a->recorded_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $payload]);
    }

    /**
     * When tenant_configs.enforce_org_node_scoping is enabled, officers without
     * incidents.review are restricted to their assigned org_node subtree (or own reports).
     *
     * @param \Illuminate\Database\Eloquent\Builder<Incident> $query
     */
    private function applyOrgNodeAbac($query, Request $request): void
    {
        $membership = $this->tenantContext->membership();
        if ($membership === null || $membership->hasPermission('incidents.review')) {
            return;
        }

        if (! $this->orgScope->isEnforcedForCurrentTenant()) {
            return;
        }

        $userId = (int) $request->user()->id;
        if ($membership->org_node_id === null) {
            $query->where('reporting_user_id', $userId);
            return;
        }

        $allowedNodeIds = $this->orgScope->subtreeIds((int) $membership->org_node_id);
        $query->where(function ($q) use ($allowedNodeIds, $userId): void {
            $q->whereIn('reporting_org_node_id', $allowedNodeIds)
                ->orWhere('reporting_user_id', $userId);
        });
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->tenantId();
        $idempotencyKey = $request->header('Idempotency-Key');

        $validated = $request->validate([
            'client_record_id' => ['sometimes', 'nullable', 'uuid'],
            'category_code' => ['required', 'string', 'max:64'],
            'reporting_org_node_uuid' => ['sometimes', 'nullable', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'],
            'initial_assessment' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'administrative_region' => ['sometimes', 'nullable', 'string', 'max:120'],
            'border_area' => ['sometimes', 'nullable', 'string', 'max:160'],
            'location_description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
            'reported_at' => ['required', 'date'],
            'is_draft' => ['sometimes', 'boolean'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:50000'],
        ]);

        $requestHash = hash('sha256', (string) json_encode($validated));

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $existing = SyncIdempotencyKey::query()
                ->where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    return ProblemDetails::response(
                        $request,
                        409,
                        'Idempotency Key Conflict',
                        'This Idempotency-Key was previously used with a different request payload.',
                        'idempotency-key-conflict',
                    );
                }

                return response()
                    ->json($existing->response_body, $existing->response_status)
                    ->header('X-Idempotent-Replay', 'true');
            }
        }

        $category = IncidentCategory::query()
            ->where('code', $validated['category_code'])
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Incident Category',
                'The specified incident category is not configured for this tenant.',
                'invalid-category',
            );
        }

        $isDraft = (bool) ($validated['is_draft'] ?? false);
        $stageCode = $isDraft ? 'draft' : 'submitted';
        $stage = WorkflowStage::query()->where('code', $stageCode)->first();

        if ($stage === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Workflow Not Configured',
                'Required initial workflow stage is not configured for this tenant.',
                'workflow-not-configured',
            );
        }

        $orgNodeId = $this->tenantContext->membership()?->org_node_id;
        if (! empty($validated['reporting_org_node_uuid'])) {
            $orgNode = OrgNode::query()->where('uuid', $validated['reporting_org_node_uuid'])->first();
            if ($orgNode === null) {
                return ProblemDetails::response(
                    $request,
                    422,
                    'Invalid Organisational Unit',
                    'The specified reporting unit does not belong to your tenant.',
                    'invalid-org-node',
                );
            }
            $orgNodeId = $orgNode->id;
        }

        $userId = (int) $request->user()->id;

        $incident = DB::transaction(function () use ($validated, $tenantId, $category, $stage, $orgNodeId, $userId, $isDraft): Incident {
            $reference = sprintf(
                'BW-%s-%s',
                now('UTC')->format('Ymd'),
                strtoupper(Str::random(6)),
            );

            $incident = Incident::create([
                'tenant_id' => $tenantId,
                'reference_number' => $reference,
                'client_record_id' => $validated['client_record_id'] ?? null,
                'category_id' => $category->id,
                'reporting_org_node_id' => $orgNodeId,
                'reporting_user_id' => $userId,
                'current_stage_id' => $stage->id,
                'title' => $validated['title'],
                'description' => $validated['description'],
                'initial_assessment' => $validated['initial_assessment'] ?? null,
                'country_code' => $validated['country_code'] ?? $this->tenantContext->tenant()?->country?->iso_alpha2,
                'administrative_region' => $validated['administrative_region'] ?? null,
                'border_area' => $validated['border_area'] ?? null,
                'location_description' => $validated['location_description'] ?? null,
                'occurred_at' => $validated['occurred_at'],
                'reported_at' => $validated['reported_at'],
                'received_at' => now('UTC'),
                'version' => 1,
                'is_draft' => $isDraft,
            ]);

            if (isset($validated['latitude'], $validated['longitude'])) {
                $lat = (float) $validated['latitude'];
                $lon = (float) $validated['longitude'];
                $wkt = sprintf('POINT(%.7F %.7F)', $lon, $lat);

                DB::insert(
                    'INSERT INTO incident_locations (tenant_id, incident_id, latitude, longitude, coordinates, accuracy_meters, precision_level, created_at, updated_at) VALUES (?, ?, ?, ?, ST_GeomFromText(?, 4326, \'axis-order=long-lat\'), ?, ?, ?, ?)',
                    [
                        $tenantId,
                        $incident->id,
                        $lat,
                        $lon,
                        $wkt,
                        $validated['accuracy_meters'] ?? null,
                        'exact',
                        now('UTC'),
                        now('UTC'),
                    ],
                );
            }

            IncidentRevision::create([
                'tenant_id' => $tenantId,
                'incident_id' => $incident->id,
                'version' => 1,
                'changed_by_user_id' => $userId,
                'change_reason' => $isDraft ? 'Initial draft created' : 'Initial incident submitted',
                'snapshot' => $this->buildSnapshot($incident),
                'recorded_at' => now('UTC'),
            ]);

            return $incident;
        });

        $incident->load(['category', 'currentStage', 'location', 'reportingOrgNode']);
        $responseBody = ['data' => $this->formatIncident($incident)];

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            SyncIdempotencyKey::create([
                'tenant_id' => $tenantId,
                'idempotency_key' => $idempotencyKey,
                'endpoint' => 'POST /api/v1/incidents',
                'request_hash' => hash('sha256', (string) json_encode($validated)),
                'response_status' => 201,
                'response_body' => $responseBody,
                'created_at' => now('UTC'),
            ]);
        }

        $this->audit->record(
            action: 'incidents.created',
            outcome: 'success',
            targetType: 'incident',
            targetId: $incident->uuid,
            context: [
                'reference_number' => $incident->reference_number,
                'is_draft' => $isDraft,
                'category_code' => $category->code,
            ],
            request: $request,
        );

        return response()->json($responseBody, 201);
    }

    public function update(Request $request, string $uuid): JsonResponse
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

        $userId = (int) $request->user()->id;
        $canReview = $this->tenantContext->membership()?->hasPermission('incidents.review') ?? false;

        if ($incident->reporting_user_id !== $userId && ! $canReview) {
            return ProblemDetails::response(
                $request,
                403,
                'Forbidden',
                'Only the reporting officer or an authorised reviewer may amend this incident.',
                'incident-amendment-forbidden',
            );
        }

        if (in_array($incident->currentStage?->code, ['verified', 'closed', 'rejected'], true)) {
            return ProblemDetails::response(
                $request,
                409,
                'Incident Locked',
                'Verified, closed, or rejected incidents cannot be directly amended. Reopen via the workflow if authorised.',
                'incident-locked',
            );
        }

        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'change_reason' => ['required', 'string', 'max:255'],
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'string', 'max:10000'],
            'initial_assessment' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'border_area' => ['sometimes', 'nullable', 'string', 'max:160'],
            'location_description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ((int) $validated['expected_version'] !== $incident->version) {
            return ProblemDetails::response(
                $request,
                409,
                'Version Conflict',
                sprintf(
                    'Stale update rejected. Current server version is %d, submitted expected_version was %d.',
                    $incident->version,
                    $validated['expected_version'],
                ),
                'version-conflict',
            );
        }

        $userId = (int) $request->user()->id;

        DB::transaction(function () use ($incident, $validated, $userId): void {
            $incident->fill([
                'title' => $validated['title'] ?? $incident->title,
                'description' => $validated['description'] ?? $incident->description,
                'initial_assessment' => array_key_exists('initial_assessment', $validated)
                    ? $validated['initial_assessment']
                    : $incident->initial_assessment,
                'border_area' => array_key_exists('border_area', $validated)
                    ? $validated['border_area']
                    : $incident->border_area,
                'location_description' => array_key_exists('location_description', $validated)
                    ? $validated['location_description']
                    : $incident->location_description,
                'version' => $incident->version + 1,
            ]);
            $incident->save();

            IncidentRevision::create([
                'tenant_id' => $incident->tenant_id,
                'incident_id' => $incident->id,
                'version' => $incident->version,
                'changed_by_user_id' => $userId,
                'change_reason' => $validated['change_reason'],
                'snapshot' => $this->buildSnapshot($incident),
                'recorded_at' => now('UTC'),
            ]);
        });

        $incident->load(['category', 'currentStage', 'location', 'reportingOrgNode']);

        $this->audit->record(
            action: 'incidents.amended',
            outcome: 'success',
            targetType: 'incident',
            targetId: $incident->uuid,
            context: [
                'new_version' => $incident->version,
                'change_reason' => $validated['change_reason'],
            ],
            request: $request,
        );

        return response()->json(['data' => $this->formatIncident($incident)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(Incident $incident): array
    {
        return [
            'title' => $incident->title,
            'description' => $incident->description,
            'initial_assessment' => $incident->initial_assessment,
            'border_area' => $incident->border_area,
            'location_description' => $incident->location_description,
            'current_stage_id' => $incident->current_stage_id,
            'occurred_at' => $incident->occurred_at?->toISOString(),
            'reported_at' => $incident->reported_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatIncident(Incident $incident): array
    {
        return [
            'uuid' => $incident->uuid,
            'reference_number' => $incident->reference_number,
            'client_record_id' => $incident->client_record_id,
            'category_code' => $incident->category?->code,
            'category_name' => $incident->category?->name,
            'stage_code' => $incident->currentStage?->code,
            'stage_name' => $incident->currentStage?->name,
            'title' => $incident->title,
            'description' => $incident->description,
            'initial_assessment' => $incident->initial_assessment,
            'country_code' => $incident->country_code,
            'administrative_region' => $incident->administrative_region,
            'border_area' => $incident->border_area,
            'location_description' => $incident->location_description,
            'location' => $incident->location ? [
                'latitude' => $incident->location->latitude,
                'longitude' => $incident->location->longitude,
                'accuracy_meters' => $incident->location->accuracy_meters,
                'precision_level' => $incident->location->precision_level,
            ] : null,
            'reporting_org_node' => $incident->reportingOrgNode ? [
                'uuid' => $incident->reportingOrgNode->uuid,
                'code' => $incident->reportingOrgNode->code,
                'name' => $incident->reportingOrgNode->name,
            ] : null,
            'occurred_at' => $incident->occurred_at?->toISOString(),
            'reported_at' => $incident->reported_at?->toISOString(),
            'received_at' => $incident->received_at?->toISOString(),
            'version' => $incident->version,
            'is_draft' => $incident->is_draft,
        ];
    }
}
