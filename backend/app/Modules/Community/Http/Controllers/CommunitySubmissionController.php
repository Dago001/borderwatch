<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Community\Models\CommunityReporter;
use App\Modules\Community\Models\CommunitySubmission;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentCategory;
use App\Modules\Incidents\Models\IncidentRevision;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Workflow\Models\WorkflowStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CommunitySubmissionController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_code' => ['required', 'string', 'max:64'],
            'reporting_mode' => ['required', 'in:identified,confidential,anonymous'],
            'description' => ['required', 'string', 'min:10', 'max:8000'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'administrative_area' => ['sometimes', 'nullable', 'string', 'max:120'],
            'community_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'location_description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'preferred_language' => ['sometimes', 'string', 'max:16'],
            'approximate_occurred_at' => ['sometimes', 'nullable', 'date'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:160'],
        ]);

        $category = IncidentCategory::query()
            ->where('code', $validated['category_code'])
            ->whereIn('audience', ['community', 'both'])
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Community Category',
                'The selected reporting category is not enabled for community submissions in this tenant.',
                'invalid-community-category',
            );
        }

        $tenantId = (int) $this->tenantContext->tenantId();
        $userId = $request->user()?->id;

        $submission = DB::transaction(function () use ($validated, $tenantId, $userId, $category): CommunitySubmission {
            $mode = $validated['reporting_mode'];

            $reporter = CommunityReporter::create([
                'tenant_id' => $tenantId,
                'user_id' => $mode === 'anonymous' ? null : $userId,
                'reporting_mode' => $mode,
                'contact_name_encrypted' => ($mode !== 'anonymous' && ! empty($validated['contact_name']))
                    ? Crypt::encryptString($validated['contact_name']) : null,
                'contact_phone_encrypted' => ($mode !== 'anonymous' && ! empty($validated['contact_phone']))
                    ? Crypt::encryptString($validated['contact_phone']) : null,
                'contact_email_encrypted' => ($mode !== 'anonymous' && ! empty($validated['contact_email']))
                    ? Crypt::encryptString($validated['contact_email']) : null,
                'preferred_language' => $validated['preferred_language'] ?? 'en',
            ]);

            $reference = sprintf(
                'BWC-%s-%s',
                now('UTC')->format('Ymd'),
                strtoupper(Str::random(6)),
            );

            return CommunitySubmission::create([
                'tenant_id' => $tenantId,
                'reference_number' => $reference,
                'reporter_id' => $reporter->id,
                'category_id' => $category->id,
                'verification_status' => 'UNVERIFIED',
                'description' => $validated['description'],
                'country_code' => $validated['country_code'] ?? $this->tenantContext->tenant()?->country?->iso_alpha2,
                'administrative_area' => $validated['administrative_area'] ?? null,
                'community_name' => $validated['community_name'] ?? null,
                'location_description' => $validated['location_description'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'preferred_language' => $validated['preferred_language'] ?? 'en',
                'approximate_occurred_at' => $validated['approximate_occurred_at'] ?? null,
                'received_at' => now('UTC'),
                'public_status_message' => 'Your submission has been received and queued for review.',
            ]);
        });

        $this->audit->record(
            action: 'community.submission_created',
            outcome: 'success',
            targetType: 'community_submission',
            targetId: $submission->uuid,
            context: [
                'reference_number' => $submission->reference_number,
                'reporting_mode' => $validated['reporting_mode'],
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'uuid' => $submission->uuid,
                'reference_number' => $submission->reference_number,
                'verification_status' => $submission->verification_status,
                'public_status_message' => $submission->public_status_message,
                'received_at' => $submission->received_at?->toISOString(),
                'safety_notice' => 'For your safety, do not confront, follow, detain, or investigate suspected persons.',
            ],
        ], 201);
    }

    public function mySubmissions(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $submissions = CommunitySubmission::query()
            ->with('category')
            ->whereHas('reporter', fn ($q) => $q->where('user_id', $userId))
            ->orderByDesc('received_at')
            ->get()
            ->map(fn (CommunitySubmission $s) => [
                'uuid' => $s->uuid,
                'reference_number' => $s->reference_number,
                'category_name' => $s->category?->name,
                'verification_status' => $s->verification_status,
                'public_status_message' => $s->public_status_message,
                'received_at' => $s->received_at?->toISOString(),
            ]);

        return response()->json(['data' => $submissions]);
    }

    /**
     * Separate officer review queue. Never exposes encrypted reporter contact details
     * in queue listings so confidential/anonymous identities remain protected.
     */
    public function queue(Request $request): JsonResponse
    {
        $query = CommunitySubmission::query()
            ->with(['category', 'reporter'])
            ->orderByDesc('received_at');

        if ($status = $request->query('status')) {
            $query->where('verification_status', (string) $status);
        }

        $items = $query->limit(100)->get()->map(fn (CommunitySubmission $s) => [
            'uuid' => $s->uuid,
            'reference_number' => $s->reference_number,
            'category_code' => $s->category?->code,
            'category_name' => $s->category?->name,
            'verification_status' => $s->verification_status,
            'reporting_mode' => $s->reporter?->reporting_mode ?? 'anonymous',
            'description' => $s->description,
            'administrative_area' => $s->administrative_area,
            'community_name' => $s->community_name,
            'location_description' => $s->location_description,
            'preferred_language' => $s->preferred_language,
            'received_at' => $s->received_at?->toISOString(),
            'linked_incident_id' => $s->linked_incident_id,
        ]);

        return response()->json(['data' => $items]);
    }

    public function review(Request $request, string $uuid): JsonResponse
    {
        $submission = CommunitySubmission::query()->with('category')->where('uuid', $uuid)->first();
        if ($submission === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Community Submission Not Found',
                'The requested community submission does not exist within your tenant.',
                'community-submission-not-found',
            );
        }

        $validated = $request->validate([
            'action' => ['required', 'in:acknowledge,request_clarification,refer,accept,close'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'public_status_message' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $action = $validated['action'];
        if ($action === 'close' && empty(trim((string) ($validated['reason'] ?? '')))) {
            return ProblemDetails::response(
                $request,
                422,
                'Closure Reason Required',
                'Closing a community submission requires a documented reason.',
                'closure-reason-required',
            );
        }

        $reviewerId = (int) $request->user()->id;
        $createdIncident = null;

        DB::transaction(function () use ($submission, $action, $validated, $reviewerId, &$createdIncident): void {
            if ($action === 'accept') {
                // Accepting moves into official workflow at initial_review (NEVER auto-verified)
                $initialReviewStage = WorkflowStage::query()
                    ->whereIn('code', ['initial_review', 'submitted'])
                    ->orderByRaw("FIELD(code, 'initial_review', 'submitted')")
                    ->firstOrFail();

                $createdIncident = Incident::create([
                    'tenant_id' => $submission->tenant_id,
                    'reference_number' => sprintf('BW-%s-%s', now('UTC')->format('Ymd'), strtoupper(Str::random(6))),
                    'category_id' => $submission->category_id,
                    'reporting_user_id' => $reviewerId,
                    'current_stage_id' => $initialReviewStage->id,
                    'title' => sprintf('Community Submission %s', $submission->reference_number),
                    'description' => $submission->description,
                    'country_code' => $submission->country_code,
                    'administrative_region' => $submission->administrative_area,
                    'border_area' => $submission->community_name,
                    'location_description' => $submission->location_description,
                    'occurred_at' => $submission->approximate_occurred_at ?? $submission->received_at,
                    'reported_at' => $submission->received_at,
                    'received_at' => now('UTC'),
                    'version' => 1,
                    'is_draft' => false,
                ]);

                IncidentRevision::create([
                    'tenant_id' => $submission->tenant_id,
                    'incident_id' => $createdIncident->id,
                    'version' => 1,
                    'changed_by_user_id' => $reviewerId,
                    'change_reason' => 'Accepted from community submission '.$submission->reference_number,
                    'snapshot' => [
                        'source_community_submission_uuid' => $submission->uuid,
                        'description' => $submission->description,
                    ],
                    'recorded_at' => now('UTC'),
                ]);

                $submission->linked_incident_id = $createdIncident->id;
                $submission->verification_status = 'ACCEPTED';
                $submission->public_status_message = $validated['public_status_message']
                    ?? 'Your report has been accepted for official review.';
            } else {
                $statusMap = [
                    'acknowledge' => 'ACKNOWLEDGED',
                    'request_clarification' => 'CLARIFICATION_REQUESTED',
                    'refer' => 'REFERRED',
                    'close' => 'CLOSED',
                ];
                $submission->verification_status = $statusMap[$action];
                if (! empty($validated['reason'])) {
                    $submission->closure_reason = $validated['reason'];
                }
                if (! empty($validated['public_status_message'])) {
                    $submission->public_status_message = $validated['public_status_message'];
                }
            }

            $submission->reviewed_by_user_id = $reviewerId;
            $submission->save();
        });

        $this->audit->record(
            action: 'community.submission_reviewed',
            outcome: 'success',
            targetType: 'community_submission',
            targetId: $submission->uuid,
            context: [
                'review_action' => $action,
                'verification_status' => $submission->verification_status,
                'linked_incident_uuid' => $createdIncident?->uuid,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'uuid' => $submission->uuid,
                'reference_number' => $submission->reference_number,
                'verification_status' => $submission->verification_status,
                'linked_incident_uuid' => $createdIncident?->uuid,
            ],
        ]);
    }
}
