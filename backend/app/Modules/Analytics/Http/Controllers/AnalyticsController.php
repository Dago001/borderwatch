<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Jobs\RunTenantAnalyticsJob;
use App\Modules\Analytics\Models\AnalyticalRun;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AnalyticsController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Dispatches a tenant-scoped asynchronous Laravel queue job to run the isolated
     * Python analytical engine without blocking transactional HTTP threads.
     */
    public function dispatchRun(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'duplicate_radius_km' => ['sometimes', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $tenant = $this->tenantContext->tenant();
        $run = AnalyticalRun::create([
            'tenant_id' => $tenant->id,
            'requested_by_user_id' => (int) $request->user()->id,
            'status' => 'queued',
            'days_window' => (int) ($validated['days'] ?? 30),
            'duplicate_radius_km' => (float) ($validated['duplicate_radius_km'] ?? 5.0),
        ]);

        RunTenantAnalyticsJob::dispatch($tenant->id, $run->id);

        $this->audit->record(
            action: 'analytics.run_queued',
            outcome: 'success',
            targetType: 'analytical_run',
            targetId: $run->uuid,
            context: ['days_window' => $run->days_window],
            request: $request,
        );

        $run->refresh();

        return response()->json([
            'data' => $this->formatRun($run),
        ], 202);
    }

    public function showRun(Request $request, string $uuid): JsonResponse
    {
        $run = AnalyticalRun::query()->where('uuid', $uuid)->first();
        if ($run === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Analytical Run Not Found',
                'The requested analytical run does not exist within your tenant.',
                'analytical-run-not-found',
            );
        }

        return response()->json(['data' => $this->formatRun($run)]);
    }

    /**
     * Convenience summary endpoint executing via the tenant-scoped job pipeline.
     */
    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'duplicate_radius_km' => ['sometimes', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $tenant = $this->tenantContext->tenant();
        $run = AnalyticalRun::create([
            'tenant_id' => $tenant->id,
            'requested_by_user_id' => (int) $request->user()->id,
            'status' => 'queued',
            'days_window' => (int) ($validated['days'] ?? 30),
            'duplicate_radius_km' => (float) ($validated['duplicate_radius_km'] ?? 5.0),
        ]);

        RunTenantAnalyticsJob::dispatchSync($tenant->id, $run->id);
        $run->refresh();

        if ($run->status !== 'completed' || ! is_array($run->result_payload)) {
            return ProblemDetails::response(
                $request,
                502,
                'Analytical Engine Error',
                $run->error_message ?? 'The isolated analytical service could not process this tenant snapshot.',
                'analytics-engine-error',
            );
        }

        return response()->json(['data' => $run->result_payload]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRun(AnalyticalRun $run): array
    {
        return [
            'uuid' => $run->uuid,
            'status' => $run->status,
            'days_window' => $run->days_window,
            'duplicate_radius_km' => $run->duplicate_radius_km,
            'result' => $run->result_payload,
            'error_message' => $run->error_message,
            'started_at' => $run->started_at?->toISOString(),
            'completed_at' => $run->completed_at?->toISOString(),
        ];
    }
}
