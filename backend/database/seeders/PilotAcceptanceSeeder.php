<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Iam\Models\Membership;
use App\Modules\Iam\Models\Role;
use App\Modules\Tenancy\Models\Country;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantConfig;
use App\Modules\Workflow\Services\TenantWorkflowBootstrapper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Synthetic two-tenant acceptance seeder for staging/pilot verification ONLY.
 * Uses strictly synthetic test accounts and demo data — never real government data.
 */
class PilotAcceptanceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $ng = Country::query()->firstOrCreate(
            ['iso_alpha2' => 'NG'],
            ['iso_alpha3' => 'NGA', 'name' => 'Nigeria', 'default_timezone' => 'Africa/Lagos', 'default_locale' => 'en'],
        );
        $gh = Country::query()->firstOrCreate(
            ['iso_alpha2' => 'GH'],
            ['iso_alpha3' => 'GHA', 'name' => 'Ghana', 'default_timezone' => 'Africa/Accra', 'default_locale' => 'en'],
        );

        $tenantA = Tenant::query()->firstOrCreate(
            ['code' => 'ng-pilot'],
            [
                'country_id' => $ng->id,
                'name' => 'Nigeria Pilot Tenant (Synthetic)',
                'deployment_model' => 'dedicated',
                'data_residency_region' => 'ng-sovereign',
            ],
        );

        TenantConfig::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $tenantA->id],
            [
                'theme_key' => 'ng-nds',
                'institution_name' => 'BORDERWATCH — Nigeria Pilot Configuration',
                'primary_color_hex' => '#007345',
                'default_locale' => 'en',
                'supported_locales' => ['en', 'ha', 'fr'],
                'timezone' => 'Africa/Lagos',
                'is_official_government_deployment' => false,
                'enforce_org_node_scoping' => true,
                'community_policy' => ['allow_anonymous_public' => true],
                'pilot_notice' => 'Pilot configuration (NDS #007345). Synthetic staging test environment.',
            ],
        );

        $tenantB = Tenant::query()->firstOrCreate(
            ['code' => 'gh-pilot'],
            [
                'country_id' => $gh->id,
                'name' => 'Ghana Pilot Tenant (Synthetic)',
                'deployment_model' => 'dedicated',
                'data_residency_region' => 'gh-sovereign',
            ],
        );

        TenantConfig::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $tenantB->id],
            [
                'theme_key' => 'default',
                'institution_name' => 'BORDERWATCH — Ghana Pilot (Synthetic)',
                'primary_color_hex' => '#1B365D',
                'default_locale' => 'en',
                'supported_locales' => ['en'],
                'timezone' => 'Africa/Accra',
                'is_official_government_deployment' => false,
                'enforce_org_node_scoping' => false,
                'community_policy' => ['allow_anonymous_public' => true],
            ],
        );

        /** @var TenantWorkflowBootstrapper $bootstrapper */
        $bootstrapper = app(TenantWorkflowBootstrapper::class);
        $bootstrapper->bootstrap($tenantA);
        $bootstrapper->bootstrap($tenantB);

        $sectorNorth = OrgNode::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantA->id, 'code' => 'CMD-NORTH'],
            ['node_type' => 'command', 'name' => 'Northern Sector Command (Synthetic)'],
        );
        $postNorth1 = OrgNode::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantA->id, 'code' => 'POST-N1'],
            ['parent_id' => $sectorNorth->id, 'node_type' => 'border_post', 'name' => 'North Control Post 1 (Synthetic)'],
        );
        $sectorSouth = OrgNode::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantA->id, 'code' => 'CMD-SOUTH'],
            ['node_type' => 'command', 'name' => 'Southern Sector Command (Synthetic)'],
        );

        $accounts = [
            ['email' => 'admin.ng@pilot.test', 'name' => 'Synthetic Admin NG', 'tenant' => $tenantA, 'role' => 'tenant_admin', 'org' => null],
            ['email' => 'supervisor.ng@pilot.test', 'name' => 'Synthetic Supervisor NG', 'tenant' => $tenantA, 'role' => 'supervisory_officer', 'org' => $sectorNorth->id],
            ['email' => 'officer.north@pilot.test', 'name' => 'Synthetic Field Officer North', 'tenant' => $tenantA, 'role' => 'field_officer', 'org' => $postNorth1->id],
            ['email' => 'officer.south@pilot.test', 'name' => 'Synthetic Field Officer South', 'tenant' => $tenantA, 'role' => 'field_officer', 'org' => $sectorSouth->id],
            ['email' => 'custodian.ng@pilot.test', 'name' => 'Synthetic Evidence Custodian NG', 'tenant' => $tenantA, 'role' => 'evidence_custodian', 'org' => null],
            ['email' => 'auditor.ng@pilot.test', 'name' => 'Synthetic Auditor NG', 'tenant' => $tenantA, 'role' => 'auditor', 'org' => null],
            ['email' => 'admin.gh@pilot.test', 'name' => 'Synthetic Admin GH', 'tenant' => $tenantB, 'role' => 'tenant_admin', 'org' => null],
            ['email' => 'officer.gh@pilot.test', 'name' => 'Synthetic Field Officer GH', 'tenant' => $tenantB, 'role' => 'field_officer', 'org' => null],
        ];

        foreach ($accounts as $acc) {
            $role = Role::query()->where('slug', $acc['role'])->firstOrFail();
            $user = User::query()->updateOrCreate(
                ['email' => $acc['email']],
                [
                    'name' => $acc['name'],
                    'password' => Hash::make('PilotTest#2026!'),
                    'status' => 'active',
                    'mfa_enabled' => false,
                    'mfa_secret_encrypted' => null,
                ],
            );

            Membership::query()->updateOrCreate(
                ['user_id' => $user->id, 'tenant_id' => $acc['tenant']->id],
                [
                    'role_id' => $role->id,
                    'org_node_id' => $acc['org'],
                    'status' => 'active',
                ],
            );
        }
    }
}
