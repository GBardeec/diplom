<?php

use App\Http\Controllers\Api\RecommendationReportController;
use Illuminate\Support\Facades\Route;

Route::post('/recommendations', [RecommendationReportController::class, 'store'])->middleware('throttle:10,1,report-create:');
Route::get('/recommendations/{reportUuid}', [RecommendationReportController::class, 'show'])->middleware('throttle:60,1,report-read:');
