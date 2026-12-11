<?php

namespace Database\Seeders;

use App\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'profile.manage',
            'users.view',
            'users.manage',
            'roles.manage',
            'departments.view',
            'departments.manage',
            'steps.submit',
            'evidences.review',
            'activities.view',
            'activities.submit',
            'activities.manage',
            'points.view',
            'points.manage',
            'challenges.view',
            'challenges.join',
            'challenges.manage',
            'badges.manage',
            'leaderboard.view',
            'rewards.view',
            'rewards.redeem',
            'rewards.manage',
            'reports.view',
            'reports.export',
            'fraud.review',
            'audit.view',
            'settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $staffPermissions = [
            'dashboard.view',
            'profile.manage',
            'steps.submit',
            'activities.view',
            'activities.submit',
            'points.view',
            'challenges.view',
            'challenges.join',
            'leaderboard.view',
            'rewards.view',
            'rewards.redeem',
        ];

        $adminPermissions = array_values(array_diff($permissions, [
            'roles.manage',
            'audit.view',
            'settings.manage',
        ]));

        Role::findOrCreate(UserRole::Staff->value, 'web')->syncPermissions($staffPermissions);
        Role::findOrCreate(UserRole::Admin->value, 'web')->syncPermissions($adminPermissions);
        Role::findOrCreate(UserRole::SuperAdmin->value, 'web')->syncPermissions($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
