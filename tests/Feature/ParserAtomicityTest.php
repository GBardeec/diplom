<?php

namespace Tests\Feature;

use App\Models\Skill;
use App\Services\CareerMapService;
use App\Services\Parse\DataProvider\SkillsDataProvider;
use App\Services\Parse\DataProvider\VacancyDataProvider;
use App\Services\Parse\Parser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ParserAtomicityTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_vacancy_save_rolls_back_already_saved_skills(): void
    {
        $skills = Mockery::mock(SkillsDataProvider::class);
        $vacancies = Mockery::mock(VacancyDataProvider::class);
        $map = Mockery::mock(CareerMapService::class);
        $skills->shouldReceive('collect')->once()->andReturn([]);
        $vacancies->shouldReceive('collectAllCategories')->once()->andReturn([]);
        $skills->shouldReceive('persist')->once()->andReturnUsing(fn () => Skill::create(['title' => 'rollback probe','alias' => 'rollback','external_id' => 123]));
        $vacancies->shouldReceive('persist')->once()->andThrow(new \RuntimeException('simulated storage failure'));
        $map->shouldNotReceive('rebuild');
        try {
            (new Parser($skills, $vacancies, $map))->handle();
            $this->fail('Storage error swallowed');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulated storage failure', $error->getMessage());
        }
        $this->assertDatabaseCount('skills', 0);
    }

    public function test_failed_download_does_not_start_persistence(): void
    {
        $skills = Mockery::mock(SkillsDataProvider::class);
        $vacancies = Mockery::mock(VacancyDataProvider::class);
        $map = Mockery::mock(CareerMapService::class);
        $skills->shouldReceive('collect')->once()->andReturn([]);
        $vacancies->shouldReceive('collectAllCategories')->once()->andThrow(new \RuntimeException('simulated API failure'));
        $skills->shouldNotReceive('persist');
        $vacancies->shouldNotReceive('persist');
        $map->shouldNotReceive('rebuild');
        $this->expectException(\RuntimeException::class);
        (new Parser($skills, $vacancies, $map))->handle();
    }

    public function test_failed_career_map_rebuild_rolls_back_import(): void
    {
        $skills = Mockery::mock(SkillsDataProvider::class);
        $vacancies = Mockery::mock(VacancyDataProvider::class);
        $map = Mockery::mock(CareerMapService::class);
        $skills->shouldReceive('collect')->once()->andReturn([]);
        $vacancies->shouldReceive('collectAllCategories')->once()->andReturn([]);
        $skills->shouldReceive('persist')->once()->andReturnUsing(fn () => Skill::create(['title' => 'rollback probe','alias' => 'rollback','external_id' => 123]));
        $vacancies->shouldReceive('persist')->once();
        $map->shouldReceive('rebuild')->once()->andThrow(new \RuntimeException('simulated rebuild failure'));
        try {
            (new Parser($skills, $vacancies, $map))->handle();
            $this->fail('Rebuild error swallowed');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulated rebuild failure', $error->getMessage());
        }
        $this->assertDatabaseCount('skills', 0);
    }
}
