<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('rideme.roles.user') as $name) {
            Role::findOrCreate($name, 'web');
        }

        foreach (config('rideme.roles.admin') as $name) {
            Role::findOrCreate($name, 'admin');
        }
    }
}
