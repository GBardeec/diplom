<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecommendationReportRequest;
use App\Services\Reports\RecommendationReportService;
use Illuminate\Http\JsonResponse;

class RecommendationReportController extends Controller
{
    public function __construct(private readonly RecommendationReportService $reports)
    {
    }

    public function store(StoreRecommendationReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->create($request->validated())], 201);
    }

    public function show(string $reportUuid): JsonResponse
    {
        return response()->json(['data' => $this->reports->get($reportUuid)]);
    }
}
