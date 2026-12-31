<?php

namespace Database\Seeders;

use App\Enums\Auth\PermissionName;
use App\Enums\Auth\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PopulationPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            PermissionName::POPULATION_VIEW,
            PermissionName::POPULATION_CREATE,
            PermissionName::POPULATION_UPDATE,
            PermissionName::POPULATION_DELETE,
        ] as $permission) {
            Permission::findOrCreate($permission->value, 'api');
        }

        foreach ([RoleName::DIRECTOR, RoleName::RESPONSABLE, RoleName::TECNICO] as $role) {
            Role::findOrCreate($role->value, 'api')->givePermissionTo(PermissionName::POPULATION_VIEW->value);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
