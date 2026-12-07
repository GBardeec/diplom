<?php

namespace App\Services\Hierarchy;

use App\Services\Skills\SkillTitleNormalizer;
use Illuminate\Support\Facades\DB;

class CareerTransitionService
{
    public function __construct(private readonly SkillTitleNormalizer $skillTitles)
    {
    }

    public function all(): array
    {
        $vacancyCounts = DB::table('vacancy_category_vacancy')
            ->join('vacancies', 'vacancies.id', '=', 'vacancy_category_vacancy.vacancy_id')
            ->where('vacancies.archived', false)
            ->where('vacancies.hidden', false)
            ->selectRaw('vacancy_category_vacancy.vacancy_category_id as category_id, COUNT(DISTINCT vacancies.id) as vacancies_count')
            ->groupBy('vacancy_category_vacancy.vacancy_category_id')
            ->pluck('vacancies_count', 'category_id');

        $skillsByCategory = DB::table('vacancy_category_vacancy')
            ->join('vacancies', 'vacancies.id', '=', 'vacancy_category_vacancy.vacancy_id')
            ->join('skill_vacancy', 'skill_vacancy.vacancy_id', '=', 'vacancies.id')
            ->join('skills', 'skills.id', '=', 'skill_vacancy.skill_id')
            ->where('vacancies.archived', false)
            ->where('vacancies.hidden', false)
            ->selectRaw('vacancy_category_vacancy.vacancy_category_id as category_id, skills.id as skill_id, skills.title, COUNT(DISTINCT vacancies.id) as vacancies_count')
            ->groupBy('vacancy_category_vacancy.vacancy_category_id', 'skills.id', 'skills.title')
            ->get()
            ->groupBy('category_id')
            ->map(fn ($skills) => $skills->keyBy('skill_id'));

        return DB::table('career_transitions')
            ->join('vacancy_categories as source', 'source.id', '=', 'career_transitions.from_category_id')
            ->join('vacancy_categories as target', 'target.id', '=', 'career_transitions.to_category_id')
            ->select([
                'career_transitions.from_category_id',
                'career_transitions.to_category_id',
                'career_transitions.skills_similarity',
                'source.group_id',
            ])
            ->orderBy('source.group_id')
            ->orderBy('career_transitions.from_category_id')
            ->get()
            ->map(function ($transition) use ($skillsByCategory, $vacancyCounts) {
                $sourceSkills = $skillsByCategory->get($transition->from_category_id, collect());
                $targetSkills = $skillsByCategory->get($transition->to_category_id, collect());
                $targetVacancies = max(1, (int) ($vacancyCounts[$transition->to_category_id] ?? 0));
                $sourceSkillTitles = $sourceSkills
                    ->pluck('title')
                    ->map(fn ($title) => $this->skillTitles->normalize((string) $title))
                    ->flip();

                $missingSkills = $targetSkills
                    ->reject(fn ($skill) => $sourceSkillTitles->has($this->skillTitles->normalize($skill->title)))
                    ->sortByDesc('vacancies_count')
                    ->take(5)
                    ->map(fn ($skill) => [
                        'title' => $skill->title,
                        'percent' => (int) round($skill->vacancies_count / $targetVacancies * 100),
                    ])
                    ->values()
                    ->all();

                $commonSkills = $targetSkills
                    ->filter(fn ($skill) => $sourceSkillTitles->has($this->skillTitles->normalize($skill->title)))
                    ->sortByDesc('vacancies_count')
                    ->take(5)
                    ->map(fn ($skill) => [
                        'title' => $skill->title,
                        'percent' => (int) round($skill->vacancies_count / $targetVacancies * 100),
                    ])
                    ->values()
                    ->all();

                return [
                    'from_category_id' => (int) $transition->from_category_id,
                    'to_category_id' => (int) $transition->to_category_id,
                    'group_id' => (int) $transition->group_id,
                    'similarity' => (int) round($transition->skills_similarity * 100),
                    'common_skills' => $commonSkills,
                    'missing_skills' => $missingSkills,
                ];
            })
            ->values()
            ->all();
    }
}
