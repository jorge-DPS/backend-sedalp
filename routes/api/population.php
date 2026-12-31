<?php

use App\Http\Controllers\Api\Admin\Population\CensusController;
use App\Http\Controllers\Api\Admin\Population\CensusPopulationController;
use App\Http\Controllers\Api\Admin\Population\PopulationImportController;
use Illuminate\Support\Facades\Route;

Route::prefix('population')->name('population.')->group(function (): void {
    Route::apiResource('censuses', CensusController::class)
        ->whereNumber('census')
        ->middlewareFor(['index', 'show'], 'can:population.view')
        ->middlewareFor('store', 'can:population.create')
        ->middlewareFor('update', 'can:population.update')
        ->middlewareFor('destroy', 'can:population.delete');

    Route::controller(CensusPopulationController::class)->group(function (): void {
        Route::get('municipalities/{municipality}', 'show')
            ->whereNumber('municipality')->withTrashed()->middleware('can:population.view')->name('municipalities.show');

        Route::prefix('censuses/{census}/municipalities/{municipality}/{area}/{sex}')
            ->whereNumber(['census', 'municipality'])
            ->whereIn('area', ['urban', 'rural'])
            ->whereIn('sex', ['male', 'female'])
            ->name('groups.')
            ->group(function (): void {
                Route::put('/', 'update')->withTrashed()->withoutScopedBindings()->middleware('can:population.update')->name('update');
                Route::delete('/', 'destroy')->withTrashed()->withoutScopedBindings()->middleware('can:population.delete')->name('destroy');
            });
    });

    Route::post('censuses/{census}/import', PopulationImportController::class)
        ->whereNumber('census')
        ->middleware(['can:population.create', 'can:population.update', 'throttle:20,1'])
        ->name('import');
});
