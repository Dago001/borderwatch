<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditEvent;
use Illuminate\Http\JsonResponse;

final class AuditController extends Controller
{
    public function index(): JsonResponse
    {
        $events = AuditEvent::query()
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get()
            ->map(fn (AuditEvent $event) => [
                'uuid' => $event->uuid,
                'action' => $event->action,
                'outcome' => $event->outcome,
                'target_type' => $event->target_type,
                'target_id' => $event->target_id,
                'correlation_id' => $event->correlation_id,
                'occurred_at' => $event->occurred_at?->toISOString(),
                'context' => $event->context,
            ]);

        return response()->json(['data' => $events]);
    }
}
