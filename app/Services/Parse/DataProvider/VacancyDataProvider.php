<?php

namespace App\Services\Parse\DataProvider;

use App\Models\Division;
use App\Models\Location;
use App\Models\Qualification;
use App\Models\Skill;
use App\Models\Vacancy;
use App\Models\VacancyCategory;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VacancyDataProvider extends AbstractDataProvider
{
    protected string $endpoint = '/api/frontend/vacancies';
    protected ?VacancyCategory $currentCategory = null;

    public function get(array $additionalParams = []): void
    {
        $this->persist($this->collectAllCategories());
    }

    public function collectAllCategories(): array
    {
        $categories = VacancyCategory::all();

        if ($categories->isEmpty()) {
            echo "No categories found!\n";

            return [];
        }

        $vacancies = [];
        foreach ($categories as $category) {
            echo "Processing vacancies for category: {$category->title} (ID: {$category->external_id})\n";
            $this->currentCategory = $category;

            $vacancies = array_merge($vacancies, parent::collect([
                's[]' => $category->external_id,
            ]));
        }

        $vacanciesByExternalId = [];
        foreach ($vacancies as $vacancy) {
            $externalId = $vacancy['external_id'];
            $categoryId = $vacancy['vacancy_category_id'];

            if (!isset($vacanciesByExternalId[$externalId])) {
                $vacancy['category_ids'] = [$categoryId];
                $vacanciesByExternalId[$externalId] = $vacancy;
                continue;
            }

            $vacanciesByExternalId[$externalId]['category_ids'][] = $categoryId;
            $vacanciesByExternalId[$externalId]['category_ids'] = array_values(array_unique($vacanciesByExternalId[$externalId]['category_ids']));
        }

        $vacancies = array_values($vacanciesByExternalId);
        echo 'All categories downloaded: ' . count($vacancies) . " unique vacancies\n";

        return $vacancies;
    }

    protected function prepareData(array $item): array
    {
        $qualificationTitle = $item['qualification'] ??
            ($item['salaryQualification']['title'] ?? 'Не указано');

        return [
            'external_id' => $item['id'],
            'href' => $item['href'],
            'title' => trim($item['title']),
            'vacancy_category_id' => $this->currentCategory?->id,
            'is_marked' => $item['isMarked'] ?? false,
            'remote_work' => $item['remoteWork'] ?? false,
            'employment' => $item['employment'] ?? null,
            'qualification_title' => $qualificationTitle,
            'published_at' => isset($item['publishedDate']['date'])
                ? date('Y-m-d H:i:s', strtotime($item['publishedDate']['date']))
                : null,
            'published_title' => $item['publishedDate']['title'] ?? null,
            'archived' => $item['archived'] ?? false,
            'hidden' => $item['hidden'] ?? false,

            'skills' => $this->prepareSkills($item['skills'] ?? []),
            'locations' => $this->prepareLocations($item['locations'] ?? []),
            'divisions' => $this->prepareDivisions($item['divisions'] ?? []),

            'salary' => $this->prepareSalary($item['salary'] ?? [], $item['predictedSalary'] ?? null),
        ];
    }

    protected function prepareSkills(array $skills): array
    {
        $preparedSkills = [];
        foreach ($skills as $skill) {
            $preparedSkills[] = [
                'title' => $skill['title'],
                'alias' => $skill['title'],
            ];
        }

        return $preparedSkills;
    }

    protected function prepareLocations(array $locations): array
    {
        $preparedLocations = [];
        foreach ($locations as $location) {
            $externalId = null;
            if (isset($location['href']) && preg_match('/city_id=(\d+)/', $location['href'], $matches)) {
                $externalId = $matches[1];
            }

            $preparedLocations[] = [
                'external_id' => $externalId,
                'title' => $location['title'],
                'href' => $location['href'] ?? null,
            ];
        }

        return $preparedLocations;
    }

    protected function prepareDivisions(array $divisions): array
    {
        $preparedDivisions = [];
        foreach ($divisions as $division) {
            $preparedDivisions[] = [
                'title' => $division['title'],
                'href' => $division['href'] ?? null,
            ];
        }

        return $preparedDivisions;
    }

    protected function prepareSalary(array $salary, ?array $predictedSalary): array
    {
        $salaryData = $salary;
        if (empty($salaryData['from']) && empty($salaryData['to']) && $predictedSalary) {
            $salaryData = $predictedSalary;
        }

        return [
            'from' => $salaryData['from'] ?? null,
            'to' => $salaryData['to'] ?? null,
            'currency' => $salaryData['currency'] ?? null,
            'formatted' => $salaryData['formatted'] ?? null,
        ];
    }

    protected function save(array $dataToSave): void
    {
        foreach ($dataToSave as $vacancyData) {
            try {
                DB::transaction(function () use ($vacancyData) {
                    $skillsData = $vacancyData['skills'] ?? [];
                    $locationsData = $vacancyData['locations'] ?? [];
                    $divisionsData = $vacancyData['divisions'] ?? [];
                    $salaryData = $vacancyData['salary'] ?? [];
                    $categoryIds = $vacancyData['category_ids'] ?? [$vacancyData['vacancy_category_id'] ?? null];
                    $categoryIds = array_values(array_filter($categoryIds));

                    $vacancyDataForSave = $vacancyData;
                    unset($vacancyDataForSave['skills'], $vacancyDataForSave['locations'],
                        $vacancyDataForSave['divisions'], $vacancyDataForSave['salary'], $vacancyDataForSave['category_ids']);

                    $qualification = Qualification::firstOrCreate([
                        'title' => $vacancyDataForSave['qualification_title'],
                    ]);
                    $vacancyDataForSave['qualification_id'] = $qualification->id;
                    unset($vacancyDataForSave['qualification_title']);

                    $vacancy = Vacancy::firstOrNew(['external_id' => $vacancyDataForSave['external_id']]);
                    if ($vacancy->exists) {
                        unset($vacancyDataForSave['vacancy_category_id']);
                    }
                    $vacancy->fill($vacancyDataForSave);
                    $vacancy->save();
                    $vacancy->categories()->sync($categoryIds);

                    $this->syncSkills($vacancy, $skillsData);

                    $this->syncLocations($vacancy, $locationsData);

                    $this->saveSalary($vacancy, $salaryData);
                });
            } catch (Exception $e) {
                Log::error('Failed to save vacancy', [
                    'external_id' => $vacancyData['external_id'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);
                throw $e;
            }
        }
    }

    protected function syncSkills(Vacancy $vacancy, array $skills): void
    {
        if (empty($skills)) {
            $vacancy->skills()->sync([]);

            return;
        }

        $skillIds = [];
        foreach ($skills as $skillData) {
            $title = trim($skillData['title']);
            $skill = Skill::query()->firstOrCreate(
                ['title' => $title],
                ['alias' => $skillData['alias'] ?? $title, 'external_id' => 0]
            );
            $skillIds[] = $skill->id;
        }
        $vacancy->skills()->sync($skillIds);
    }

    protected function syncLocations(Vacancy $vacancy, array $locations): void
    {
        if (empty($locations)) {
            $vacancy->locations()->sync([]);

            return;
        }

        $locationIds = [];
        foreach ($locations as $locationData) {
            if ($locationData['external_id']) {
                $location = Location::updateOrCreate(
                    ['external_id' => $locationData['external_id']],
                    [
                        'title' => $locationData['title'],
                        'href' => $locationData['href'],
                    ]
                );
            } else {
                $location = Location::updateOrCreate(
                    ['title' => $locationData['title']],
                    ['href' => $locationData['href']]
                );
            }
            $locationIds[] = $location->id;
        }
        $vacancy->locations()->sync($locationIds);
    }

    protected function syncDivisions(Vacancy $vacancy, array $divisions): void
    {
        if (empty($divisions)) {
            $vacancy->divisions()->sync([]);

            return;
        }

        $divisionIds = [];
        foreach ($divisions as $divisionData) {
            $division = Division::updateOrCreate(
                ['title' => $divisionData['title']],
                ['href' => $divisionData['href'] ?? null]
            );
            $divisionIds[] = $division->id;
        }
        $vacancy->divisions()->sync($divisionIds);
    }

    protected function saveSalary(Vacancy $vacancy, array $salaryData): void
    {
        if (empty($salaryData['from']) && empty($salaryData['to']) && empty($salaryData['formatted'])) {
            return;
        }

        $vacancy->salary()->updateOrCreate(
            ['vacancy_id' => $vacancy->id],
            $salaryData
        );
    }
}
