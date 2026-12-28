<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Services\TotpService;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantConfig;
use App\Modules\Workflow\Services\TenantWorkflowBootstrapper;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ControlledPilotReadinessTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('evidence_private');
        $this->seed(RbacSeeder::class);

        $this->tenantA = Tenant::create(['code' => 'ng-pilot', 'name' => 'Nigeria Pilot Tenant']);
        TenantConfig::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'theme_key' => 'ng-nds',
            'institution_name' => 'BORDERWATCH — Nigeria Pilot',
            'primary_color_hex' => '#007345',
            'default_locale' => 'en',
            'supported_locales' => ['en', 'ha', 'fr'],
            'timezone' => 'Africa/Lagos',
            'community_policy' => ['allow_anonymous_public' => true],
            'enforce_org_node_scoping' => false,
        ]);

        $this->tenantB = Tenant::create(['code' => 'other-tenant', 'name' => 'Other Country Tenant']);
        TenantConfig::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB->id,
            'theme_key' => 'default',
            'institution_name' => 'BORDERWATCH — Other',
            'primary_color_hex' => '#1B365D',
            'default_locale' => 'en',
            'supported_locales' => ['en'],
            'timezone' => 'UTC',
        ]);

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($this->tenantA);
        $bootstrapper->bootstrap($this->tenantB);

        $adminRole = Role::where('slug', 'tenant_admin')->firstOrFail();

        $this->adminA = User::create([
            'name' => 'Admin A',
            'email' => 'pilot-admin-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->adminA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $adminRole->id,
        ]);

        $this->adminB = User::create([
            'name' => 'Admin B',
            'email' => 'pilot-admin-b@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->adminB->id,
            'tenant_id' => $this->tenantB->id,
            'role_id' => $adminRole->id,
        ]);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_privileged_role_must_enroll_mfa_and_cannot_bypass_with_restricted_token(): void
    {
        // Admin A has requires_mfa=true and mfa_enabled=false -> gets restricted mfa:setup token
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'StrongPass#2026!',
            'device_name' => 'admin-laptop',
        ])->assertOk()
            ->assertJsonPath('mfa_enrollment_required', true)
            ->assertJsonPath('allowed_actions', ['mfa:setup']);

        $restrictedToken = (string) $login->json('access_token');

        // Bypass attempts against operational, audit, and session endpoints MUST fail with 403
        $this->asToken($restrictedToken)
            ->getJson('/api/v1/incidents')
            ->assertStatus(403)
            ->assertJsonPath('title', 'MFA Enrollment Required');

        $this->asToken($restrictedToken)
            ->getJson('/api/v1/audit/events')
            ->assertStatus(403);

        $this->asToken($restrictedToken)
            ->getJson('/api/v1/auth/sessions')
            ->assertStatus(403);

        // Complete MFA enrollment using the restricted token
        $setup = $this->asToken($restrictedToken)
            ->postJson('/api/v1/auth/mfa/setup')
            ->assertOk();

        $secret = (string) $setup->json('secret');
        /** @var TotpService $totp */
        $totp = app(TotpService::class);

        $confirmed = $this->asToken($restrictedToken)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $totp->generateCode($secret)])
            ->assertOk()
            ->assertJsonPath('mfa_enabled', true);

        $upgradedToken = (string) $confirmed->json('access_token');
        $this->assertNotEmpty($upgradedToken);

        // Old restricted token is revoked (401); upgraded token accesses operational endpoints (200)
        $this->asToken($restrictedToken)->getJson('/api/v1/incidents')->assertStatus(401);
        $this->asToken($upgradedToken)->getJson('/api/v1/incidents')->assertOk();
    }

    public function test_public_anonymous_community_reporting_honeypot_duplicate_burst_and_policy_disable(): void
    {
        // Unauthenticated anonymous submission succeeds with UNVERIFIED status
        $sub = $this->postJson('/api/v1/public/ng-pilot/community/submissions', [
            'category_code' => 'suspicious_activity',
            'reporting_mode' => 'anonymous',
            'description' => 'Unusual night movement observed near border footpath.',
            'community_name' => 'Border Village North',
        ])->assertStatus(201)
            ->assertJsonPath('data.verification_status', 'UNVERIFIED');

        $ref = (string) $sub->json('data.reference_number');

        // Public status lookup exposes ONLY safe tracking status (no description)
        $status = $this->getJson('/api/v1/public/ng-pilot/community/status/'.$ref)
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'UNVERIFIED');
        $this->assertArrayNotHasKey('description', $status->json('data'));

        // Identical burst retry from same IP returns 429
        $this->postJson('/api/v1/public/ng-pilot/community/submissions', [
            'category_code' => 'suspicious_activity',
            'description' => 'Unusual night movement observed near border footpath.',
        ])->assertStatus(429);

        // Honeypot field filled -> 422 rejected
        $this->postJson('/api/v1/public/ng-pilot/community/submissions', [
            'category_code' => 'suspicious_activity',
            'description' => 'Automated spam bot message with link.',
            'website' => 'https://spam.invalid',
        ])->assertStatus(422)
            ->assertJsonPath('title', 'Submission Rejected');

        // Disable public anonymous reporting in tenant policy -> 403
        TenantConfig::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->update(['community_policy' => ['allow_anonymous_public' => false]]);

        $this->postJson('/api/v1/public/ng-pilot/community/submissions', [
            'category_code' => 'suspicious_activity',
            'description' => 'Another distinct report after policy disabled.',
        ])->assertStatus(403)
            ->assertJsonPath('title', 'Public Anonymous Reporting Disabled');
    }

    public function test_async_queued_python_analytics_run_and_tenant_isolation(): void
    {
        $tokenA = $this->adminA->createToken('admin-a')->plainTextToken;
        $tokenB = $this->adminB->createToken('admin-b')->plainTextToken;

        $this->asToken($tokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'infrastructure_damage',
            'title' => 'Async Analytics Incident',
            'description' => 'Testing queued tenant analytics run.',
            'border_area' => 'Sector 9',
            'occurred_at' => now('UTC')->subHour()->toISOString(),
            'reported_at' => now('UTC')->toISOString(),
        ])->assertStatus(201);

        $dispatched = $this->asToken($tokenA)
            ->postJson('/api/v1/analytics/runs', ['days' => 30])
            ->assertStatus(202);

        $runUuid = (string) $dispatched->json('data.uuid');

        // Queue runs synchronously in test env; status is completed with explainable payload
        $this->asToken($tokenA)
            ->getJson('/api/v1/analytics/runs/'.$runUuid)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.result.advisory_only', true)
            ->assertJsonPath('data.result.totals.incidents_analysed', 1);

        // Tenant B cannot read Tenant A's analytical run (404)
        $this->asToken($tokenB)
            ->getJson('/api/v1/analytics/runs/'.$runUuid)
            ->assertStatus(404);
    }

    public function test_community_evidence_attachment_and_validation(): void
    {
        $communityRole = Role::where('slug', 'community_reporter')->firstOrFail();
        $resident = User::create([
            'name' => 'Resident Evidence User',
            'email' => 'res-ev@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $resident->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $communityRole->id,
        ]);

        $resToken = $resident->createToken('res-web')->plainTextToken;

        $sub = $this->asToken($resToken)->postJson('/api/v1/community/submissions', [
            'category_code' => 'abandoned_items',
            'reporting_mode' => 'confidential',
            'description' => 'Abandoned container near market border road.',
        ])->assertStatus(201);

        $subUuid = (string) $sub->json('data.uuid');

        $file = UploadedFile::fake()->createWithContent('note.txt', 'Community witness note.');
        $this->asToken($resToken)->post('/api/v1/community/submissions/'.$subUuid.'/evidence', [
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.source_declaration', 'community_submission');

        // Malicious script rejected
        $badFile = UploadedFile::fake()->createWithContent('evil.php', '<?php phpinfo(); ?>');
        $this->asToken($resToken)->post('/api/v1/community/submissions/'.$subUuid.'/evidence', [
            'file' => $badFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_admin_user_provisioning_suspension_and_password_reset(): void
    {
        $adminToken = $this->adminA->createToken('admin-a')->plainTextToken;

        // Provision new field officer
        $created = $this->asToken($adminToken)->postJson('/api/v1/admin/users', [
            'name' => 'Provisioned Officer',
            'email' => 'provisioned@example.test',
            'password' => 'InitialPass#2026!',
            'role_slug' => 'field_officer',
        ])->assertStatus(201);

        $userUuid = (string) $created->json('data.user_uuid');

        // Officer logs in
        $officerLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'provisioned@example.test',
            'password' => 'InitialPass#2026!',
        ])->assertOk();
        $officerToken = (string) $officerLogin->json('access_token');

        // Admin suspends officer -> active token immediately fails with 401
        $this->asToken($adminToken)->patchJson('/api/v1/admin/users/'.$userUuid.'/status', [
            'status' => 'suspended',
            'reason' => 'Administrative review.',
        ])->assertOk()->assertJsonPath('data.status', 'suspended');

        $this->asToken($officerToken)->getJson('/api/v1/incidents')->assertStatus(401);

        // Reactivate & reset password
        $this->asToken($adminToken)->patchJson('/api/v1/admin/users/'.$userUuid.'/status', [
            'status' => 'active',
            'reason' => 'Cleared.',
        ])->assertOk();

        $this->asToken($adminToken)->postJson('/api/v1/admin/users/'.$userUuid.'/reset-password', [
            'new_password' => 'RotatedPass#2026!',
            'reason' => 'Scheduled credential rotation.',
        ])->assertOk()->assertJsonPath('data.sessions_revoked', true);

        // Old password fails, new password succeeds
        $this->postJson('/api/v1/auth/login', [
            'email' => 'provisioned@example.test',
            'password' => 'InitialPass#2026!',
        ])->assertStatus(401);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'provisioned@example.test',
            'password' => 'RotatedPass#2026!',
        ])->assertOk();
    }

    public function test_org_node_subtree_abac_restricts_field_officers_when_enabled(): void
    {
        $sectorNorth = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'node_type' => 'command',
            'code' => 'CMD-N',
            'name' => 'Sector North',
        ]);
        $postNorth1 = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'parent_id' => $sectorNorth->id,
            'node_type' => 'border_post',
            'code' => 'POST-N1',
            'name' => 'Post North 1',
        ]);
        $sectorSouth = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'node_type' => 'command',
            'code' => 'CMD-S',
            'name' => 'Sector South',
        ]);

        // Enable strict org-node scoping for Tenant A
        TenantConfig::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->update(['enforce_org_node_scoping' => true]);

        $fieldRole = Role::where('slug', 'field_officer')->firstOrFail();

        $northOfficer = User::create([
            'name' => 'North Officer',
            'email' => 'north-off@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $northOfficer->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $fieldRole->id,
            'org_node_id' => $sectorNorth->id,
        ]);

        $southOfficer = User::create([
            'name' => 'South Officer',
            'email' => 'south-off@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $southOfficer->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $fieldRole->id,
            'org_node_id' => $sectorSouth->id,
        ]);

        $northToken = $northOfficer->createToken('north')->plainTextToken;
        $southToken = $southOfficer->createToken('south')->plainTextToken;
        $adminToken = $this->adminA->createToken('admin')->plainTextToken;

        // Child Post North 1 incident (created by admin under postNorth1)
        $northChildInc = $this->asToken($adminToken)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'reporting_org_node_uuid' => $postNorth1->uuid,
            'title' => 'North Child Post Incident',
            'description' => 'Inside North subtree.',
            'occurred_at' => now('UTC')->subHour()->toISOString(),
            'reported_at' => now('UTC')->toISOString(),
        ])->assertStatus(201);

        // Sibling Sector South incident
        $southInc = $this->asToken($southToken)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'reporting_org_node_uuid' => $sectorSouth->uuid,
            'title' => 'South Sector Incident',
            'description' => 'Outside North subtree.',
            'occurred_at' => now('UTC')->subHour()->toISOString(),
            'reported_at' => now('UTC')->toISOString(),
        ])->assertStatus(201);

        // North Officer sees child Post North 1 incident, CANNOT see South Sector incident
        $this->asToken($northToken)
            ->getJson('/api/v1/incidents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $northChildInc->json('data.uuid'));

        $this->asToken($northToken)
            ->getJson('/api/v1/incidents/'.$southInc->json('data.uuid'))
            ->assertStatus(404);

        // Tenant Admin / Supervisor sees all 2 incidents
        $this->asToken($adminToken)
            ->getJson('/api/v1/incidents')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
