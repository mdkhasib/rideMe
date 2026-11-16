<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /** Creates the first super admin from ADMIN_EMAIL / ADMIN_PASSWORD in .env. */
    public function run(): void
    {
        $email = config('rideme.admin.email');
        $password = config('rideme.admin.password');

        if (! $email || ! $password) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set; no super admin created.');

            return;
        }

        $admin = Admin::firstOrCreate(
            ['email' => $email],
            ['name' => 'Super Admin', 'password' => $password],
        );

        $admin->syncRoles(['super_admin']);
    }
}
