<?php

namespace App\Http\Controllers;

use App\Http\Requests\HierarchyStatisticsRequest;
use App\Services\Hierarchy\HierarchyService;
use App\Services\Hierarchy\VacancyStatisticsService;
use App\Services\HierarchyCache;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class HierarchyController extends Controller
{
    public function __construct(
        private readonly HierarchyService $hierarchy,
        private readonly VacancyStatisticsService $statistics,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('Hierarchy/Index', HierarchyCache::remember(fn () => $this->hierarchy->build()));
    }

    public function statistics(HierarchyStatisticsRequest $request, int $categoryId): JsonResponse
    {
        $data = $request->validated();

        return response()->json(HierarchyCache::statistics(
            $categoryId,
            'modal',
            $data['month'] ?? null,
            isset($data['grade_id']) ? (int) $data['grade_id'] : null,
            fn () => $this->statistics->forCategory($categoryId, $data['month'] ?? null, $data['grade_id'] ?? null),
        ));
    }
}
