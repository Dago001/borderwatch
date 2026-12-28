<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Workflow\Services\TenantWorkflowBootstrapper;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GeospatialAnalyticsAndLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $fieldOfficerA;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->tenantA = Tenant::create(['code' => 'ng-pilot', 'name' => 'Nigeria Pilot Tenant']);
        $this->tenantB = Tenant::create(['code' => 'other-tenant', 'name' => 'Other Country Tenant']);

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($this->tenantA);
        $bootstrapper->bootstrap($this->tenantB);

        $fieldRole = Role::where('slug', 'field_officer')->firstOrFail();
        $adminRole = Role::where('slug', 'tenant_admin')->firstOrFail();

        $this->fieldOfficerA = User::create([
            'name' => 'Field Officer A',
            'email' => 'geo-field-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->fieldOfficerA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $fieldRole->id,
        ]);

        $this->adminA = User::create([
            'name' => 'Tenant Admin A',
            'email' => 'geo-admin-a@example.test',
            'password' => Hash::make('StrongPass#2026!'),
        ]);
        Membership::create([
            'user_id' => $this->adminA->id,
            'tenant_id' => $this->tenantA->id,
            'role_id' => $adminRole->id,
        ]);

        $this->adminB = User::create([
            'name' => 'Tenant Admin B',
            'email' => 'geo-admin-b@example.test',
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

    public function test_geospatial_radius_search_and_permission_aware_coordinate_redaction(): void
    {
        $fieldToken = $this->fieldOfficerA->createToken('field')->plainTextToken;
        $adminToken = $this->adminA->createToken('admin')->plainTextToken;

        // Near Seme corridor (synthetic)
        $this->asToken($fieldToken)->postJson('/api/v1/incidents', [
            'category_code' => 'infrastructure_damage',
            'title' => 'Synthetic Marker Damage A',
            'description' => 'Damaged marker at corridor A.',
            'border_area' => 'Corridor A',
            'occurred_at' => now('UTC')->subHours(2)->toISOString(),
            'reported_at' => now('UTC')->subHour()->toISOString(),
            'latitude' => 6.3792123,
            'longitude' => 2.7073456,
        ])->assertStatus(201);

        // Far away point (> 500 km north)
        $this->asToken($fieldToken)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'title' => 'Distant Northern Point',
            'description' => 'Far outside the 10 km search radius.',
            'border_area' => 'Northern Sector',
            'occurred_at' => now('UTC')->subHours(2)->toISOString(),
            'reported_at' => now('UTC')->subHour()->toISOString(),
            'latitude' => 12.9900,
            'longitude' => 7.6000,
        ])->assertStatus(201);

        // Field officer (no incidents.review) gets approximate rounded coordinates
        $fieldGeo = $this->asToken($fieldToken)
            ->getJson('/api/v1/geospatial/incidents?lat=6.38&lon=2.71&radius_km=10')
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('meta.coordinate_precision', 'approximate');

        $this->assertSame(6.38, $fieldGeo->json('features.0.geometry.coordinates.1'));

        // Supervisor/Admin gets exact coordinates
        $adminGeo = $this->asToken($adminToken)
            ->getJson('/api/v1/geospatial/incidents?lat=6.38&lon=2.71&radius_km=10')
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('meta.coordinate_precision', 'exact');

        $this->assertEqualsWithDelta(6.3792123, (float) $adminGeo->json('features.0.geometry.coordinates.1'), 0.0001);
    }

    public function test_isolated_python_analytics_detects_duplicates_and_isolates_tenants(): void
    {
        $adminTokenA = $this->adminA->createToken('admin-a')->plainTextToken;
        $adminTokenB = $this->adminB->createToken('admin-b')->plainTextToken;

        // Create two closely located similar incidents in Tenant A
        $this->asToken($adminTokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'infrastructure_damage',
            'title' => 'Damaged perimeter gate Sector 4',
            'description' => 'Broken perimeter gate near Sector 4 patrol post.',
            'border_area' => 'Sector 4',
            'occurred_at' => now('UTC')->subHours(3)->toISOString(),
            'reported_at' => now('UTC')->subHours(2)->toISOString(),
            'latitude' => 6.3792,
            'longitude' => 2.7073,
        ])->assertStatus(201);

        $this->asToken($adminTokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'infrastructure_damage',
            'title' => 'Sector 4 perimeter gate damaged',
            'description' => 'Broken perimeter gate reported near Sector 4 patrol post.',
            'border_area' => 'Sector 4',
            'occurred_at' => now('UTC')->subHours(2)->toISOString(),
            'reported_at' => now('UTC')->subHour()->toISOString(),
            'latitude' => 6.3795,
            'longitude' => 2.7075,
        ])->assertStatus(201);

        // Tenant A analytics detects potential duplicate + explainability metadata
        $analyticsA = $this->asToken($adminTokenA)
            ->getJson('/api/v1/analytics/summary?days=30')
            ->assertOk()
            ->assertJsonPath('data.advisory_only', true)
            ->assertJsonPath('data.totals.incidents_analysed', 2)
            ->assertJsonCount(1, 'data.related_and_duplicate_candidates')
            ->assertJsonPath('data.related_and_duplicate_candidates.0.classification', 'potential_duplicate');

        $this->assertNotEmpty($analyticsA->json('data.explainability.known_limitations'));

        // Tenant B analytics MUST see 0 incidents (Security Test Case #12: no cross-tenant analytics leak)
        $this->asToken($adminTokenB)
            ->getJson('/api/v1/analytics/summary?days=30')
            ->assertOk()
            ->assertJsonPath('data.totals.incidents_analysed', 0)
            ->assertJsonCount(0, 'data.related_and_duplicate_candidates');
    }

    public function test_dashboard_metrics_and_legal_hold_deletion_protection(): void
    {
        $adminTokenA = $this->adminA->createToken('admin-a')->plainTextToken;

        $incident = $this->asToken($adminTokenA)->postJson('/api/v1/incidents', [
            'category_code' => 'suspicious_activity',
            'title' => 'Legal Hold Protected Incident',
            'description' => 'Must not be deleted while under active legal hold.',
            'occurred_at' => now('UTC')->subHour()->toISOString(),
            'reported_at' => now('UTC')->toISOString(),
        ])->assertStatus(201);

        $incidentUuid = (string) $incident->json('data.uuid');

        // Configure retention policy
        $this->asToken($adminTokenA)->postJson('/api/v1/lifecycle/policies', [
            'record_type' => 'incident',
            'data_classification' => 'restricted',
            'lawful_purpose' => 'Statutory border incident record-keeping',
            'retention_days' => 1825,
        ])->assertStatus(201);

        // Eligible before legal hold
        $this->asToken($adminTokenA)->postJson('/api/v1/lifecycle/check-deletion', [
            'target_type' => 'incident',
            'target_uuid' => $incidentUuid,
        ])->assertOk()->assertJsonPath('data.eligible_for_retention_action', true);

        // Place legal hold -> deletion MUST be blocked (409 Conflict)
        $this->asToken($adminTokenA)->postJson('/api/v1/lifecycle/legal-holds', [
            'target_type' => 'incident',
            'target_uuid' => $incidentUuid,
            'reference_code' => 'LH-2026-001',
            'reason' => 'Pending official administrative inquiry.',
        ])->assertStatus(201);

        $this->asToken($adminTokenA)->postJson('/api/v1/lifecycle/check-deletion', [
            'target_type' => 'incident',
            'target_uuid' => $incidentUuid,
        ])->assertStatus(409)->assertJsonPath('title', 'Protected by Active Legal Hold');

        // Dashboard reflects exact real DB counts
        $this->asToken($adminTokenA)->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.totals.incidents', 1)
            ->assertJsonPath('data.totals.active_legal_holds', 1);

        // Tenant B cannot place a legal hold on Tenant A's incident (404)
        $adminTokenB = $this->adminB->createToken('admin-b-lh')->plainTextToken;
        $this->asToken($adminTokenB)->postJson('/api/v1/lifecycle/legal-holds', [
            'target_type' => 'incident',
            'target_uuid' => $incidentUuid,
            'reference_code' => 'LH-CROSS-001',
            'reason' => 'Cross-tenant hold attempt must fail.',
        ])->assertStatus(404);
    }
}
