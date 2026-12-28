<?php

declare(strict_types=1);

use App\Modules\Analytics\Http\Controllers\AnalyticsController;
use App\Modules\Analytics\Http\Controllers\DashboardController;
use App\Modules\Audit\Http\Controllers\AuditController;
use App\Modules\Community\Http\Controllers\CommunitySubmissionController;
use App\Modules\Community\Http\Controllers\PublicCommunityController;
use App\Modules\Evidence\Http\Controllers\EvidenceController;
use App\Modules\Geospatial\Http\Controllers\GeospatialController;
use App\Modules\Iam\Http\Controllers\AuthController;
use App\Modules\Iam\Http\Controllers\UserAdminController;
use App\Modules\Incidents\Http\Controllers\IncidentController;
use App\Modules\Lifecycle\Http\Controllers\LifecycleController;
use App\Modules\Tenancy\Http\Controllers\TenancyController;
use App\Modules\Workflow\Http\Controllers\WorkflowReviewController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        $dbStatus = 'ok';
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbStatus = 'unavailable';
        }

        return response()->json([
            'status' => $dbStatus === 'ok' ? 'ok' : 'degraded',
            'timestamp' => now('UTC')->toISOString(),
            'database' => $dbStatus,
        ], $dbStatus === 'ok' ? 200 : 503);
    });

    // Public authentication endpoint: volumetric IP ceiling (60/min for shared NAT posts);
    // per-account, per-account+IP, and IP-failure progressive throttling are enforced in LoginThrottleService.
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:60,1');

    // Public unauthenticated community reporting (gated by tenant policy, honeypot, and throttling)
    Route::post('/public/{tenantCode}/community/submissions', [PublicCommunityController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::get('/public/{tenantCode}/community/status/{referenceNumber}', [PublicCommunityController::class, 'status'])
        ->middleware('throttle:30,1');

    // Authenticated user-scoped endpoints (must be active & non-deleted)
    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        // Allowed even for restricted mfa:setup tokens so privileged users can enroll in MFA
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/mfa/setup', [AuthController::class, 'setupMfa']);
        Route::post('/auth/mfa/confirm', [AuthController::class, 'confirmMfa']);

        // All operational, session-management, and tenant routes require MFA verification when mandated
        Route::middleware(['mfa.verified'])->group(function (): void {
            Route::get('/auth/sessions', [AuthController::class, 'sessions']);
            Route::delete('/auth/sessions/{tokenId}', [AuthController::class, 'revokeSession'])
                ->whereNumber('tokenId');

            // Strictly tenant-isolated operational, administrative & community endpoints
            Route::middleware(['tenant.context'])->group(function (): void {
                Route::get('/tenancy/config', [TenancyController::class, 'showConfig']);
                Route::patch('/tenancy/config', [TenancyController::class, 'updateConfig'])
                    ->middleware('permission:tenancy.config.update');

                Route::get('/tenancy/org-nodes', [TenancyController::class, 'listOrgNodes'])
                    ->middleware('permission:tenancy.org.read');
                Route::post('/tenancy/org-nodes', [TenancyController::class, 'createOrgNode'])
                    ->middleware('permission:tenancy.org.manage');
                Route::get('/tenancy/org-nodes/{uuid}', [TenancyController::class, 'showOrgNode'])
                    ->middleware('permission:tenancy.org.read');

                // Administrative User Provisioning, Suspension & Password Reset
                Route::get('/admin/users', [UserAdminController::class, 'index'])
                    ->middleware('permission:tenancy.org.manage');
                Route::post('/admin/users', [UserAdminController::class, 'store'])
                    ->middleware('permission:tenancy.org.manage');
                Route::patch('/admin/users/{uuid}/status', [UserAdminController::class, 'updateStatus'])
                    ->middleware('permission:tenancy.org.manage');
                Route::post('/admin/users/{uuid}/reset-password', [UserAdminController::class, 'resetPassword'])
                    ->middleware('permission:tenancy.org.manage');

                Route::get('/audit/events', [AuditController::class, 'index'])
                    ->middleware('permission:audit.read');

                // Configurable categories & workflow stages
                Route::get('/categories', [IncidentController::class, 'listCategories']);
                Route::get('/workflow/stages', [WorkflowReviewController::class, 'listStages'])
                    ->middleware('permission:incidents.read');

                // Officer Incident Reporting & Supervisory Review Workflow
                Route::get('/incidents', [IncidentController::class, 'index'])
                    ->middleware('permission:incidents.read');
                Route::post('/incidents', [IncidentController::class, 'store'])
                    ->middleware('permission:incidents.create');
                Route::get('/incidents/{uuid}', [IncidentController::class, 'show'])
                    ->middleware('permission:incidents.read');
                Route::patch('/incidents/{uuid}', [IncidentController::class, 'update'])
                    ->middleware('permission:incidents.create');
                Route::post('/incidents/{uuid}/reviews', [WorkflowReviewController::class, 'transition'])
                    ->middleware('permission:incidents.review');

                // Digital Evidence Management (private storage, SHA-256 integrity, authorised downloads)
                Route::post('/incidents/{uuid}/evidence', [EvidenceController::class, 'storeForIncident'])
                    ->middleware('permission:evidence.upload');
                Route::post('/community/submissions/{uuid}/evidence', [EvidenceController::class, 'storeForCommunitySubmission'])
                    ->middleware('permission:community.submit');
                Route::get('/evidence/{uuid}', [EvidenceController::class, 'show'])
                    ->middleware('permission:incidents.read');
                Route::post('/evidence/{uuid}/verify', [EvidenceController::class, 'verify'])
                    ->middleware('permission:evidence.download');
                Route::get('/evidence/{uuid}/download', [EvidenceController::class, 'download'])
                    ->middleware('permission:evidence.download');

                // Geospatial Services (MySQL 8.4 Spatial SRID 4326 + permission-aware coordinate redaction)
                Route::get('/geospatial/incidents', [GeospatialController::class, 'incidents'])
                    ->middleware('permission:incidents.read');
                Route::get('/geospatial/summary', [GeospatialController::class, 'regionalSummary'])
                    ->middleware('permission:incidents.read');

                // Operational Dashboard & Async Queued Python Analytical Support (advisory only)
                Route::get('/dashboard/summary', [DashboardController::class, 'summary'])
                    ->middleware('permission:incidents.read');
                Route::get('/analytics/summary', [AnalyticsController::class, 'summary'])
                    ->middleware('permission:incidents.review');
                Route::post('/analytics/runs', [AnalyticsController::class, 'dispatchRun'])
                    ->middleware('permission:incidents.review');
                Route::get('/analytics/runs/{uuid}', [AnalyticsController::class, 'showRun'])
                    ->middleware('permission:incidents.review');

                // Data Lifecycle, Retention Policies & Legal Holds
                Route::get('/lifecycle/policies', [LifecycleController::class, 'listPolicies'])
                    ->middleware('permission:tenancy.config.update');
                Route::post('/lifecycle/policies', [LifecycleController::class, 'upsertPolicy'])
                    ->middleware('permission:tenancy.config.update');
                Route::post('/lifecycle/legal-holds', [LifecycleController::class, 'placeLegalHold'])
                    ->middleware('permission:tenancy.config.update');
                Route::post('/lifecycle/check-deletion', [LifecycleController::class, 'checkDeletionEligibility'])
                    ->middleware('permission:tenancy.config.update');

                // Authenticated Community Reporting & UNVERIFIED Review Queue
                Route::post('/community/submissions', [CommunitySubmissionController::class, 'store'])
                    ->middleware(['throttle:15,1', 'permission:community.submit']);
                Route::get('/community/my-submissions', [CommunitySubmissionController::class, 'mySubmissions'])
                    ->middleware('permission:community.submit');
                Route::get('/community/queue', [CommunitySubmissionController::class, 'queue'])
                    ->middleware('permission:community.review');
                Route::post('/community/queue/{uuid}/review', [CommunitySubmissionController::class, 'review'])
                    ->middleware('permission:community.review');
            });
        });
    });
});
