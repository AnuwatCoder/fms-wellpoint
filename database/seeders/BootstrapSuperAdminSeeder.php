<?php

namespace Database\Seeders;

use App\Models\User;
use App\UserRole;
use Illuminate\Database\Seeder;
use RuntimeException;

class BootstrapSuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = (string) config('wellpoint.bootstrap_super_admin.email');

        if ($email === '') {
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Bootstrap super admin requires a valid email.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => (string) config('wellpoint.bootstrap_super_admin.name'),
                'password' => null,
                'email_verified_at' => now(),
                'status' => 'active',
                'joined_project_at' => now(),
            ],
        );

        if ($user->password !== null) {
            $user->forceFill(['password' => null])->save();
        }

        $user->assignRole(UserRole::SuperAdmin->value);
        $user->profile()->firstOrCreate([], ['locale' => 'th']);
    }
}
