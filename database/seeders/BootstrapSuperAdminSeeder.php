<?php

namespace Database\Seeders;

use App\Models\User;
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class BootstrapSuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = (string) config('wellpoint.bootstrap_super_admin.email');
        $password = (string) config('wellpoint.bootstrap_super_admin.password');

        if ($email === '' && $password === '') {
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($password) < 12) {
            throw new RuntimeException('Bootstrap super admin requires a valid email and a password of at least 12 characters.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => (string) config('wellpoint.bootstrap_super_admin.name'),
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'status' => 'active',
                'joined_project_at' => now(),
            ],
        );

        $user->assignRole(UserRole::SuperAdmin->value);
        $user->profile()->firstOrCreate([], ['locale' => 'th']);
    }
}
