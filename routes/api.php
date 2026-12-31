<?php

use App\Http\Controllers\Api\Admin\AccessControl\AccessCatalogController;
use App\Http\Controllers\Api\Admin\AccessControl\UserCatalogController;
use App\Http\Controllers\Api\Admin\AccessControl\UserController;
use App\Http\Controllers\Api\Admin\AccessControl\UserStatusController;
use App\Http\Controllers\Api\Admin\AccessControl\UserTrashController;
use App\Http\Controllers\Api\Admin\Communication\NewsController;
use App\Http\Controllers\Api\Admin\Communication\NewsImageController;
use App\Http\Controllers\Api\Admin\Communication\NewsTrashController;
use App\Http\Controllers\Api\Admin\Communication\NewsVideoController;
use App\Http\Controllers\Api\Admin\People\OrganizationalUnitController;
use App\Http\Controllers\Api\Admin\People\PositionController;
use App\Http\Controllers\Api\Admin\People\ProfessionController;
use App\Http\Controllers\Api\Admin\People\StaffMemberController;
use App\Http\Controllers\Api\Admin\People\StaffMemberStatusController;
use App\Http\Controllers\Api\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/estado', function () {
    return response()->json([
        'success' => true,
        'message' => 'API SIMRED funcionando correctamente',
        'database' => 'PostgreSQL',
        'framework' => 'Laravel 13',
    ]);
});
Route::prefix('auth')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::post(
        '/refresh',
        [AuthController::class, 'refresh']
    )->middleware('throttle:refresh');

    Route::get(
        '/me',
        [AuthController::class, 'me']
    )->middleware([
        'auth:api',
        'account.active',
    ]);

    Route::post(
        '/logout',
        [AuthController::class, 'logout']
    )->middleware('auth:api');
});
Route::prefix('admin')
    ->middleware([
        'auth:api',
        'account.active',
    ])
    ->scopeBindings()->group(function () {

        require __DIR__.'/api/territory.php';
        require __DIR__.'/api/content.php';
        require __DIR__.'/api/investment.php';
        require __DIR__.'/api/municipal.php';
        require __DIR__.'/api/population.php';

        // NOTICIAS

        Route::get('/news', [NewsController::class, 'index'])->middleware('can:news.view');

        Route::post('/news', [
            NewsController::class,
            'store',
        ])->middleware('can:news.create');

        /*
|--------------------------------------------------------------------------
| Papelera de noticias
|--------------------------------------------------------------------------
*/

        Route::get(
            '/news/trash',
            [NewsTrashController::class, 'index']
        )->middleware('can:news.trash.view');

        Route::post(
            '/news/{news}/restore',
            [NewsTrashController::class, 'restore']
        )
            ->whereNumber('news')
            ->middleware('can:news.restore');

        Route::delete(
            '/news/{news}/force',
            [NewsTrashController::class, 'forceDelete']
        )
            ->whereNumber('news')
            ->middleware('can:news.force_delete');

        Route::get('/news/{news}', [
            NewsController::class,
            'show',
        ])->middleware('can:news.view');

        Route::put('/news/{news}', [
            NewsController::class,
            'update',
        ])->middleware('can:news.update');

        Route::patch('/news/{news}', [
            NewsController::class,
            'update',
        ])->middleware('can:news.update');

        Route::delete('/news/{news}', [
            NewsController::class,
            'destroy',
        ])->middleware('can:news.delete');

        // IMÁGENES

        Route::post('/news/{news}/images', [
            NewsImageController::class,
            'store',
        ])->middleware('can:news.update');

        Route::patch('/news/{news}/images/{image}', [
            NewsImageController::class,
            'update',
        ])->middleware('can:news.update');

        Route::put('/news/{news}/images/reorder', [
            NewsImageController::class,
            'reorder',
        ])->middleware('can:news.update');

        Route::delete('/news/{news}/images', [
            NewsImageController::class,
            'destroyMany',
        ])->middleware('can:news.update');

        Route::delete('/news/{news}/images/{image}', [
            NewsImageController::class,
            'destroy',
        ])->middleware('can:news.update');

        // VIDEOS

        Route::post('/news/{news}/videos', [
            NewsVideoController::class,
            'store',
        ])->middleware('can:news.update');

        Route::patch('/news/{news}/videos/{video}', [
            NewsVideoController::class,
            'update',
        ])->middleware('can:news.update');

        Route::put('/news/{news}/videos/reorder', [
            NewsVideoController::class,
            'reorder',
        ])->middleware('can:news.update');

        Route::delete('/news/{news}/videos/{video}', [
            NewsVideoController::class,
            'destroy',
        ])->middleware('can:news.update');

        /*


        /*
        |--------------------------------------------------------------------------
        | Access control catalogs
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/access/roles',
            [AccessCatalogController::class, 'roles']
        )->middleware('can:roles.view');

        Route::get(
            '/access/permissions',
            [AccessCatalogController::class, 'permissions']
        )->middleware('can:permissions.view');

        /*
             |--------------------------------------------------------------------------
             | Organizational Units
             |--------------------------------------------------------------------------
             */

        Route::get(
            '/organizational-units',
            [OrganizationalUnitController::class, 'index']
        )->middleware('can:organizational_units.view');

        Route::post(
            '/organizational-units',
            [OrganizationalUnitController::class, 'store']
        )->middleware('can:organizational_units.create');

        Route::get(
            '/organizational-units/{organizationalUnit}',
            [OrganizationalUnitController::class, 'show']
        )->middleware('can:organizational_units.view');

        Route::patch(
            '/organizational-units/{organizationalUnit}',
            [OrganizationalUnitController::class, 'update']
        )->middleware('can:organizational_units.update');

        Route::delete(
            '/organizational-units/{organizationalUnit}',
            [OrganizationalUnitController::class, 'destroy']
        )->middleware('can:organizational_units.delete');

        /*
        |--------------------------------------------------------------------------
        | Positions
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/positions',
            [PositionController::class, 'index']
        )->middleware('can:positions.view');

        Route::post(
            '/positions',
            [PositionController::class, 'store']
        )->middleware('can:positions.create');

        Route::get(
            '/positions/{position}',
            [PositionController::class, 'show']
        )->middleware('can:positions.view');

        Route::patch(
            '/positions/{position}',
            [PositionController::class, 'update']
        )->middleware('can:positions.update');

        Route::delete(
            '/positions/{position}',
            [PositionController::class, 'destroy']
        )->middleware('can:positions.delete');

        /*
        |--------------------------------------------------------------------------
        | Professions
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/professions',
            [ProfessionController::class, 'index']
        )->middleware('can:professions.view');

        Route::post(
            '/professions',
            [ProfessionController::class, 'store']
        )->middleware('can:professions.create');

        Route::get(
            '/professions/{profession}',
            [ProfessionController::class, 'show']
        )->middleware('can:professions.view');

        Route::patch(
            '/professions/{profession}',
            [ProfessionController::class, 'update']
        )->middleware('can:professions.update');

        Route::delete(
            '/professions/{profession}',
            [ProfessionController::class, 'destroy']
        )->middleware('can:professions.delete');

        /*
        |--------------------------------------------------------------------------
        | Staff
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/staff-members',
            [StaffMemberController::class, 'index']
        )->middleware('can:staff.view');

        Route::post(
            '/staff-members',
            [StaffMemberController::class, 'store']
        )->middleware('can:staff.create');

        Route::get(
            '/staff-members/{staffMember}',
            [StaffMemberController::class, 'show']
        )->middleware('can:staff.view');

        Route::patch(
            '/staff-members/{staffMember}',
            [StaffMemberController::class, 'update']
        )->middleware('can:staff.update');

        Route::patch(
            '/staff-members/{staffMember}/status',
            StaffMemberStatusController::class
        )->middleware('can:staff.status.update');

        Route::delete(
            '/staff-members/{staffMember}',
            [StaffMemberController::class, 'destroy']
        )->middleware('can:staff.delete');

        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/users',
            [UserController::class, 'index']
        )->middleware('can:users.view');

        Route::get(
            '/users/trash',
            [UserTrashController::class, 'index']
        )->middleware('can:users.trash.view');

        Route::post(
            '/users',
            [UserController::class, 'store']
        )->middleware([
            'can:users.create',
            'can:roles.assign',
        ]);

        Route::get('/users/catalogs', UserCatalogController::class);

        Route::get(
            '/users/{user}',
            [UserController::class, 'show']
        )->middleware('can:users.view');

        Route::patch(
            '/users/{user}',
            [UserController::class, 'update']
        )->middleware('can:users.update');

        Route::put(
            '/users/{user}/role',
            [UserController::class, 'updateRole']
        )->middleware('can:roles.assign');

        Route::patch(
            '/users/{user}/status',
            UserStatusController::class
        )->middleware('can:users.status.update');

        Route::post(
            '/users/{user}/restore',
            [UserTrashController::class, 'restore']
        )
            ->whereNumber('user')
            ->middleware('can:users.restore');

        Route::delete(
            '/users/{user}',
            [UserController::class, 'destroy']
        )->middleware('can:users.delete');
    });
