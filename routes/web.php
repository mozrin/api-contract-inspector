<?php

use App\Http\Controllers\InspectorController;
use Illuminate\Support\Facades\Route;

Route::get('/', [InspectorController::class, 'index'])->name('inspector');
Route::post('/compare', [InspectorController::class, 'compare'])->name('compare');
