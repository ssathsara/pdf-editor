<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Spatie roles are the single source of truth for role → permission mapping.
 * Platform roles (super-admin, admin, user) are assigned to users; the
 * contextual roles (team-manager, editor, reviewer, signer, viewer) are
 * referenced by organization memberships, team folders and document shares.
 * Idempotent: safe to re-run on deploy.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'documents.view', 'documents.create', 'documents.edit', 'documents.delete',
        'documents.download', 'documents.share', 'documents.comment', 'documents.sign',
        'documents.manage_signatures', 'documents.manage_templates', 'documents.manage_workflows',
        'teams.manage', 'users.manage', 'admin.manage', 'billing.manage',
    ];

    public const ROLES = [
        'super-admin' => '*',
        'admin' => [
            'documents.view', 'documents.create', 'documents.edit', 'documents.delete', 'documents.download',
            'documents.share', 'documents.comment', 'documents.sign', 'documents.manage_signatures',
            'documents.manage_templates', 'documents.manage_workflows',
            'teams.manage', 'users.manage', 'admin.manage',
        ],
        'user' => [
            'documents.view', 'documents.create', 'documents.edit', 'documents.delete', 'documents.download',
            'documents.share', 'documents.comment', 'documents.sign', 'documents.manage_signatures',
            'documents.manage_templates', 'documents.manage_workflows',
        ],
        'team-manager' => [
            'documents.view', 'documents.create', 'documents.edit', 'documents.delete', 'documents.download',
            'documents.share', 'documents.comment', 'documents.sign', 'documents.manage_signatures',
            'documents.manage_templates', 'documents.manage_workflows', 'teams.manage',
        ],
        'editor' => ['documents.view', 'documents.edit', 'documents.comment', 'documents.download'],
        'reviewer' => ['documents.view', 'documents.comment', 'documents.download'],
        'signer' => ['documents.view', 'documents.sign', 'documents.download'],
        'viewer' => ['documents.view', 'documents.download'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::ROLES as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            // Only seed defaults on first creation so admin edits survive re-seeding.
            if ($role->wasRecentlyCreated || $role->permissions()->count() === 0) {
                $role->syncPermissions($permissions === '*' ? self::PERMISSIONS : $permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
