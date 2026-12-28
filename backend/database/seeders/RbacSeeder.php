<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Iam\Models\Permission;
use App\Modules\Iam\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'tenancy.config.update', 'module' => 'tenancy', 'description' => 'Update tenant configuration and branding'],
            ['slug' => 'tenancy.org.read', 'module' => 'tenancy', 'description' => 'Read organisational hierarchy'],
            ['slug' => 'tenancy.org.manage', 'module' => 'tenancy', 'description' => 'Create and manage organisational units'],
            ['slug' => 'audit.read', 'module' => 'audit', 'description' => 'Read tenant audit events'],
            ['slug' => 'incidents.create', 'module' => 'incidents', 'description' => 'Create officer incident reports'],
            ['slug' => 'incidents.read', 'module' => 'incidents', 'description' => 'Read tenant incident reports'],
            ['slug' => 'incidents.review', 'module' => 'workflow', 'description' => 'Review and verify incidents'],
            ['slug' => 'evidence.upload', 'module' => 'evidence', 'description' => 'Upload digital evidence'],
            ['slug' => 'evidence.download', 'module' => 'evidence', 'description' => 'Download authorised digital evidence'],
            ['slug' => 'community.submit', 'module' => 'community', 'description' => 'Submit community incident reports'],
            ['slug' => 'community.review', 'module' => 'community', 'description' => 'Review unverified community submissions'],
        ];

        $permissionMap = [];
        foreach ($permissions as $item) {
            $perm = Permission::query()->firstOrCreate(
                ['slug' => $item['slug']],
                ['module' => $item['module'], 'description' => $item['description']],
            );
            $permissionMap[$perm->slug] = $perm->id;
        }

        $roles = [
            'tenant_admin' => [
                'name' => 'Tenant Administrator',
                'requires_mfa' => true,
                'permissions' => array_keys($permissionMap),
            ],
            'agency_admin' => [
                'name' => 'Agency Administrator',
                'requires_mfa' => true,
                'permissions' => ['tenancy.org.read', 'tenancy.org.manage', 'incidents.read', 'incidents.review', 'community.review'],
            ],
            'supervisory_officer' => [
                'name' => 'Supervisory Officer',
                'requires_mfa' => true,
                'permissions' => ['tenancy.org.read', 'incidents.create', 'incidents.read', 'incidents.review', 'evidence.upload', 'evidence.download', 'community.review'],
            ],
            'field_officer' => [
                'name' => 'Field Reporting Officer',
                'requires_mfa' => false,
                'permissions' => ['tenancy.org.read', 'incidents.create', 'incidents.read', 'evidence.upload'],
            ],
            'intelligence_officer' => [
                'name' => 'Intelligence / Review Officer',
                'requires_mfa' => true,
                'permissions' => ['tenancy.org.read', 'incidents.read', 'incidents.review', 'evidence.download', 'community.review'],
            ],
            'evidence_custodian' => [
                'name' => 'Evidence Custodian',
                'requires_mfa' => true,
                'permissions' => ['tenancy.org.read', 'incidents.read', 'evidence.upload', 'evidence.download', 'audit.read'],
            ],
            'auditor' => [
                'name' => 'Auditor',
                'requires_mfa' => true,
                'permissions' => ['tenancy.org.read', 'audit.read'],
            ],
            'community_reporter' => [
                'name' => 'Community Reporter',
                'requires_mfa' => false,
                'permissions' => ['community.submit'],
            ],
        ];

        foreach ($roles as $slug => $meta) {
            $role = Role::query()->firstOrCreate(
                ['tenant_id' => null, 'slug' => $slug],
                [
                    'name' => $meta['name'],
                    'is_system' => true,
                    'requires_mfa' => $meta['requires_mfa'],
                ],
            );

            $role->permissions()->sync(
                array_map(fn (string $p) => $permissionMap[$p], $meta['permissions']),
            );
        }
    }
}
