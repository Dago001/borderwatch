<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Services\TotpService;
use App\Modules\Tenancy\Models\Country;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantConfig;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class TenantIsolationAndIamSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $adminA;

    private User $adminB;

    private User $communityUserA;

    private User $platformOperator;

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

        $countryB = Country::create([
            'iso_alpha2' => 'GH',
            'iso_alpha3' => 'GHA',
            'name' => 'Ghana',
            'default_timezone' => 'Africa/Accra',
            'default_locale' => 'en',
        ]);

        $this->tenantA = Tenant::create([
            'country_id' => $countryA->id,
            'code' => 'ng-pilot',
            'name' => 'Nigeria Pilot Tenant',
            'deployment_model' => 'dedicated',
            'data_residency_region' => 'ng-sovereign',
        ]);

        TenantConfig::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'theme_key' => 'ng-nds',
            'institution_name' => 'BORDERWATCH — Nigeria Pilot',
            'primary_color_hex' => '#007345',
            'default_locale' => 'en',
            'supported_locales' => ['en', 'ha', 'fr'],
            'timezone' => 'Africa/Lagos',
            'is_official_government_deployment' => false,
            'pilot_notice' => 'Pilot configuration (NDS #007345).',
        ]);

        $this->tenantB = Tenant::create([
            'country_id' => $countryB->id,
            'code' => 'gh-pilot',
            'name' => 'Ghana Pilot Tenant',
            'deployment_model' => 'dedicated',
            'data_residency_region' => 'gh-sovereign',
        ]);

        TenantConfig::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB->id,
            'theme_key' => 'default',
            'institution_name' => 'BORDERWATCH — Ghana Pilot',
            'primary_color_hex' => '#1B365D',
            'default_locale' => 'en',
            'supported_locales' => ['en'],
            'timezone' => 'Africa/Accra',
        ]);

        $tenantAdminRole = Role::where('slug', 'tenant_admin')->firstOrFail();
        $communityRole = Role::where('slug', 'community_reporter')->firstOrFail();

        $this->adminA = User::create([
            'name' => 'Admin A',
            'email' => 'admin-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
            'status' => 'active',
        ]);
        Membership::create([
            'user_id' => $this->adminA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $tenantAdminRole->id,
            'status' => 'active',
        ]);

        $this->adminB = User::create([
            'name' => 'Admin B',
            'email' => 'admin-b@example.test',
            'password' => Hash::make('StrongPass#2026!'),
            'status' => 'active',
        ]);
        Membership::create([
            'user_id' => $this->adminB->id,
            'tenant_id' => $this->tenantB->id,
            'role_id' => $tenantAdminRole->id,
            'status' => 'active',
        ]);

        $this->communityUserA = User::create([
            'name' => 'Resident A',
            'email' => 'resident-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
            'status' => 'active',
        ]);
        Membership::create([
            'user_id' => $this->communityUserA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $communityRole->id,
            'status' => 'active',
        ]);

        $this->platformOperator = User::create([
            'name' => 'Platform Operator',
            'email' => 'operator@example.test',
            'password' => Hash::make('StrongPass#2026!'),
            'status' => 'active',
            'is_platform_operator' => true,
        ]);
    }

    public function test_health_endpoint_checks_real_mysql_database_and_attaches_correlation_id(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
                'database' => 'ok',
            ])
            ->assertHeader('X-Correlation-Id');
    }

    public function test_user_cannot_access_another_tenants_org_nodes_or_audit_events(): void
    {
        $nodeA = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'node_type' => 'border_post',
            'code' => 'SEME-01',
            'name' => 'Seme Control Post (Synthetic)',
        ]);

        $nodeB = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB->id,
            'node_type' => 'border_post',
            'code' => 'AFLAO-01',
            'name' => 'Aflao Control Post (Synthetic)',
        ]);

        $tokenA = $this->adminA->createToken('test-device')->plainTextToken;

        // Admin A sees only Tenant A's node
        $this->withToken($tokenA)
            ->getJson('/api/v1/tenancy/org-nodes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $nodeA->uuid);

        // Admin A requesting Tenant B's node UUID gets 404 RFC 9457 Problem Details
        $this->withToken($tokenA)
            ->getJson('/api/v1/tenancy/org-nodes/'.$nodeB->uuid)
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 404);
    }

    public function test_user_cannot_spoof_tenant_id_in_header_query_or_body(): void
    {
        $tokenA = $this->adminA->createToken('test-device')->plainTextToken;

        // Spoofing X-Tenant-Code header -> 403
        $this->withToken($tokenA)
            ->withHeader('X-Tenant-Code', $this->tenantB->code)
            ->getJson('/api/v1/tenancy/org-nodes')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        // Spoofing tenant_id in query string -> 403
        $this->withToken($tokenA)
            ->getJson('/api/v1/tenancy/org-nodes?tenant_id='.$this->tenantB->id)
            ->assertStatus(403);

        // Spoofing tenant_id in POST body -> 403 and zero records created in Tenant B
        $this->withToken($tokenA)
            ->postJson('/api/v1/tenancy/org-nodes', [
                'tenant_id' => $this->tenantB->id,
                'node_type' => 'unit',
                'code' => 'SPOOF-01',
                'name' => 'Spoofed Unit',
            ])
            ->assertStatus(403);

        $this->assertSame(
            0,
            OrgNode::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->count(),
        );
    }

    public function test_platform_operator_without_membership_cannot_access_tenant_data(): void
    {
        $operatorToken = $this->platformOperator->createToken('ops-console')->plainTextToken;

        $this->withToken($operatorToken)
            ->getJson('/api/v1/tenancy/org-nodes')
            ->assertStatus(403)
            ->assertJsonPath('title', 'Tenant Access Denied');

        $this->withToken($operatorToken)
            ->getJson('/api/v1/audit/events')
            ->assertStatus(403);
    }

    public function test_community_reporter_cannot_access_officer_or_admin_endpoints(): void
    {
        $communityToken = $this->communityUserA->createToken('community-mobile')->plainTextToken;

        $this->withToken($communityToken)
            ->getJson('/api/v1/tenancy/org-nodes')
            ->assertStatus(403)
            ->assertJsonPath('title', 'Forbidden');

        $this->withToken($communityToken)
            ->getJson('/api/v1/audit/events')
            ->assertStatus(403);
    }

    public function test_suspended_user_cannot_continue_using_active_token(): void
    {
        $token = $this->adminA->createToken('field-tablet')->plainTextToken;

        // Works while active
        $this->withToken($token)
            ->getJson('/api/v1/tenancy/config')
            ->assertOk()
            ->assertJsonPath('data.primary_color_hex', '#007345');

        // Suspend user -> active token is immediately rejected with 401
        $this->adminA->update(['status' => 'suspended']);

        $this->withToken($token)
            ->getJson('/api/v1/tenancy/config')
            ->assertStatus(401)
            ->assertJsonPath('title', 'Account Inactive');
    }

    public function test_revoked_session_cannot_access_protected_endpoints(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'StrongPass#2026!',
            'device_name' => 'android-field-01',
        ])->assertOk();

        $token = (string) $login->json('access_token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // Reset Sanctum cached guard user and verify revoked token fails
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_totp_mfa_setup_confirmation_and_login_enforcement(): void
    {
        $token = $this->adminA->createToken('mfa-setup')->plainTextToken;

        $setup = $this->withToken($token)
            ->postJson('/api/v1/auth/mfa/setup')
            ->assertOk();

        $secret = (string) $setup->json('secret');
        $this->assertNotEmpty($secret);

        /** @var TotpService $totp */
        $totp = app(TotpService::class);
        $validCode = $totp->generateCode($secret);

        $this->withToken($token)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $validCode])
            ->assertOk()
            ->assertJson(['mfa_enabled' => true]);

        // Login without MFA code must be rejected
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'StrongPass#2026!',
        ])->assertStatus(401)
            ->assertJsonPath('title', 'Multi-Factor Authentication Required');

        // Login with valid TOTP code succeeds
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'StrongPass#2026!',
            'mfa_code' => $totp->generateCode($secret),
        ])->assertOk()
            ->assertJsonStructure(['access_token', 'user']);
    }

    public function test_login_throttling_blocks_brute_force_and_returns_rfc9457(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $this->adminA->email,
                'password' => 'WrongPassword!',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'WrongPassword!',
        ])->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 429);
    }

    public function test_privileged_actions_are_audited_and_audit_events_are_append_only(): void
    {
        $tokenA = $this->adminA->createToken('admin-console')->plainTextToken;

        $this->withToken($tokenA)
            ->postJson('/api/v1/tenancy/org-nodes', [
                'node_type' => 'agency',
                'code' => 'CMD-NORTH',
                'name' => 'Northern Sector Command (Synthetic)',
            ])
            ->assertStatus(201);

        $auditResponse = $this->withToken($tokenA)
            ->getJson('/api/v1/audit/events')
            ->assertOk();

        $actions = collect($auditResponse->json('data'))->pluck('action')->all();
        $this->assertContains('tenancy.org_node_created', $actions);

        // Verify append-only enforcement on AuditEvent
        $event = AuditEvent::withoutGlobalScopes()->firstOrFail();

        $this->expectException(LogicException::class);
        $event->update(['action' => 'tampered']);
    }
}
