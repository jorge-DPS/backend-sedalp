<?php

use App\Http\Controllers\Api\Public\ThematicAreaController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:public-api')->name('public.')->group(function (): void {
    Route::get('thematic-areas', ThematicAreaController::class)->name('thematic-areas.index');
});
