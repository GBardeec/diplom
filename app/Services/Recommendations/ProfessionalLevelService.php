<?php

namespace App\Services\Recommendations;

use App\Models\Qualification;
use Illuminate\Support\Collection;

class ProfessionalLevelService
{
    public function currentLevel(array $filters, Collection $vacancies, Collection $qualifications): Qualification
    {
        if (($filters['commercial_experience'] ?? null) === 'none') {
            return $qualifications->first(fn ($item) => strcasecmp($item->title, 'Intern') === 0) ?? $qualifications->first();
        }

        if (!empty($filters['grade_answers'])) {
            $average = array_sum($filters['grade_answers']) / count($filters['grade_answers']);
            $title = match (true) {
                $average < 0.8 => 'Junior',
                $average < 1.8 => 'Middle',
                $average < 2.7 => 'Senior',
                default => 'Lead',
            };

            if ($title === 'Lead' && (($filters['commercial_experience'] ?? null) === 'up_to_year' || (array_key_exists('completed_project', $filters) && ! $filters['completed_project']))) {
                $title = 'Senior';
            }

            return $qualifications->first(fn ($item) => strcasecmp($item->title, $title) === 0) ?? $qualifications->first();
        }

        if (!empty($filters['qualification_id']) && ($chosen = $qualifications->firstWhere('id', $filters['qualification_id']))) {
            return $chosen;
        }
        if (empty($filters['skills'])) {
            return $qualifications->first();
        }
        $bestId = $vacancies->groupBy('qualification_id')->sortByDesc(fn ($items) => $items->count())->keys()->first();

        return $qualifications->firstWhere('id', $bestId) ?? $qualifications->first();
    }

    public function levelRank(Qualification $qualification): int
    {
        return match (strtolower($qualification->title)) {
            'intern' => 1,
            'junior' => 2,
            'middle' => 3,
            'senior' => 4,
            'lead', 'head' => 5,
            default => 0,
        };
    }

    public function assessment(array $filters, Qualification $current): array
    {
        if (($filters['commercial_experience'] ?? null) === 'none') {
            return [
                'summary' => 'Вы на старте карьерного пути. Для первой роли важнее показать базу, практику и завершённые проекты.',
                'strengths' => [
                    'Вы уже определили направление развития.',
                    'Готовы собрать профиль навыков для первой роли.',
                ],
                'focus' => [
                    'Закрепить базовые инструменты на учебном проекте.',
                    'Подготовить портфолио из одного-двух законченных работ.',
                ],
            ];
        }

        $answers = $filters['grade_answers'] ?? [];
        $dimensions = [
            [
                'label' => 'Самостоятельность',
                'strong' => 'самостоятельно ведёте задачи',
                'focus' => 'брать больше самостоятельных задач',
            ],
            [
                'label' => 'Ответственность',
                'strong' => 'отвечаете за результат, а не только за процесс',
                'focus' => 'расширять зону ответственности',
            ],
            [
                'label' => 'Решения',
                'strong' => 'умеете оценивать варианты и риски',
                'focus' => 'обосновывать технические решения',
            ],
            [
                'label' => 'Взаимодействие',
                'strong' => 'помогаете коллегам и делитесь опытом',
                'focus' => 'обсуждать решения и помогать коллегам',
            ],
            [
                'label' => 'Влияние',
                'strong' => 'влияете на подходы команды',
                'focus' => 'предлагать улучшения процессов и подходов',
            ],
        ];
        $strengths = [];
        $focus = [];

        foreach ($dimensions as $index => $dimension) {
            $answer = $answers[$index] ?? 0;
            if ($answer >= 2) {
                $strengths[] = ucfirst($dimension['strong']) . '.';
            }
            if ($answer <= 1) {
                $focus[] = ucfirst($dimension['focus']) . '.';
            }
        }

        return [
            'summary' => "По ответам о самостоятельности и ответственности вы ближе к уровню {$current->title}.",
            'strengths' => array_slice($strengths ?: ['У вас есть опыт, на который можно опереться при следующем переходе.'], 0, 3),
            'focus' => array_slice($focus ?: ['Продолжайте расширять влияние на решения и результат команды.'], 0, 3),
        ];
    }
}
