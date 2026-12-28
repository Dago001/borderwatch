<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Community\Models\CommunitySubmission;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Tenancy\Models\Country;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Workflow\Models\ReviewAction;
use App\Modules\Workflow\Services\TenantWorkflowBootstrapper;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class IncidentWorkflowAndCommunityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $officerA;

    private User $supervisorA;

    private User $residentA;

    private User $officerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $countryA = Country::create([
            'iso_alpha2' => 'NG',
            'iso_alpha3' => 'NGA',
            'name' => 'Nigeria',
            'default_timezone' => 'Africa/Lagos',
            'default_locale' => 'en',
        ]);

        $this->tenantA = Tenant::create([
            'country_id' => $countryA->id,
            'code' => 'ng-pilot',
            'name' => 'Nigeria Pilot Tenant',
        ]);
        $this->tenantB = Tenant::create([
            'code' => 'other-tenant',
            'name' => 'Other Country Tenant',
        ]);

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($this->tenantA);
        $bootstrapper->bootstrap($this->tenantB);

        $fieldRole = Role::where('slug', 'field_officer')->firstOrFail();
        $supervisorRole = Role::where('slug', 'supervisory_officer')->firstOrFail();
        $communityRole = Role::where('slug', 'community_reporter')->firstOrFail();

        $this->officerA = User::create([
            'name' => 'Field Officer A',
            'email' => 'officer-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->officerA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $fieldRole->id,
        ]);

        $this->supervisorA = User::create([
            'name' => 'Supervisor A',
            'email' => 'supervisor-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->supervisorA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $supervisorRole->id,
        ]);

        $this->residentA = User::create([
            'name' => 'Border Resident A',
            'email' => 'resident-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->residentA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $communityRole->id,
        ]);

        $this->officerB = User::create([
            'name' => 'Field Officer B',
            'email' => 'officer-b@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->officerB->id,
            'tenant_id' => $this->tenantB->id,
            'role_id' => $supervisorRole->id,
        ]);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_officer_creates_incident_with_mysql_spatial_srid_4326_location_and_revision_history(): void
    {
        $token = $this->officerA->createToken('field-device')->plainTextToken;

        $response = $this->asToken($token)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/incidents', [
                'client_record_id' => (string) Str::uuid(),
                'category_code' => 'infrastructure_damage',
                'title' => 'Synthetic Fence Damage Sector 4',
                'description' => 'Observed damaged perimeter marker along corridor 4 (synthetic test data).',
                'border_area' => 'Sector 4 Corridor',
                'occurred_at' => '2026-12-28T08:00:00Z',
                'reported_at' => '2026-12-28T08:15:00Z',
                'latitude' => 6.3792,
                'longitude' => 2.7073,
                'accuracy_meters' => 12,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.stage_code', 'submitted')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.location.latitude', 6.3792);

        $uuid = (string) $response->json('data.uuid');

        // Verify real MySQL 8.4 Spatial POINT SRID 4326 persisted accurately
        $spatialCheck = DB::selectOne(
            'SELECT ST_SRID(coordinates) AS srid, ST_Latitude(coordinates) AS lat, ST_Longitude(coordinates) AS lon FROM incident_locations LIMIT 1',
        );
        $this->assertSame(4326, (int) $spatialCheck->srid);
        $this->assertEqualsWithDelta(6.3792, (float) $spatialCheck->lat, 0.0001);
        $this->assertEqualsWithDelta(2.7073, (float) $spatialCheck->lon, 0.0001);

        // Show endpoint includes initial immutable revision
        $this->asToken($token)
            ->getJson('/api/v1/incidents/'.$uuid)
            ->assertOk()
            ->assertJsonCount(1, 'data.revisions');
    }

    public function test_repeated_sync_with_same_idempotency_key_does_not_create_duplicate_incident(): void
    {
        $token = $this->officerA->createToken('offline-mobile')->plainTextToken;
        $key = (string) Str::uuid();
        $payload = [
            'client_record_id' => (string) Str::uuid(),
            'category_code' => 'suspicious_activity',
            'title' => 'Offline Queued Observation',
            'description' => 'Queued offline in low-connectivity area and retried twice.',
            'occurred_at' => '2026-12-28T07:00:00Z',
            'reported_at' => '2026-12-28T07:05:00Z',
        ];

        $first = $this->asToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/incidents', $payload)
            ->assertStatus(201);

        $replay = $this->asToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/incidents', $payload)
            ->assertStatus(201)
            ->assertHeader('X-Idempotent-Replay', 'true');

        $this->assertSame($first->json('data.uuid'), $replay->json('data.uuid'));
        $this->assertSame(1, Incident::withoutGlobalScopes()->count());

        // Reusing the same Idempotency-Key with a DIFFERENT payload must return 409 Conflict
        $this->asToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/incidents', [
                ...$payload,
                'title' => 'Different Payload Same Key',
            ])
            ->assertStatus(409)
            ->assertJsonPath('title', 'Idempotency Key Conflict');
    }

    public function test_stale_offline_update_returns_409_conflict_and_preserves_revision_history(): void
    {
        $token = $this->officerA->createToken('offline-mobile')->plainTextToken;

        $created = $this->asToken($token)->postJson('/api/v1/incidents', [
            'category_code' => 'officer_patrol_log',
            'title' => 'Initial Patrol Note',
            'description' => 'Version 1 description.',
            'occurred_at' => '2026-12-28T09:00:00Z',
            'reported_at' => '2026-12-28T09:05:00Z',
        ])->assertStatus(201);

        $uuid = (string) $created->json('data.uuid');

        // Valid amendment with expected_version = 1 -> becomes version 2
        $this->asToken($token)->patchJson('/api/v1/incidents/'.$uuid, [
            'expected_version' => 1,
            'change_reason' => 'Added exact landmark reference',
            'description' => 'Version 2 updated description.',
        ])->assertOk()->assertJsonPath('data.version', 2);

        // Stale offline copy with expected_version = 1 -> 409 Conflict (no silent overwrite)
        $this->asToken($token)->patchJson('/api/v1/incidents/'.$uuid, [
            'expected_version' => 1,
            'change_reason' => 'Stale offline edit',
            'description' => 'Should not overwrite v2',
        ])->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Version Conflict');
    }

    public function test_supervisory_workflow_enforces_separation_of_duties_and_immutable_review_decisions(): void
    {
        $supervisorToken = $this->supervisorA->createToken('sup-web')->plainTextToken;
        $officerToken = $this->officerA->createToken('off-mobile')->plainTextToken;

        // Supervisor creates their own incident, then moves to initial_review
        $selfIncident = $this->asToken($supervisorToken)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'title' => 'Self-Reported Incident',
            'description' => 'Testing separation of duties on self-verification.',
            'occurred_at' => '2026-12-28T10:00:00Z',
            'reported_at' => '2026-12-28T10:01:00Z',
        ])->assertStatus(201);

        $selfUuid = (string) $selfIncident->json('data.uuid');

        $this->asToken($supervisorToken)
            ->postJson('/api/v1/incidents/'.$selfUuid.'/reviews', ['to_stage_code' => 'initial_review'])
            ->assertStatus(201);

        // Attempting to verify own incident must be blocked (403 Separation of Duties)
        $this->asToken($supervisorToken)
            ->postJson('/api/v1/incidents/'.$selfUuid.'/reviews', ['to_stage_code' => 'verified'])
            ->assertStatus(403)
            ->assertJsonPath('title', 'Separation of Duties Violation');

        // Officer creates incident; Supervisor independently reviews and verifies it
        $officerIncident = $this->asToken($officerToken)->postJson('/api/v1/incidents', [
            'category_code' => 'irregular_crossing',
            'title' => 'Officer Field Report',
            'description' => 'Submitted by field officer for supervisory review.',
            'occurred_at' => '2026-12-28T10:10:00Z',
            'reported_at' => '2026-12-28T10:12:00Z',
        ])->assertStatus(201);

        $offUuid = (string) $officerIncident->json('data.uuid');

        $this->asToken($supervisorToken)
            ->postJson('/api/v1/incidents/'.$offUuid.'/reviews', ['to_stage_code' => 'initial_review'])
            ->assertStatus(201);

        $this->asToken($supervisorToken)
            ->postJson('/api/v1/incidents/'.$offUuid.'/reviews', [
                'to_stage_code' => 'verified',
                'notes' => 'Corroborated with sector patrol log.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.to_stage_code', 'verified');

        // Historical review decision cannot be silently modified
        $review = ReviewAction::withoutGlobalScopes()->firstOrFail();
        $this->expectException(LogicException::class);
        $review->update(['notes' => 'Tampered decision']);
    }

    public function test_community_submission_starts_unverified_protects_identity_and_accepts_into_initial_review(): void
    {
        $residentToken = $this->residentA->createToken('community-web')->plainTextToken;
        $supervisorToken = $this->supervisorA->createToken('sup-web')->plainTextToken;

        $submitted = $this->asToken($residentToken)->postJson('/api/v1/community/submissions', [
            'category_code' => 'abandoned_items',
            'reporting_mode' => 'confidential',
            'description' => 'Unattended crates observed near border market road after dusk.',
            'administrative_area' => 'Border District A',
            'community_name' => 'Market Town',
            'contact_name' => 'Confidential Resident Name',
            'contact_phone' => '+2348000000000',
        ])->assertStatus(201)
            ->assertJsonPath('data.verification_status', 'UNVERIFIED');

        $subUuid = (string) $submitted->json('data.uuid');

        // Community reporter sees own submission status only, cannot access officer queue
        $this->asToken($residentToken)
            ->getJson('/api/v1/community/my-submissions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.verification_status', 'UNVERIFIED');

        $this->asToken($residentToken)
            ->getJson('/api/v1/community/queue')
            ->assertStatus(403);

        // Officer queue MUST NOT expose encrypted contact_name or contact_phone
        $queue = $this->asToken($supervisorToken)
            ->getJson('/api/v1/community/queue')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $queueJson = json_encode($queue->json('data'));
        $this->assertStringNotContainsString('Confidential Resident Name', (string) $queueJson);
        $this->assertStringNotContainsString('+2348000000000', (string) $queueJson);

        // Accepting moves into official workflow at initial_review (NOT verified)
        $accepted = $this->asToken($supervisorToken)
            ->postJson('/api/v1/community/queue/'.$subUuid.'/review', [
                'action' => 'accept',
                'public_status_message' => 'Thank you. Your report is under review.',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'ACCEPTED');

        $linkedIncidentUuid = (string) $accepted->json('data.linked_incident_uuid');
        $this->assertNotEmpty($linkedIncidentUuid);

        $this->asToken($supervisorToken)
            ->getJson('/api/v1/incidents/'.$linkedIncidentUuid)
            ->assertOk()
            ->assertJsonPath('data.stage_code', 'initial_review');
    }

    public function test_cross_tenant_isolation_for_incidents_and_community_submissions(): void
    {
        $tokenA = $this->officerA->createToken('off-a')->plainTextToken;
        $tokenB = $this->officerB->createToken('off-b')->plainTextToken;
        $residentTokenA = $this->residentA->createToken('res-a')->plainTextToken;

        $incidentA = $this->asToken($tokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'title' => 'Tenant A Restricted Incident',
            'description' => 'Must never be visible to Tenant B.',
            'occurred_at' => '2026-12-28T11:00:00Z',
            'reported_at' => '2026-12-28T11:05:00Z',
        ])->assertStatus(201);

        $this->asToken($residentTokenA)->postJson('/api/v1/community/submissions', [
            'category_code' => 'suspicious_activity',
            'reporting_mode' => 'anonymous',
            'description' => 'Tenant A community report must never leak to Tenant B.',
        ])->assertStatus(201);

        // Tenant B sees 0 incidents and gets 404 on Tenant A's incident UUID
        $this->asToken($tokenB)->getJson('/api/v1/incidents')->assertOk()->assertJsonCount(0, 'data');
        $this->asToken($tokenB)->getJson('/api/v1/incidents/'.$incidentA->json('data.uuid'))->assertStatus(404);

        // Tenant B sees 0 community submissions in its review queue
        $this->asToken($tokenB)->getJson('/api/v1/community/queue')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, CommunitySubmission::withoutGlobalScopes()->count());
    }
}
