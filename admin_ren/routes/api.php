<?php

use App\Http\Controllers\KlingWorkerController;
use Illuminate\Support\Facades\Route;

Route::post('kling/worker', KlingWorkerController::class)->middleware('throttle:90,1')->name('kling.worker');
Route::post('kling/equipo', [KlingWorkerController::class, 'desktop'])->middleware('throttle:90,1')->name('kling.desktop');
