<?php

declare(strict_types=1);

namespace App\Modules\Evidence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Evidence\Models\EvidenceCustodyEvent;
use App\Modules\Evidence\Models\EvidenceHash;
use App\Modules\Evidence\Models\EvidenceItem;
use App\Modules\Evidence\Services\MalwareScannerService;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EvidenceController extends Controller
{
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
        'video/mp4',
        'text/plain',
    ];

    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'sh', 'bash', 'exe', 'dll', 'bat', 'cmd',
        'js', 'mjs', 'html', 'htm', 'svg', 'jsp', 'asp', 'aspx', 'py', 'rb',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
        private readonly MalwareScannerService $malwareScanner,
    ) {}

    public function storeForIncident(Request $request, string $incidentUuid): JsonResponse
    {
        $incident = Incident::query()->where('uuid', $incidentUuid)->first();
        if ($incident === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Incident Not Found',
                'The target incident does not exist within your tenant.',
                'incident-not-found',
            );
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:25600'], // 25 MB max
            'source_declaration' => ['sometimes', 'string', 'max:255'],
            'client_sha256' => ['sometimes', 'nullable', 'regex:/^[a-fA-F0-9]{64}$/'],
            'capture_metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $rejectionReason = $this->inspectUploadSafety($file);
        if ($rejectionReason !== null) {
            $this->audit->record(
                action: 'evidence.malicious_upload_rejected',
                outcome: 'denied',
                targetType: 'incident',
                targetId: $incident->uuid,
                context: [
                    'original_filename' => $file->getClientOriginalName(),
                    'reason' => $rejectionReason,
                ],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                422,
                'Upload Rejected',
                $rejectionReason,
                'malicious-upload-rejected',
            );
        }

        $realPath = $file->getRealPath();
        if ($scanError = $this->enforceMalwareScan($request, $realPath, 'incident', $incident->uuid, $file->getClientOriginalName())) {
            return $scanError;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        $serverSha256 = (string) hash_file('sha256', $realPath);
        $fileSize = (int) $file->getSize();

        $tenant = $this->tenantContext->tenant();
        $tenantId = (int) $tenant->id;
        $evidenceUuid = (string) Str::uuid();
        $storagePath = sprintf('tenants/%s/evidence/%s/original', $tenant->uuid, $evidenceUuid);
        $userId = (int) $request->user()->id;

        // Stream original untouched bytes into private non-web-accessible storage
        $storageDir = sprintf('tenants/%s/evidence/%s', $tenant->uuid, $evidenceUuid);
        $storagePath = $storageDir.'/original';
        Storage::disk('evidence_private')->putFileAs($storageDir, $file, 'original');

        try {
            $item = DB::transaction(function () use (
                $evidenceUuid,
                $tenantId,
                $incident,
                $userId,
                $file,
                $detectedMime,
                $fileSize,
                $storagePath,
                $validated,
                $serverSha256,
            ): EvidenceItem {
                $reference = sprintf('BWE-%s-%s', now('UTC')->format('Ymd'), strtoupper(Str::random(6)));

                $item = EvidenceItem::create([
                    'uuid' => $evidenceUuid,
                    'tenant_id' => $tenantId,
                    'evidence_reference' => $reference,
                    'incident_id' => $incident->id,
                    'uploaded_by_user_id' => $userId,
                    'original_filename' => substr($file->getClientOriginalName(), 0, 255),
                    'declared_mime_type' => $file->getClientMimeType(),
                    'detected_mime_type' => $detectedMime,
                    'file_size_bytes' => $fileSize,
                    'storage_disk' => 'evidence_private',
                    'storage_path' => $storagePath,
                    'source_declaration' => $validated['source_declaration'] ?? 'officer_capture',
                    'client_sha256' => isset($validated['client_sha256']) ? strtolower($validated['client_sha256']) : null,
                    'server_sha256' => $serverSha256,
                    'capture_metadata' => $validated['capture_metadata'] ?? null,
                    'review_status' => 'received',
                    'received_at' => now('UTC'),
                ]);

                EvidenceHash::create([
                    'tenant_id' => $tenantId,
                    'evidence_item_id' => $item->id,
                    'algorithm' => 'SHA-256',
                    'hash_value' => $serverSha256,
                    'verification_result' => 'initial',
                    'calculated_by_user_id' => $userId,
                    'calculated_at' => now('UTC'),
                ]);

                EvidenceCustodyEvent::create([
                    'tenant_id' => $tenantId,
                    'evidence_item_id' => $item->id,
                    'event_type' => 'received',
                    'actor_user_id' => $userId,
                    'notes' => 'Original file stored untouched and hashed with SHA-256 upon server receipt.',
                    'metadata' => [
                        'detected_mime_type' => $detectedMime,
                        'file_size_bytes' => $fileSize,
                        'client_hash_matched' => isset($validated['client_sha256'])
                            ? hash_equals(strtolower($validated['client_sha256']), $serverSha256)
                            : null,
                    ],
                    'recorded_at' => now('UTC'),
                ]);

                return $item;
            });
        } catch (\Throwable $e) {
            Storage::disk('evidence_private')->delete($storagePath);
            throw $e;
        }

        $this->audit->record(
            action: 'evidence.uploaded',
            outcome: 'success',
            targetType: 'evidence_item',
            targetId: $item->uuid,
            context: [
                'evidence_reference' => $item->evidence_reference,
                'incident_uuid' => $incident->uuid,
                'server_sha256' => $serverSha256,
            ],
            request: $request,
        );

        return response()->json(['data' => $this->formatItem($item)], 201);
    }

    public function storeForCommunitySubmission(Request $request, string $submissionUuid): JsonResponse
    {
        $submission = \App\Modules\Community\Models\CommunitySubmission::query()
            ->where('uuid', $submissionUuid)
            ->first();

        if ($submission === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Community Submission Not Found',
                'The target community submission does not exist within your tenant.',
                'community-submission-not-found',
            );
        }

        $request->validate([
            'file' => ['required', 'file', 'max:25600'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $rejectionReason = $this->inspectUploadSafety($file);
        if ($rejectionReason !== null) {
            $this->audit->record(
                action: 'evidence.malicious_upload_rejected',
                outcome: 'denied',
                targetType: 'community_submission',
                targetId: $submission->uuid,
                context: ['reason' => $rejectionReason],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                422,
                'Upload Rejected',
                $rejectionReason,
                'malicious-upload-rejected',
            );
        }

        $realPath = $file->getRealPath();
        if ($scanError = $this->enforceMalwareScan($request, $realPath, 'community_submission', $submission->uuid, $file->getClientOriginalName())) {
            return $scanError;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        $serverSha256 = (string) hash_file('sha256', $realPath);
        $fileSize = (int) $file->getSize();

        $tenant = $this->tenantContext->tenant();
        $tenantId = (int) $tenant->id;
        $evidenceUuid = (string) Str::uuid();
        $storageDir = sprintf('tenants/%s/evidence/%s', $tenant->uuid, $evidenceUuid);
        $storagePath = $storageDir.'/original';
        $userId = (int) $request->user()->id;

        Storage::disk('evidence_private')->putFileAs($storageDir, $file, 'original');

        try {
            $item = DB::transaction(function () use (
                $evidenceUuid,
                $tenantId,
                $submission,
                $userId,
                $file,
                $detectedMime,
                $fileSize,
                $storagePath,
                $serverSha256,
            ): EvidenceItem {
                $reference = sprintf('BWE-%s-%s', now('UTC')->format('Ymd'), strtoupper(Str::random(6)));

                $item = EvidenceItem::create([
                    'uuid' => $evidenceUuid,
                    'tenant_id' => $tenantId,
                    'evidence_reference' => $reference,
                    'community_submission_id' => $submission->id,
                    'uploaded_by_user_id' => $userId,
                    'original_filename' => substr($file->getClientOriginalName(), 0, 255),
                    'declared_mime_type' => $file->getClientMimeType(),
                    'detected_mime_type' => $detectedMime,
                    'file_size_bytes' => $fileSize,
                    'storage_disk' => 'evidence_private',
                    'storage_path' => $storagePath,
                    'source_declaration' => 'community_submission',
                    'server_sha256' => $serverSha256,
                    'review_status' => 'received',
                    'received_at' => now('UTC'),
                ]);

                EvidenceHash::create([
                    'tenant_id' => $tenantId,
                    'evidence_item_id' => $item->id,
                    'algorithm' => 'SHA-256',
                    'hash_value' => $serverSha256,
                    'verification_result' => 'initial',
                    'calculated_by_user_id' => $userId,
                    'calculated_at' => now('UTC'),
                ]);

                EvidenceCustodyEvent::create([
                    'tenant_id' => $tenantId,
                    'evidence_item_id' => $item->id,
                    'event_type' => 'received',
                    'actor_user_id' => $userId,
                    'notes' => 'Community submission attachment preserved untouched and hashed with SHA-256.',
                    'recorded_at' => now('UTC'),
                ]);

                return $item;
            });
        } catch (\Throwable $e) {
            Storage::disk('evidence_private')->delete($storagePath);
            throw $e;
        }

        $this->audit->record(
            action: 'evidence.community_attachment_uploaded',
            outcome: 'success',
            targetType: 'evidence_item',
            targetId: $item->uuid,
            context: ['community_submission_uuid' => $submission->uuid, 'server_sha256' => $serverSha256],
            request: $request,
        );

        return response()->json(['data' => $this->formatItem($item)], 201);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $item = EvidenceItem::query()
            ->with(['hashes', 'custodyEvents'])
            ->where('uuid', $uuid)
            ->first();

        if ($item === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Evidence Not Found',
                'The requested evidence record does not exist within your tenant.',
                'evidence-not-found',
            );
        }

        $payload = $this->formatItem($item);
        $payload['hashes'] = $item->hashes->map(fn (EvidenceHash $h) => [
            'uuid' => $h->uuid,
            'algorithm' => $h->algorithm,
            'hash_value' => $h->hash_value,
            'verification_result' => $h->verification_result,
            'calculated_at' => $h->calculated_at?->toISOString(),
        ])->values()->all();

        $payload['custody_events'] = $item->custodyEvents->map(fn (EvidenceCustodyEvent $e) => [
            'uuid' => $e->uuid,
            'event_type' => $e->event_type,
            'notes' => $e->notes,
            'recorded_at' => $e->recorded_at?->toISOString(),
        ])->values()->all();

        return response()->json(['data' => $payload]);
    }

    public function verify(Request $request, string $uuid): JsonResponse
    {
        $item = EvidenceItem::query()->where('uuid', $uuid)->first();
        if ($item === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Evidence Not Found',
                'The requested evidence record does not exist within your tenant.',
                'evidence-not-found',
            );
        }

        $disk = Storage::disk($item->storage_disk);
        if (! $disk->exists($item->storage_path)) {
            return ProblemDetails::response(
                $request,
                409,
                'Evidence File Missing',
                'The stored original evidence object could not be located.',
                'evidence-missing',
            );
        }

        $stream = $disk->readStream($item->storage_path);
        if ($stream === false) {
            return ProblemDetails::response(
                $request,
                409,
                'Evidence Stream Error',
                'Could not open stored evidence object for integrity verification.',
                'evidence-stream-error',
            );
        }
        $hashCtx = hash_init('sha256');
        hash_update_stream($hashCtx, $stream);
        fclose($stream);
        $recalculated = hash_final($hashCtx);
        $matched = hash_equals($item->server_sha256, $recalculated);
        $userId = (int) $request->user()->id;

        EvidenceHash::create([
            'tenant_id' => $item->tenant_id,
            'evidence_item_id' => $item->id,
            'algorithm' => 'SHA-256',
            'hash_value' => $recalculated,
            'verification_result' => $matched ? 'match' : 'mismatch',
            'calculated_by_user_id' => $userId,
            'calculated_at' => now('UTC'),
        ]);

        EvidenceCustodyEvent::create([
            'tenant_id' => $item->tenant_id,
            'evidence_item_id' => $item->id,
            'event_type' => $matched ? 'verified' : 'tamper_detected',
            'actor_user_id' => $userId,
            'notes' => $matched
                ? 'Re-calculated SHA-256 matches original receipt hash.'
                : 'ALERT: Re-calculated SHA-256 does NOT match original receipt hash.',
            'metadata' => [
                'expected_sha256' => $item->server_sha256,
                'actual_sha256' => $recalculated,
            ],
            'recorded_at' => now('UTC'),
        ]);

        $this->audit->record(
            action: $matched ? 'evidence.integrity_verified' : 'evidence.integrity_mismatch',
            outcome: $matched ? 'success' : 'failure',
            targetType: 'evidence_item',
            targetId: $item->uuid,
            context: [
                'expected_sha256' => $item->server_sha256,
                'actual_sha256' => $recalculated,
            ],
            request: $request,
        );

        if (! $matched) {
            return ProblemDetails::response(
                $request,
                409,
                'Evidence Integrity Mismatch',
                'The stored evidence file failed SHA-256 comparison against its original receipt hash.',
                'evidence-integrity-mismatch',
            );
        }

        return response()->json([
            'data' => [
                'uuid' => $item->uuid,
                'evidence_reference' => $item->evidence_reference,
                'integrity_status' => 'verified',
                'algorithm' => 'SHA-256',
                'server_sha256' => $item->server_sha256,
                'verified_sha256' => $recalculated,
                'note' => 'Hash match proves byte-level consistency with the file received by the server; it does not independently establish legal admissibility.',
            ],
        ]);
    }

    public function download(Request $request, string $uuid): StreamedResponse|JsonResponse
    {
        $item = EvidenceItem::query()->where('uuid', $uuid)->first();
        if ($item === null) {
            return ProblemDetails::response(
                $request,
                404,
                'Evidence Not Found',
                'The requested evidence record does not exist within your tenant.',
                'evidence-not-found',
            );
        }

        $disk = Storage::disk($item->storage_disk);
        if (! $disk->exists($item->storage_path)) {
            return ProblemDetails::response(
                $request,
                409,
                'Evidence File Missing',
                'The stored original evidence object could not be located.',
                'evidence-missing',
            );
        }

        $checkStream = $disk->readStream($item->storage_path);
        if ($checkStream === false) {
            return ProblemDetails::response(
                $request,
                409,
                'Evidence Stream Error',
                'Could not open stored evidence object for download verification.',
                'evidence-stream-error',
            );
        }
        $hashCtx = hash_init('sha256');
        hash_update_stream($hashCtx, $checkStream);
        fclose($checkStream);
        $recalculated = hash_final($hashCtx);

        if (! hash_equals($item->server_sha256, $recalculated)) {
            $this->audit->record(
                action: 'evidence.download_blocked_integrity_mismatch',
                outcome: 'failure',
                targetType: 'evidence_item',
                targetId: $item->uuid,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                409,
                'Evidence Integrity Mismatch',
                'Download blocked because stored file failed SHA-256 integrity verification.',
                'evidence-integrity-mismatch',
            );
        }

        $userId = (int) $request->user()->id;

        EvidenceCustodyEvent::create([
            'tenant_id' => $item->tenant_id,
            'evidence_item_id' => $item->id,
            'event_type' => 'downloaded',
            'actor_user_id' => $userId,
            'notes' => 'Authorised evidence download verified against SHA-256.',
            'recorded_at' => now('UTC'),
        ]);

        $this->audit->record(
            action: 'evidence.downloaded',
            outcome: 'success',
            targetType: 'evidence_item',
            targetId: $item->uuid,
            context: ['evidence_reference' => $item->evidence_reference],
            request: $request,
        );

        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $item->original_filename) ?: 'evidence.bin';

        return response()->streamDownload(
            function () use ($disk, $item): void {
                $outStream = $disk->readStream($item->storage_path);
                if ($outStream !== false) {
                    fpassthru($outStream);
                    fclose($outStream);
                }
            },
            $safeFilename,
            [
                'Content-Type' => $item->detected_mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'X-Evidence-SHA256' => $item->server_sha256,
            ],
        );
    }

    private function inspectUploadSafety(UploadedFile $file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
            return sprintf('File extension ".%s" is prohibited for security reasons.', $ext);
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            return 'Uploaded file could not be read for inspection.';
        }

        $header = (string) file_get_contents($realPath, false, null, 0, 512);
        $lowerHeader = strtolower($header);
        if (
            str_contains($lowerHeader, '<?php')
            || str_contains($lowerHeader, '<script')
            || str_starts_with($header, '#!/')
            || str_starts_with($header, "\x7fELF")
            || str_starts_with($header, 'MZ')
        ) {
            return 'File content contains prohibited executable or script signatures.';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        if (! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            return sprintf('Detected media type "%s" is not permitted for evidence uploads.', $detectedMime);
        }

        return null;
    }

    private function enforceMalwareScan(
        Request $request,
        string $realPath,
        string $targetType,
        string $targetUuid,
        string $originalFilename,
    ): ?JsonResponse {
        $result = $this->malwareScanner->scanFile($realPath);

        if ($result['status'] === 'infected') {
            $this->audit->record(
                action: 'evidence.malware_detected',
                outcome: 'denied',
                targetType: $targetType,
                targetId: $targetUuid,
                context: [
                    'original_filename' => $originalFilename,
                    'engine' => $result['engine'],
                    'signature' => $result['signature'],
                ],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                422,
                'Malware Detected',
                'The uploaded file failed malware inspection and was rejected before storage.',
                'malware-detected',
            );
        }

        if ($result['status'] === 'unavailable' && (bool) config('evidence.fail_closed', true)) {
            $this->audit->record(
                action: 'evidence.malware_scanner_unavailable',
                outcome: 'failure',
                targetType: $targetType,
                targetId: $targetUuid,
                context: [
                    'original_filename' => $originalFilename,
                    'engine' => $result['engine'],
                    'detail' => $result['detail'],
                ],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                503,
                'Malware Scanner Unavailable',
                'Evidence uploads are temporarily suspended because the malware scanning service is unavailable.',
                'malware-scanner-unavailable',
            );
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatItem(EvidenceItem $item): array
    {
        return [
            'uuid' => $item->uuid,
            'evidence_reference' => $item->evidence_reference,
            'original_filename' => $item->original_filename,
            'detected_mime_type' => $item->detected_mime_type,
            'file_size_bytes' => $item->file_size_bytes,
            'source_declaration' => $item->source_declaration,
            'client_sha256' => $item->client_sha256,
            'server_sha256' => $item->server_sha256,
            'review_status' => $item->review_status,
            'received_at' => $item->received_at?->toISOString(),
        ];
    }
}
