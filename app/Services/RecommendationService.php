<?php

namespace App\Services;

use App\Models\Qualification;
use App\Models\Skill;
use App\Models\Vacancy;
use App\Models\VacancyCategory;
use App\Services\Recommendations\DevelopmentPlanService;
use App\Services\Recommendations\ProfessionalLevelService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RecommendationService
{
    private const MAX_VACANCIES = 500;
    private const MAX_DIRECTIONS = 3;
    private const MAX_SKILL_GAPS = 5;

    public function __construct(
        private readonly ProfessionalLevelService $levels,
        private readonly DevelopmentPlanService $plans,
    ) {
    }

    public function recommend(array $filters): array
    {
        $skills = $filters['skills'] ?? [];
        $vacancies = $this->marketQuery($filters, $skills)->limit(self::MAX_VACANCIES)->get();
        $qualifications = Qualification::orderBy('id')->get();
        if ($qualifications->isEmpty()) {
            throw new \App\Exceptions\MarketDataUnavailableException();
        }
        $current = $this->levels->currentLevel($filters, $vacancies, $qualifications);
        $next = $qualifications
            ->filter(fn ($item) => $this->levels->levelRank($item) > $this->levels->levelRank($current))
            ->sortBy(fn ($item) => $this->levels->levelRank($item))
            ->first();
        $nextVacancies = $next ? $this->nextLevelVacancies($filters, $next) : collect();
        $opportunities = $this->opportunities($vacancies, $skills);
        $gaps = $this->skillGaps($nextVacancies, $skills);
        $directions = $this->directions($filters, $skills, $current, $next);
        $primaryDirection = $directions[0] ?? null;
        $assessment = $this->levels->assessment($filters, $current);

        return [
            'profile' => [
                'current_level' => $current->title,
                'basis' => 'По самооценке опыта и ответственности. Навыки используются для выбора ролей и плана развития.',
                'skills_count' => count($skills),
            ],
            'opportunities' => $opportunities,
            'directions' => $directions,
            'growth' => [
                'next_level' => $next?->title,
                'skills_to_build' => $gaps,
            ],
            'assessment' => $assessment,
            'portfolio_evidence' => $this->plans->portfolioEvidence($current, $next, $gaps),
            'roadmap' => $this->plans->roadmap($current, $next, $primaryDirection['skills_to_build'] ?? []),
            'roadmap_direction' => $primaryDirection['group'] ?? null,
            'meta' => [
                'total' => $vacancies->count(),
                'message' => $skills ? 'Профиль составлен по вашим навыкам и данным вакансий.' : 'Добавьте навыки, чтобы сделать профиль точнее.',
            ],
        ];
    }

    private function marketQuery(array $filters, array $skills): Builder
    {
        $query = Vacancy::query()->where('archived', false)->where('hidden', false)
            ->with(['categories.group', 'qualification', 'salary', 'skills', 'locations']);
        if (!empty($filters['category_id'])) {
            $query->whereHas('categories', fn (Builder $q) => $q->whereKey($filters['category_id']));
        } elseif (!empty($filters['group_id'])) {
            $query->whereHas('categories', fn (Builder $q) => $q->where('group_id', $filters['group_id']));
        }
        if ($skills) {
            $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skills));
        }

        return $query;
    }

    private function nextLevelVacancies(array $filters, Qualification $next): Collection
    {
        $marketFilters = $filters;
        $categoryId = $marketFilters['category_id'] ?? null;
        $marketFilters['category_id'] = null;

        if (empty($marketFilters['group_id']) && $categoryId) {
            $marketFilters['group_id'] = VacancyCategory::query()->whereKey($categoryId)->value('group_id');
        }

        return $this->marketQuery($marketFilters, [])
            ->where('qualification_id', $next->id)
            ->limit(self::MAX_VACANCIES)
            ->get();
    }

    private function opportunities(Collection $vacancies, array $skillIds): array
    {
        return $this->categorizedVacancies($vacancies)
            ->groupBy(fn (array $item) => $item['category']->id)
            ->map(function (Collection $items) use ($skillIds) {
                $vacancies = $items->pluck('vacancy')->unique('id')->values();
                $category = $items->first()['category'];
                $matched = $vacancies->flatMap->skills->whereIn('id', $skillIds)->unique('id')->count();
                $marketSkills = $vacancies->flatMap->skills->unique('id')->count();
                $salary = $vacancies->pluck('salary')->filter()->map(fn ($item) => $item->from ?: $item->to)->filter()->avg();

                return [
                    'category_id' => $category->id,
                    'title' => $category->title,
                    'group' => $category->group?->title,
                    'fit' => $marketSkills ? min(100, round($matched / min($marketSkills, max(1, count($skillIds))) * 100)) : 0,
                    'vacancies_count' => $vacancies->count(),
                    'salary' => $salary ? round($salary) : null,
                    'market_level' => $category->market_level,
                    'market_salary_median' => $category->market_salary_median,
                ];
            })->sortByDesc('fit')->take(self::MAX_DIRECTIONS)->values()->all();
    }

    private function categorizedVacancies(Collection $vacancies): Collection
    {
        return $vacancies->flatMap(fn (Vacancy $vacancy) => $vacancy->categories
            ->map(fn (VacancyCategory $category) => ['vacancy' => $vacancy, 'category' => $category]));
    }

    private function skillGaps(Collection $vacancies, array $skillIds): array
    {
        $total = $vacancies->count();
        if (!$total) {
            return [];
        }

        return $vacancies->flatMap->skills
            ->reject(fn ($skill) => in_array($skill->id, $skillIds, true))
            ->groupBy('id')
            ->sortByDesc(fn ($items) => $items->count())
            ->take(self::MAX_SKILL_GAPS)
            ->map(fn ($items) => [
                'title' => $items->first()->title,
                'percent' => (int) round($items->count() / $total * 100),
                'vacancies_count' => $items->count(),
            ])
            ->values()
            ->all();
    }

    private function directions(array $filters, array $skillIds, Qualification $current, ?Qualification $next): array
    {
        $marketFilters = $filters;
        $categoryId = $marketFilters['category_id'] ?? null;
        $marketFilters['category_id'] = null;

        if (empty($marketFilters['group_id']) && $categoryId) {
            $marketFilters['group_id'] = VacancyCategory::query()->whereKey($categoryId)->value('group_id');
        }

        $vacancies = $this->marketQuery($marketFilters, [])->limit(self::MAX_VACANCIES)->get();
        $selectedSkills = Skill::query()->whereKey($skillIds)->get(['id', 'title'])->keyBy('id');

        $relevantQualificationIds = collect([$current->id, $next?->id])->filter()->all();

        return $this->categorizedVacancies($vacancies)
            ->filter(fn (array $item) => $item['category']->group)
            ->groupBy(fn (array $item) => $item['category']->group_id)
            ->map(function (Collection $groupRows) use ($skillIds, $selectedSkills, $filters, $next, $relevantQualificationIds) {
                $relevantRows = $groupRows->filter(fn (array $item) => in_array($item['vacancy']->qualification_id, $relevantQualificationIds, true));
                $relevantVacancies = $relevantRows->pluck('vacancy')->unique('id')->values();
                if ($relevantVacancies->count() < 3) {
                    return null;
                }

                $group = $relevantRows->first()['category']->group;
                $total = $relevantVacancies->count();
                $skillsInVacancies = $relevantVacancies->flatMap->skills->groupBy('id');

                $matchedSkills = $selectedSkills
                    ->map(function (Skill $skill) use ($skillsInVacancies, $total) {
                        $count = ($skillsInVacancies->get($skill->id) ?? collect())->count();

                        return [
                            'id' => $skill->id,
                            'title' => $skill->title,
                            'percent' => $total ? (int) round($count / $total * 100) : 0,
                            'vacancies_count' => $count,
                        ];
                    })
                    ->filter(fn (array $skill) => $skill['vacancies_count'] > 0)
                    ->sortByDesc('percent')
                    ->values();

                $missingSkills = $selectedSkills
                    ->filter(fn (Skill $skill) => ! $skillsInVacancies->has($skill->id))
                    ->pluck('title')
                    ->values()
                    ->all();

                $roles = $relevantRows
                    ->groupBy(fn (array $item) => $item['category']->id)
                    ->map(function (Collection $categoryRows) use ($skillIds, $selectedSkills) {
                        $categoryVacancies = $categoryRows->pluck('vacancy')->unique('id')->values();
                        $category = $categoryRows->first()['category'];
                        $roleSkills = $categoryVacancies->flatMap->skills->unique('id');
                        $matched = $roleSkills->whereIn('id', $skillIds)->count();
                        $roleSkillsWithFrequency = $categoryVacancies
                            ->flatMap->skills
                            ->groupBy('id')
                            ->map(fn ($skills) => [
                                'id' => $skills->first()->id,
                                'title' => $skills->first()->title,
                                'percent' => (int) round($skills->count() / $categoryVacancies->count() * 100),
                                'selected' => $selectedSkills->has($skills->first()->id),
                            ])
                            ->sortByDesc('percent')
                            ->take(10)
                            ->values()
                            ->all();
                        $locations = $categoryVacancies->flatMap->locations
                            ->groupBy('id')
                            ->map(fn ($locations) => [
                                'id' => $locations->first()->id,
                                'title' => $locations->first()->title,
                                'count' => $locations->count(),
                                'percent' => (int) round($locations->count() / $categoryVacancies->count() * 100),
                            ])
                            ->sortByDesc('count')
                            ->take(self::MAX_DIRECTIONS)
                            ->values()
                            ->all();

                        return [
                            'category_id' => $category->id,
                            'title' => $category->title,
                            'matched_skills_count' => $matched,
                            'selected_skills_count' => count($skillIds),
                            'vacancies_count' => $categoryVacancies->count(),
                            'market_level' => $category->market_level,
                            'market_salary_median' => $category->market_salary_median,
                            'skills' => $roleSkillsWithFrequency,
                            'locations' => $locations,
                        ];
                    })
                    ->filter(fn (array $role) => $role['matched_skills_count'] > 0)
                    ->sortByDesc('matched_skills_count')
                    ->take(self::MAX_DIRECTIONS)
                    ->values()
                    ->all();

                $nextVacancies = collect();
                if ($next) {
                    $nextFilters = $filters;
                    $nextFilters['group_id'] = $group->id;
                    $nextFilters['category_id'] = null;
                    $nextVacancies = $this->nextLevelVacancies($nextFilters, $next);
                }

                return [
                    'group_id' => $group->id,
                    'group' => $group->title,
                    'matched_skills' => $matchedSkills->all(),
                    'missing_skills' => $missingSkills,
                    'roles' => $roles,
                    'skills_to_build' => $this->skillGaps($nextVacancies, $skillIds),
                    'sample_size' => $total,
                    'matched_skills_count' => $matchedSkills->count(),
                    'score' => $matchedSkills->count() * 1000 + $total,
                ];
            })
            ->filter(fn (?array $direction) => $direction && count($direction['roles']) > 0)
            ->sortByDesc('score')
            ->take(self::MAX_DIRECTIONS)
            ->map(function (array $direction) {
                unset($direction['score']);

                return $direction;
            })
            ->values()
            ->all();
    }
}
