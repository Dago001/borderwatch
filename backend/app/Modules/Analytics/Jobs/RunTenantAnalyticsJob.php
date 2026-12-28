<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Jobs;

use App\Modules\Analytics\Models\AnalyticalRun;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Process\Process;

/**
 * Tenant-scoped asynchronous queue job that invokes the isolated Python
 * analytical engine on a single-tenant incident snapshot.
 */
final class RunTenantAnalyticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $analyticalRunId,
    ) {}

    public function handle(TenantContext $tenantContext, AuditLogger $audit): void
    {
        $tenant = Tenant::query()->where('id', $this->tenantId)->where('status', 'active')->first();
        if ($tenant === null) {
            return;
        }

        $tenantContext->set($tenant);

        try {
            $run = AnalyticalRun::query()->where('id', $this->analyticalRunId)->first();
            if ($run === null) {
                return;
            }

            $run->forceFill([
                'status' => 'running',
                'started_at' => now('UTC'),
                'error_message' => null,
            ])->save();

            $since = now('UTC')->subDays($run->days_window);

            $records = Incident::query()
                ->with(['category', 'currentStage', 'location'])
                ->where('occurred_at', '>=', $since)
                ->orderByDesc('occurred_at')
                ->limit(1000)
                ->get()
                ->map(fn (Incident $i) => [
                    'tenant_id' => $tenant->uuid,
                    'uuid' => $i->uuid,
                    'reference_number' => $i->reference_number,
                    'category_code' => $i->category?->code ?? 'unknown',
                    'stage_code' => $i->currentStage?->code ?? 'unknown',
                    'title' => $i->title,
                    'description' => $i->description,
                    'border_area' => $i->border_area,
                    'occurred_at' => $i->occurred_at?->toISOString(),
                    'latitude' => $i->location?->latitude,
                    'longitude' => $i->location?->longitude,
                ])
                ->values()
                ->all();

            $payload = [
                'tenant_id' => $tenant->uuid,
                'time_window' => [
                    'from_utc' => $since->toISOString(),
                    'to_utc' => now('UTC')->toISOString(),
                    'days' => $run->days_window,
                ],
                'duplicate_radius_km' => $run->duplicate_radius_km,
                'incidents' => $records,
            ];

            $cliPath = base_path('../analytics/borderwatch_analytics/cli.py');
            $process = new Process(['python3', $cliPath]);
            $process->setInput((string) json_encode($payload));
            $process->setTimeout(20);
            $process->run();

            if (! $process->isSuccessful()) {
                $run->forceFill([
                    'status' => 'failed',
                    'error_message' => trim($process->getErrorOutput()) ?: 'Python analytical process failed.',
                    'completed_at' => now('UTC'),
                ])->save();
                return;
            }

            $decoded = json_decode($process->getOutput(), true);
            if (! is_array($decoded)) {
                $run->forceFill([
                    'status' => 'failed',
                    'error_message' => 'Analytical engine returned malformed JSON.',
                    'completed_at' => now('UTC'),
                ])->save();
                return;
            }

            $run->forceFill([
                'status' => 'completed',
                'result_payload' => $decoded,
                'completed_at' => now('UTC'),
            ])->save();

            $audit->record(
                action: 'analytics.run_completed',
                outcome: 'success',
                targetType: 'analytical_run',
                targetId: $run->uuid,
                context: ['days_window' => $run->days_window, 'incidents_analysed' => count($records)],
                tenantId: $tenant->id,
                actorUserId: $run->requested_by_user_id,
            );
        } finally {
            $tenantContext->clear();
        }
    }
}
