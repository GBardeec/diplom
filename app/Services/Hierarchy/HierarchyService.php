<?php

namespace App\Services\Hierarchy;

use App\Models\VacancyCategory;
use App\Models\VacancyGroup;

class HierarchyService
{
    public function __construct(
        private readonly VacancyStatisticsService $statistics,
        private readonly CareerTransitionService $transitions,
    ) {
    }

    public function build(): array
    {
        $categories = VacancyCategory::with(['parent', 'group'])
            ->withCount('vacancies')
            ->orderBy('market_level')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($category) {
                $stats = $this->statistics->forCategory($category->id);

                return [
                    'id' => $category->id,
                    'external_id' => $category->external_id,
                    'title' => $category->title,
                    'alias' => $category->alias,
                    'description' => $category->description,
                    'level' => $category->level,
                    'market_level' => $category->market_level,
                    'market_salary_median' => $category->market_salary_median,
                    'market_salary_sample_size' => $category->market_salary_sample_size,
                    'parent_id' => $category->parent_id,
                    'group_id' => $category->group_id,
                    'group_title' => $category->group?->title,
                    'sort_order' => $category->sort_order,
                    'vacancies_count' => $category->vacancies_count,
                    'locations_count' => $stats['locations_count'],
                    'grades_count' => $stats['grades_count'],
                    'salary_stats' => $stats['salary_stats'],
                    'top_skills' => $stats['top_skills'],
                    'top_skills_by_grade' => $stats['top_skills_by_grade'],
                    'top_locations' => $stats['top_locations'],
                    'top_locations_by_grade' => $stats['top_locations_by_grade'],
                    'grades_distribution' => $stats['grades_distribution'],
                    'employment_stats' => $stats['employment_stats'],
                    'publication_timeline' => $stats['publication_timeline'],
                ];
            })
            ->values()
            ->all();

        $groups = VacancyGroup::all()->map(function ($group) {
            return [
                'id' => $group->id,
                'external_id' => $group->external_id,
                'title' => $group->title,
                'description' => $group->description,
            ];
        })->values()->all();

        return [
            'categories' => $categories,
            'groups' => $groups,
            'transitions' => $this->transitions->all(),
        ];
    }
}
