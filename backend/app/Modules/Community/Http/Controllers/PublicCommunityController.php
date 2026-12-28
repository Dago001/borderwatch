<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Community\Models\CommunityReporter;
use App\Modules\Community\Models\CommunitySubmission;
use App\Modules\Incidents\Models\IncidentCategory;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Unauthenticated public community reporting endpoint gated by tenant policy,
 * honeypot anti-abuse detection, duplicate suppression, and strict UNVERIFIED intake.
 * Never exposes internal operational records or reporter identities.
 */
final class PublicCommunityController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, string $tenantCode): JsonResponse
    {
        $tenant = Tenant::query()
            ->where('code', $tenantCode)
            ->where('status', 'active')
            ->first();

        if ($tenant === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Tenant Not Found',
                'The requested reporting portal is not available.',
                'tenant-not-found',
            );
        }

        $config = TenantConfig::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
        $policy = is_array($config?->community_policy) ? $config->community_policy : [];
        $allowPublicAnonymous = (bool) ($policy['allow_anonymous_public'] ?? true);

        if (! $allowPublicAnonymous) {
            return ProblemDetails::response(
                $request,
                403,
                'Public Anonymous Reporting Disabled',
                'This tenant requires authenticated community registration to submit reports.',
                'public-reporting-disabled',
            );
        }

        // Honeypot field check: automated bots filling hidden "website" field are rejected and audited
        if (filled($request->input('website'))) {
            $this->audit->record(
                action: 'community.honeypot_triggered',
                outcome: 'denied',
                targetType: 'tenant',
                targetId: $tenant->uuid,
                context: ['tenant_code' => $tenant->code],
                tenantId: $tenant->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                422,
                'Submission Rejected',
                'Automated or malformed submission detected.',
                'abuse-detected',
            );
        }

        $validated = $request->validate([
            'category_code' => ['required', 'string', 'max:64'],
            'reporting_mode' => ['sometimes', 'in:anonymous,confidential'],
            'description' => ['required', 'string', 'min:10', 'max:8000'],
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

        // Duplicate/spam burst check per IP + tenant + normalized description hash (10 min window)
        $dedupKey = 'bw_pub_comm_'.hash('sha256', $tenant->id.'|'.$request->ip().'|'.strtolower(trim($validated['description'])));
        if (Cache::has($dedupKey)) {
            $this->audit->record(
                action: 'community.duplicate_burst_blocked',
                outcome: 'denied',
                targetType: 'tenant',
                targetId: $tenant->uuid,
                tenantId: $tenant->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                429,
                'Duplicate Submission Detected',
                'An identical report was recently received. Please wait before submitting again.',
                'duplicate-submission',
            );
        }

        $category = IncidentCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('code', $validated['category_code'])
            ->whereIn('audience', ['community', 'both'])
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Community Category',
                'The selected reporting category is not enabled for public community submissions.',
                'invalid-community-category',
            );
        }

        $mode = $validated['reporting_mode'] ?? 'anonymous';

        $submission = DB::transaction(function () use ($tenant, $category, $validated, $mode): CommunitySubmission {
            $reporter = CommunityReporter::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'user_id' => null,
                'reporting_mode' => $mode,
                'contact_name_encrypted' => ($mode === 'confidential' && ! empty($validated['contact_name']))
                    ? Crypt::encryptString($validated['contact_name']) : null,
                'contact_phone_encrypted' => ($mode === 'confidential' && ! empty($validated['contact_phone']))
                    ? Crypt::encryptString($validated['contact_phone']) : null,
                'contact_email_encrypted' => ($mode === 'confidential' && ! empty($validated['contact_email']))
                    ? Crypt::encryptString($validated['contact_email']) : null,
                'preferred_language' => $validated['preferred_language'] ?? 'en',
            ]);

            $reference = sprintf('BWC-%s-%s', now('UTC')->format('Ymd'), strtoupper(Str::random(6)));

            return CommunitySubmission::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'reference_number' => $reference,
                'reporter_id' => $reporter->id,
                'category_id' => $category->id,
                'verification_status' => 'UNVERIFIED',
                'description' => $validated['description'],
                'country_code' => $tenant->country?->iso_alpha2,
                'administrative_area' => $validated['administrative_area'] ?? null,
                'community_name' => $validated['community_name'] ?? null,
                'location_description' => $validated['location_description'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'preferred_language' => $validated['preferred_language'] ?? 'en',
                'approximate_occurred_at' => $validated['approximate_occurred_at'] ?? null,
                'received_at' => now('UTC'),
                'public_status_message' => 'Your report has been received and placed in the UNVERIFIED review queue.',
            ]);
        });

        Cache::put($dedupKey, true, now()->addMinutes(10));

        $this->audit->record(
            action: 'community.public_submission_created',
            outcome: 'success',
            targetType: 'community_submission',
            targetId: $submission->uuid,
            context: [
                'reference_number' => $submission->reference_number,
                'reporting_mode' => $mode,
            ],
            tenantId: $tenant->id,
            request: $request,
        );

        return response()->json([
            'data' => [
                'uuid' => $submission->uuid,
                'reference_number' => $submission->reference_number,
                'verification_status' => 'UNVERIFIED',
                'public_status_message' => $submission->public_status_message,
                'received_at' => $submission->received_at?->toISOString(),
                'safety_notice' => 'For your safety, do not confront, follow, detain, or investigate suspected persons. BORDERWATCH is not an emergency dispatch service.',
            ],
        ], 201);
    }

    public function status(Request $request, string $tenantCode, string $referenceNumber): JsonResponse
    {
        $tenant = Tenant::query()->where('code', $tenantCode)->where('status', 'active')->first();
        if ($tenant === null) {
            return ProblemDetails::response($request, 404, 'Not Found', 'Submission reference not found.', 'not-found');
        }

        $submission = CommunitySubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('reference_number', $referenceNumber)
            ->first();

        if ($submission === null) {
            return ProblemDetails::response($request, 404, 'Not Found', 'Submission reference not found.', 'not-found');
        }

        // Expose ONLY safe permitted tracking status — never description, reporter contacts, or internal notes
        return response()->json([
            'data' => [
                'reference_number' => $submission->reference_number,
                'verification_status' => $submission->verification_status,
                'public_status_message' => $submission->public_status_message,
                'received_at' => $submission->received_at?->toISOString(),
            ],
        ]);
    }
}
