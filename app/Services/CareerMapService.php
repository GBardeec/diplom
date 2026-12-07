<?php

namespace App\Services;

use App\Models\VacancyCategory;
use App\Services\Skills\SkillTitleNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CareerMapService
{
    private const MIN_SALARY_SAMPLE = 3;
    private const SIMILARITY_WEIGHT = 0.65;
    private const COVERAGE_WEIGHT = 0.35;
    private const MAX_GROUP_TRANSITIONS = 3;
    private const MAX_CROSS_GROUP_TRANSITIONS = 2;
    private const MIN_SKILLS_SIMILARITY = 0.10;
    private const MIN_COMMON_SPECIALIST_SKILLS = 2;
    private const MIN_TARGET_SKILL_COVERAGE = 0.10;
    private const GENERIC_SKILL_TITLES = [
        'git',
        'ci cd',
        'json',
        'xml',
        'http',
        'rest',
        'sql',
        'linux',
        'docker',
        'kubernetes',
        'postgresql',
        'mysql',
        'python',
        'java',
        'java se',
        'javascript',
        'php',
        'c',
        'apache kafka',
        'базы данных',
        'llm',
        'agile',
        'scrum',
    ];

    public function __construct(private readonly SkillTitleNormalizer $skillTitles)
    {
    }

    public function rebuild(): void
    {
        DB::transaction(function () {
            $categories = VacancyCategory::query()->get(['id', 'group_id']);
            $salaryValues = $this->salaryValues();

            VacancyCategory::query()->update([
                'market_level' => null,
                'market_salary_median' => null,
                'market_salary_sample_size' => 0,
            ]);

            $marketCategories = $this->assignMarketLevels($categories, $salaryValues);
            $this->storeTransitions($marketCategories);
        });

        HierarchyCache::forget();
    }

    private function salaryValues(): Collection
    {
        return DB::table('vacancies')
            ->join('vacancy_category_vacancy', 'vacancy_category_vacancy.vacancy_id', '=', 'vacancies.id')
            ->join('salaries', 'salaries.vacancy_id', '=', 'vacancies.id')
            ->where('vacancies.archived', false)
            ->where('vacancies.hidden', false)
            ->where('salaries.currency', 'rur')
            ->where(function ($query) {
                $query->whereNotNull('salaries.from')->orWhereNotNull('salaries.to');
            })
            ->selectRaw('vacancy_category_vacancy.vacancy_category_id as category_id, CASE WHEN salaries.`from` IS NOT NULL AND salaries.`to` IS NOT NULL THEN (salaries.`from` + salaries.`to`) / 2 WHEN salaries.`from` IS NOT NULL THEN salaries.`from` ELSE salaries.`to` END as value')
            ->get()
            ->groupBy('category_id')
            ->map(fn (Collection $items) => $items->pluck('value')->map(fn ($value) => (int) $value)->sort()->values());
    }

    private function assignMarketLevels(Collection $categories, Collection $salaryValues): Collection
    {
        $stats = $categories->map(function (VacancyCategory $category) use ($salaryValues) {
            $values = $salaryValues->get($category->id, collect());
            $sampleSize = $values->count();

            return [
                'id' => $category->id,
                'group_id' => $category->group_id,
                'sample_size' => $sampleSize,
                'median' => $sampleSize >= self::MIN_SALARY_SAMPLE ? (int) round($this->median($values)) : null,
            ];
        })->filter(fn (array $item) => $item['median'] !== null);

        $marketCategories = collect();
        $stats->groupBy('group_id')->each(function (Collection $groupItems) use (&$marketCategories) {
            $ordered = $groupItems->sortBy('median')->values();
            $lastIndex = max(1, $ordered->count() - 1);

            $ordered->each(function (array $item, int $index) use ($lastIndex, &$marketCategories) {
                $level = $lastIndex <= 4
                    ? $index + 1
                    : (int) floor($index / $lastIndex * 4) + 1;
                VacancyCategory::query()->whereKey($item['id'])->update([
                    'market_level' => $level,
                    'market_salary_median' => $item['median'],
                    'market_salary_sample_size' => $item['sample_size'],
                ]);
                $item['market_level'] = $level;
                $item['market_salary_median'] = $item['median'];
                $marketCategories->push($item);
            });
        });

        return $marketCategories;
    }

    private function storeTransitions(Collection $marketCategories): void
    {
        DB::table('career_transitions')->delete();

        $skillsByCategory = DB::table('vacancies')
            ->join('vacancy_category_vacancy', 'vacancy_category_vacancy.vacancy_id', '=', 'vacancies.id')
            ->join('skill_vacancy', 'skill_vacancy.vacancy_id', '=', 'vacancies.id')
            ->join('skills', 'skills.id', '=', 'skill_vacancy.skill_id')
            ->where('vacancies.archived', false)
            ->where('vacancies.hidden', false)
            ->select('vacancy_category_vacancy.vacancy_category_id as category_id', 'skills.title as skill_title')
            ->distinct()
            ->get()
            ->groupBy('category_id')
            ->map(fn (Collection $items) => $items->pluck('skill_title')
                ->map(fn ($title) => $this->skillTitles->normalize((string) $title))
                ->filter()
                ->unique()
                ->values()
                ->all());

        $rows = [];
        $marketCategories->groupBy('group_id')->each(function (Collection $groupItems) use ($skillsByCategory, &$rows) {
            $skillWeights = $groupItems
                ->pluck('id')
                ->flatMap(fn ($categoryId) => $skillsByCategory->get($categoryId, []))
                ->countBy()
                ->map(fn (int $categoryCount) => 1 + log(($groupItems->count() + 1) / ($categoryCount + 1)));

            $groupItems->each(function (array $source) use ($groupItems, $skillsByCategory, $skillWeights, &$rows) {
                $sourceSkills = $skillsByCategory->get($source['id'], []);
                if (!$sourceSkills) {
                    return;
                }

                $candidates = $groupItems
                    ->filter(fn (array $target) => $target['market_level'] > $source['market_level'])
                    ->map(function (array $target) use ($sourceSkills, $skillsByCategory, $skillWeights) {
                        $targetSkills = $skillsByCategory->get($target['id'], []);
                        $specialistSourceSkills = $this->specialistSkills($sourceSkills);
                        $specialistTargetSkills = $this->specialistSkills($targetSkills);
                        $commonSkills = array_values(array_intersect($specialistSourceSkills, $specialistTargetSkills));
                        $allSkills = array_unique(array_merge($specialistSourceSkills, $specialistTargetSkills));
                        $commonWeight = array_sum(array_map(fn ($skillId) => $skillWeights->get($skillId, 1), $commonSkills));
                        $allWeight = array_sum(array_map(fn ($skillId) => $skillWeights->get($skillId, 1), $allSkills));
                        $weightedSimilarity = $allWeight ? $commonWeight / $allWeight : 0;
                        $targetCoverage = count($specialistTargetSkills) ? count($commonSkills) / count($specialistTargetSkills) : 0;
                        $target['common_skills_count'] = count($commonSkills);
                        $target['target_coverage'] = $targetCoverage;
                        $target['similarity'] = $weightedSimilarity * self::SIMILARITY_WEIGHT + $targetCoverage * self::COVERAGE_WEIGHT;

                        return $target;
                    })
                    ->filter(fn (array $target) => $target['common_skills_count'] >= self::MIN_COMMON_SPECIALIST_SKILLS
                        && $target['target_coverage'] >= self::MIN_TARGET_SKILL_COVERAGE
                        && $target['similarity'] >= self::MIN_SKILLS_SIMILARITY)
                    ->sortBy([
                        ['similarity', 'desc'],
                        ['market_level', 'asc'],
                        ['market_salary_median', 'asc'],
                    ])
                    ->take(self::MAX_GROUP_TRANSITIONS);

                foreach ($candidates as $target) {
                    $rows[] = [
                        'from_category_id' => $source['id'],
                        'to_category_id' => $target['id'],
                        'skills_similarity' => round($target['similarity'], 4),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            });
        });

        $marketCategories->each(function (array $source) use ($marketCategories, $skillsByCategory, &$rows) {
            $sourceSkills = $this->specialistSkills($skillsByCategory->get($source['id'], []));
            if (!$sourceSkills) {
                return;
            }

            $marketCategories
                ->filter(fn (array $target) => $target['group_id'] !== $source['group_id'] && $target['market_salary_median'] > $source['market_salary_median'])
                ->map(function (array $target) use ($sourceSkills, $skillsByCategory) {
                    $targetSkills = $this->specialistSkills($skillsByCategory->get($target['id'], []));
                    $common = array_values(array_intersect($sourceSkills, $targetSkills));
                    $coverage = count($targetSkills) ? count($common) / count($targetSkills) : 0;
                    $target['common_skills_count'] = count($common);
                    $target['target_coverage'] = $coverage;
                    $target['similarity'] = $coverage;

                    return $target;
                })
                ->filter(fn (array $target) => $target['common_skills_count'] >= self::MIN_COMMON_SPECIALIST_SKILLS && $target['target_coverage'] >= self::MIN_TARGET_SKILL_COVERAGE)
                ->sortByDesc('similarity')
                ->take(self::MAX_CROSS_GROUP_TRANSITIONS)
                ->each(function (array $target) use ($source, &$rows) {
                    $rows[] = [
                        'from_category_id' => $source['id'],
                        'to_category_id' => $target['id'],
                        'skills_similarity' => round($target['similarity'], 4),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                });
        });

        if ($rows) {
            DB::table('career_transitions')->insert($rows);
        }
    }

    private function median(Collection $values): float
    {
        $count = $values->count();
        $middle = intdiv($count, 2);

        return $count % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    private function specialistSkills(array $skillTitles): array
    {
        return array_values(array_filter($skillTitles, fn ($title) => !in_array($title, self::GENERIC_SKILL_TITLES, true)));
    }
}
