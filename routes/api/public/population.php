<?php

use App\Http\Controllers\Api\Public\PopulationController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:public-api')->name('public.')->group(function (): void {
    Route::get('population', PopulationController::class)->name('population.show');
    Route::get('population/municipalities', [PopulationController::class, 'municipalities'])->name('population.municipalities');
});
