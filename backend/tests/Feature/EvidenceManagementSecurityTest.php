<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Evidence\Models\EvidenceCustodyEvent;
use App\Modules\Evidence\Models\EvidenceItem;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Workflow\Services\TenantWorkflowBootstrapper;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class EvidenceManagementSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $fieldOfficerA;

    private User $custodianA;

    private User $custodianB;

    private string $incidentUuidA;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('evidence_private');
        $this->seed(RbacSeeder::class);

        $this->tenantA = Tenant::create(['code' => 'ng-pilot', 'name' => 'Nigeria Pilot Tenant']);
        $this->tenantB = Tenant::create(['code' => 'other-tenant', 'name' => 'Other Country Tenant']);

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($this->tenantA);
        $bootstrapper->bootstrap($this->tenantB);

        $fieldRole = Role::where('slug', 'field_officer')->firstOrFail();
        $custodianRole = Role::where('slug', 'evidence_custodian')->firstOrFail();

        $this->fieldOfficerA = User::create([
            'name' => 'Field Officer A',
            'email' => 'field-ev-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->fieldOfficerA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $fieldRole->id,
        ]);

        $this->custodianA = User::create([
            'name' => 'Evidence Custodian A',
            'email' => 'custodian-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->custodianA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $custodianRole->id,
        ]);

        $this->custodianB = User::create([
            'name' => 'Evidence Custodian B',
            'email' => 'custodian-b@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->custodianB->id,
            'tenant_id' => $this->tenantB->id,
            'role_id' => $custodianRole->id,
        ]);

        $tokenA = $this->fieldOfficerA->createToken('field-app')->plainTextToken;
        $created = $this->asToken($tokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'infrastructure_damage',
            'title' => 'Evidence Target Incident',
            'description' => 'Synthetic incident for evidence tests.',
            'occurred_at' => '2026-12-28T10:00:00Z',
            'reported_at' => '2026-12-28T10:05:00Z',
        ])->assertStatus(201);

        $this->incidentUuidA = (string) $created->json('data.uuid');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_evidence_upload_preserves_original_computes_sha256_and_records_append_only_custody(): void
    {
        $officerToken = $this->fieldOfficerA->createToken('field')->plainTextToken;
        $custodianToken = $this->custodianA->createToken('custodian')->plainTextToken;

        $content = "BORDERWATCH synthetic field note evidence payload\n";
        $expectedHash = hash('sha256', $content);
        $file = UploadedFile::fake()->createWithContent('field-note.txt', $content);

        $upload = $this->asToken($officerToken)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $file,
            'source_declaration' => 'officer_field_capture',
            'client_sha256' => $expectedHash,
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.server_sha256', $expectedHash)
            ->assertJsonPath('data.detected_mime_type', 'text/plain');

        $evidenceUuid = (string) $upload->json('data.uuid');

        // Custodian verifies SHA-256 and downloads with X-Evidence-SHA256 header
        $this->asToken($custodianToken)
            ->postJson('/api/v1/evidence/'.$evidenceUuid.'/verify')
            ->assertOk()
            ->assertJsonPath('data.integrity_status', 'verified')
            ->assertJsonPath('data.verified_sha256', $expectedHash);

        $download = $this->asToken($custodianToken)
            ->get('/api/v1/evidence/'.$evidenceUuid.'/download')
            ->assertOk()
            ->assertHeader('X-Evidence-SHA256', $expectedHash)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame($content, $download->streamedContent());

        // Custody events are append-only
        $custody = EvidenceCustodyEvent::withoutGlobalScopes()->firstOrFail();
        $this->expectException(LogicException::class);
        $custody->update(['notes' => 'Tampered custody note']);
    }

    public function test_altered_evidence_file_fails_original_sha256_comparison_and_blocks_download(): void
    {
        $officerToken = $this->fieldOfficerA->createToken('field')->plainTextToken;
        $custodianToken = $this->custodianA->createToken('custodian')->plainTextToken;

        $file = UploadedFile::fake()->createWithContent('report.txt', 'Original unaltered bytes.');
        $upload = $this->asToken($officerToken)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $evidenceUuid = (string) $upload->json('data.uuid');
        $item = EvidenceItem::withoutGlobalScopes()->where('uuid', $evidenceUuid)->firstOrFail();

        // Simulate out-of-band tampering of stored file on disk
        Storage::disk('evidence_private')->put($item->storage_path, 'TAMPERED BYTES!');

        // Verify endpoint MUST detect mismatch (409)
        $this->asToken($custodianToken)
            ->postJson('/api/v1/evidence/'.$evidenceUuid.'/verify')
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Evidence Integrity Mismatch');

        // Download MUST also be blocked (409)
        $this->asToken($custodianToken)
            ->getJson('/api/v1/evidence/'.$evidenceUuid.'/download')
            ->assertStatus(409);
    }

    public function test_field_officer_and_unauthenticated_users_cannot_download_restricted_evidence(): void
    {
        $officerToken = $this->fieldOfficerA->createToken('field')->plainTextToken;
        $file = UploadedFile::fake()->createWithContent('photo-log.txt', 'Restricted field log.');

        $upload = $this->asToken($officerToken)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $evidenceUuid = (string) $upload->json('data.uuid');

        // Field officer has evidence.upload only, NOT evidence.download -> 403
        $this->asToken($officerToken)
            ->getJson('/api/v1/evidence/'.$evidenceUuid.'/download')
            ->assertStatus(403)
            ->assertJsonPath('title', 'Forbidden');

        // Unauthenticated user -> 401
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])
            ->getJson('/api/v1/evidence/'.$evidenceUuid.'/download')
            ->assertStatus(401);
    }

    public function test_malicious_script_and_polyglot_uploads_are_rejected(): void
    {
        $officerToken = $this->fieldOfficerA->createToken('field')->plainTextToken;

        // Disguised PHP webshell with .txt extension
        $phpPolyglot = UploadedFile::fake()->createWithContent(
            'innocent.txt',
            '<?php system($_GET["cmd"]); ?>',
        );

        $this->asToken($officerToken)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $phpPolyglot,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Upload Rejected');

        // Prohibited .php extension
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', 'plain text');
        $this->asToken($officerToken)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $phpFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, EvidenceItem::withoutGlobalScopes()->count());
    }

    public function test_cross_tenant_evidence_access_is_blocked(): void
    {
        $officerTokenA = $this->fieldOfficerA->createToken('field-a')->plainTextToken;
        $custodianTokenB = $this->custodianB->createToken('custodian-b')->plainTextToken;

        $file = UploadedFile::fake()->createWithContent('secret.txt', 'Tenant A evidence.');
        $upload = $this->asToken($officerTokenA)->post('/api/v1/incidents/'.$this->incidentUuidA.'/evidence', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $evidenceUuid = (string) $upload->json('data.uuid');

        // Custodian from Tenant B gets 404 on metadata, verify, and download
        $this->asToken($custodianTokenB)->getJson('/api/v1/evidence/'.$evidenceUuid)->assertStatus(404);
        $this->asToken($custodianTokenB)->postJson('/api/v1/evidence/'.$evidenceUuid.'/verify')->assertStatus(404);
        $this->asToken($custodianTokenB)->getJson('/api/v1/evidence/'.$evidenceUuid.'/download')->assertStatus(404);
    }
}
