<?php

use App\Enums\Auth\PermissionName;
use App\Enums\Auth\RoleName;
use Database\Seeders\InvestmentPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('añade permisos de inversión de forma idempotente y conserva concesiones previas', function (): void {
    Permission::findOrCreate('manual.custom', 'api');
    foreach (RoleName::cases() as $name) {
        Role::findOrCreate($name->value, 'api')->givePermissionTo('manual.custom');
    }

    $this->seed(InvestmentPermissionsSeeder::class);
    $this->seed(InvestmentPermissionsSeeder::class);

    expect(Permission::where('name', 'like', 'investment.%')->where('guard_name', 'api')->count())->toBe(14);

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    foreach (RoleName::cases() as $name) {
        $role = Role::findByName($name->value, 'api');
        expect($role->hasPermissionTo('manual.custom'))->toBeTrue();
        if ($name !== RoleName::SUPER_ADMIN) {
            expect($role->hasPermissionTo(PermissionName::INVESTMENT_CATALOGS_CREATE->value))->toBeFalse()
                ->and($role->hasPermissionTo(PermissionName::INVESTMENT_CATALOGS_UPDATE->value))->toBeFalse();
        }
    }

    foreach ([RoleName::DIRECTOR, RoleName::RESPONSABLE, RoleName::TECNICO] as $name) {
        $role = Role::findByName($name->value, 'api');
        foreach (['investment.catalogs.view', 'investment.projects.view', 'investment.sources.view', 'investment.budgets.view'] as $permission) {
            expect($role->hasPermissionTo($permission))->toBeTrue();
        }
        expect($role->hasPermissionTo(PermissionName::INVESTMENT_PROJECTS_DELETE->value))->toBeFalse();
    }

    $technician = Role::findByName(RoleName::TECNICO->value, 'api');
    foreach ([RoleName::DIRECTOR, RoleName::RESPONSABLE, RoleName::TECNICO, RoleName::COMUNICADOR] as $name) {
        expect(Role::findByName($name->value, 'api')->hasPermissionTo(PermissionName::INVESTMENT_PROJECTS_PUBLISH->value))
            ->toBe($name === RoleName::RESPONSABLE);
    }
    foreach (['investment.projects.create', 'investment.projects.update', 'investment.sources.create', 'investment.sources.update', 'investment.budgets.create', 'investment.budgets.revise'] as $permission) {
        expect($technician->hasPermissionTo($permission))->toBeTrue();
        expect(Role::findByName(RoleName::DIRECTOR->value, 'api')->hasPermissionTo($permission))->toBeFalse();
        expect(Role::findByName(RoleName::RESPONSABLE->value, 'api')->hasPermissionTo($permission))->toBeFalse();
        expect(Role::findByName(RoleName::COMUNICADOR->value, 'api')->hasPermissionTo($permission))->toBeFalse();
    }
});
