<?php

use App\Http\Controllers\HierarchyController;
use App\Http\Controllers\RecommendationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home');
})->name('home');

Route::get('/competency-analysis', function () {
    return redirect()->route('recommendations.index');
})->name('competency.analysis');

Route::get('/hierarchy-structure', [HierarchyController::class, 'index'])->name('hierarchy.structure');
Route::get('/hierarchy-structure/categories/{categoryId}/statistics', [HierarchyController::class, 'statistics'])->whereNumber('categoryId')->name('hierarchy.statistics');

Route::get('/recommendations', [RecommendationController::class, 'index'])->name('recommendations.index');
Route::get('/recommendations/{reportUuid}', [RecommendationController::class, 'show'])->name('recommendations.show');
