<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\AuditEvent;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StagingHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('evidence_private');
        $this->seed(RbacSeeder::class);

        $this->tenant = Tenant::create(['code' => 'ng-pilot', 'name' => 'Nigeria Pilot Tenant']);
        TenantConfig::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'theme_key' => 'ng-nds',
            'institution_name' => 'BORDERWATCH — Nigeria Pilot',
            'primary_color_hex' => '#007345',
            'default_locale' => 'en',
            'supported_locales' => ['en', 'ha', 'fr'],
            'timezone' => 'Africa/Lagos',
            'community_policy' => ['allow_anonymous_public' => true],
            'enforce_org_node_scoping' => true,
        ]);

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($this->tenant);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_multiple_legitimate_officers_behind_shared_nat_ip_can_sign_in(): void
    {
        $officerRole = Role::where('slug', 'field_officer')->firstOrFail();

        for ($i = 1; $i <= 8; $i++) {
            $user = User::create([
                'name' => "NAT Officer {$i}",
                'email' => "nat.officer{$i}@pilot.test",
                'password' => Hash::make('StrongPass#2026!'),
            ]);
            Membership::create([
                'user_id' => $user->id,
                'tenant_id' => $this->tenant->id,
                'role_id' => $officerRole->id,
            ]);

            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
                ->postJson('/api/v1/auth/login', [
                    'email' => $user->email,
                    'password' => 'StrongPass#2026!',
                ])
                ->assertOk()
                ->assertJsonStructure(['access_token']);
        }
    }

    public function test_account_ip_throttling_blocks_brute_force_with_audit_and_zero_account_enumeration(): void
    {
        $officerRole = Role::where('slug', 'field_officer')->firstOrFail();

        $victim = User::create([
            'name' => 'Targeted Officer',
            'email' => 'victim.officer@pilot.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $victim->id,
            'tenant_id' => $this->tenant->id,
            'role_id' => $officerRole->id,
        ]);

        $bystander = User::create([
            'name' => 'Legitimate Colleague',
            'email' => 'colleague.officer@pilot.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $bystander->id,
            'tenant_id' => $this->tenant->id,
            'role_id' => $officerRole->id,
        ]);

        // 5 failed attempts on existing account -> 6th blocked with 429 + Retry-After + audit event
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
                ->postJson('/api/v1/auth/login', [
                    'email' => $victim->email,
                    'password' => 'WrongPassword#999!',
                ])
                ->assertStatus(401)
                ->assertJsonPath('title', 'Invalid Credentials');
        }

        $blockedExisting = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/v1/auth/login', [
                'email' => $victim->email,
                'password' => 'WrongPassword#999!',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // 5 failed attempts on a non-existent email -> identical 401 then 429 (no account enumeration)
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
                ->postJson('/api/v1/auth/login', [
                    'email' => 'nonexistent.user@pilot.test',
                    'password' => 'WrongPassword#999!',
                ])
                ->assertStatus(401)
                ->assertJsonPath('title', 'Invalid Credentials');
        }

        $blockedUnknown = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/v1/auth/login', [
                'email' => 'nonexistent.user@pilot.test',
                'password' => 'WrongPassword#999!',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertSame($blockedExisting->json('detail'), $blockedUnknown->json('detail'));

        // Legitimate colleague behind the exact same NAT IP can still authenticate cleanly
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/v1/auth/login', [
                'email' => $bystander->email,
                'password' => 'StrongPass#2026!',
            ])
            ->assertOk()
            ->assertJsonStructure(['access_token']);

        // Verify audit trail recorded auth.login_throttled without raw credentials
        $auditEvent = AuditEvent::withoutGlobalScopes()
            ->where('action', 'auth.login_throttled')
            ->latest('id')
            ->first();

        $this->assertNotNull($auditEvent);
        $this->assertSame('denied', $auditEvent->outcome);
        $this->assertSame('account_ip', $auditEvent->context['scope'] ?? null);
        $this->assertArrayHasKey('email_hash', $auditEvent->context);
        $this->assertStringNotContainsString('WrongPassword#999!', json_encode($auditEvent->context));
    }

    public function test_dashboard_summary_enforces_org_node_abac_and_distinguishes_unit_vs_tenant_totals(): void
    {
        $officerRole = Role::where('slug', 'field_officer')->firstOrFail();
        $supervisorRole = Role::where('slug', 'supervisory_officer')->firstOrFail();

        $northNode = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'node_type' => 'sector',
            'code' => 'SECTOR-NORTH',
            'name' => 'Northern Border Sector',
        ]);
        $southNode = OrgNode::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'node_type' => 'sector',
            'code' => 'SECTOR-SOUTH',
            'name' => 'Southern Border Sector',
        ]);

        $officerNorth = User::create([
            'name' => 'Officer North',
            'email' => 'dash.north@pilot.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $officerNorth->id,
            'tenant_id' => $this->tenant->id,
            'role_id' => $officerRole->id,
            'org_node_id' => $northNode->id,
        ]);

        $officerSouth = User::create([
            'name' => 'Officer South',
            'email' => 'dash.south@pilot.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $officerSouth->id,
            'tenant_id' => $this->tenant->id,
            'role_id' => $officerRole->id,
            'org_node_id' => $southNode->id,
        ]);

        $supervisorNorth = User::create([
            'name' => 'Supervisor North',
            'email' => 'dash.sup.north@pilot.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $supervisorNorth->id,
            'tenant_id' => $this->tenant->id,
            'role_id' => $supervisorRole->id,
            'org_node_id' => $northNode->id,
        ]);

        // Officer South creates 1 incident and uploads 1 evidence file in Sector South
        $tokSouth = (string) $this->postJson('/api/v1/auth/login', [
            'email' => $officerSouth->email,
            'password' => 'StrongPass#2026!',
        ])->assertOk()->json('access_token');

        $incUuid = (string) $this->asToken($tokSouth)
            ->postJson('/api/v1/incidents', [
                'category_code' => 'suspicious_activity',
                'title' => 'South Sector Observation',
                'description' => 'Observed vehicle near southern checkpoint.',
                'occurred_at' => now('UTC')->subMinutes(10)->toISOString(),
                'reported_at' => now('UTC')->toISOString(),
                'latitude' => 6.4549,
                'longitude' => 3.3947,
            ], ['Idempotency-Key' => 'dash-scope-001'])
            ->assertCreated()
            ->json('data.uuid');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->asToken($tokSouth)
            ->post("/api/v1/incidents/{$incUuid}/evidence", [
                'file' => UploadedFile::fake()->createWithContent('south.png', $png),
                'source_declaration' => 'Patrol camera',
            ])
            ->assertCreated();

        // Officer North (ABAC-scoped) must see 0 incidents & 0 evidence items on dashboard (matching /incidents)
        $tokNorth = (string) $this->postJson('/api/v1/auth/login', [
            'email' => $officerNorth->email,
            'password' => 'StrongPass#2026!',
        ])->assertOk()->json('access_token');

        $this->asToken($tokNorth)
            ->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.scope', 'org_unit')
            ->assertJsonPath('data.org_node.code', 'SECTOR-NORTH')
            ->assertJsonPath('data.totals.incidents', 0)
            ->assertJsonPath('data.totals.evidence_items', 0)
            ->assertJsonPath('data.unit_totals', null);

        // Supervisor North (MFA + incidents.review) sees tenant-wide totals (1) AND unit totals (0) distinctly
        $supPre = (string) $this->postJson('/api/v1/auth/login', [
            'email' => $supervisorNorth->email,
            'password' => 'StrongPass#2026!',
        ])->assertOk()->json('access_token');
        $secret = (string) $this->asToken($supPre)->postJson('/api/v1/auth/mfa/setup')->assertOk()->json('secret');
        /** @var TotpService $totp */
        $totp = app(TotpService::class);
        $tokSup = (string) $this->asToken($supPre)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $totp->generateCode($secret)])
            ->assertOk()
            ->json('access_token');

        $this->asToken($tokSup)
            ->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.scope', 'tenant')
            ->assertJsonPath('data.org_node.code', 'SECTOR-NORTH')
            ->assertJsonPath('data.totals.incidents', 1)
            ->assertJsonPath('data.totals.evidence_items', 1)
            ->assertJsonPath('data.unit_totals.incidents', 0)
            ->assertJsonPath('data.unit_totals.evidence_items', 0);
    }
}
