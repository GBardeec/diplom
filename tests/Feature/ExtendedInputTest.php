<?php

namespace Tests\Feature;

use App\Models\RecommendationReport;
use App\Models\Skill;
use App\Models\VacancyCategory;
use App\Models\VacancyGroup;
use App\Services\RecommendationService;
use App\Services\Reports\RecommendationReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExtendedInputTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): array
    {
        $skill = Skill::create(['external_id' => 1,'title' => 'PHP','alias' => 'php']);

        return ['commercial_experience' => 'one_to_three','completed_project' => true,'grade_answers' => [1,1,1,1,1],'skills' => [$skill->id]];
    }

    public static function invalidTypes(): array
    {
        return [
            'boolean skill' => [['skills' => [true]]],
            'boolean answer' => [['grade_answers' => [true,1,1,1,1]]],
            'floating answer' => [['grade_answers' => [1.5,1,1,1,1]]],
            'nested skill' => [['skills' => [[1]]]],
            'nested answer' => [['grade_answers' => [[1],1,1,1,1]]],
            'null skill' => [['skills' => [null]]],
            'null answer' => [['grade_answers' => [null,1,1,1,1]]],
            'negative skill' => [['skills' => [-1]]],
            'zero skill' => [['skills' => [0]]],
            'huge skill' => [['skills' => ['999999999999999999999999999999']]],
            'exponent skill' => [['skills' => ['1e1000000']]],
            'unicode digits' => [['skills' => ['١']]],
            'HTML answer' => [['grade_answers' => ['<img src=x onerror=alert(1)>',1,1,1,1]]],
            'empty answer' => [['grade_answers' => ['',1,1,1,1]]],
            'object experience' => [['commercial_experience' => ['none']]],
            'boolean experience' => [['commercial_experience' => true]],
            'null experience' => [['commercial_experience' => null]],
            'huge experience' => [['commercial_experience' => str_repeat('x', 10000)]],
            'project array' => [['completed_project' => []]],
            'project null' => [['completed_project' => null]],
            'group object' => [['group_id' => ['id' => 1]]],
            'category object' => [['category_id' => ['id' => 1]]],
            'qualification object' => [['qualification_id' => ['id' => 1]]],
            'extra sparse skills' => [['skills' => [0 => 1,2 => 2]]],
            'duplicate mixed identifiers' => [['skills' => [1,'1']]],
        ];
    }

    #[DataProvider('invalidTypes')]
    public function test_invalid_types_do_not_reach_calculation(array $changes): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->mock(RecommendationService::class, fn ($mock) => $mock->shouldNotReceive('recommend'));
        $this->postJson('/api/recommendations', array_replace($this->profile(), $changes))->assertUnprocessable();
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_maximum_fifty_unique_skills_is_accepted(): void
    {
        $profile = $this->profile();
        for ($i = 2;$i <= 50;$i++) {
            Skill::create(['external_id' => $i,'title' => 'Skill ' . $i,'alias' => 'skill-' . $i]);
        }
        $profile['skills'] = Skill::pluck('id')->all();
        $this->mock(RecommendationService::class, fn ($mock) => $mock->shouldReceive('recommend')->once()->andReturn([]));
        $this->postJson('/api/recommendations', $profile)->assertCreated();
        $this->assertCount(50, RecommendationReport::first()->input_data['skills']);
    }

    public function test_numeric_strings_are_canonicalized_to_integer_identifiers(): void
    {
        $profile = $this->profile();
        $profile['skills'] = array_map('strval', $profile['skills']);
        $profile['grade_answers'] = ['0','1','2','3','1'];
        $this->mock(RecommendationService::class, fn ($mock) => $mock->shouldReceive('recommend')->once()->andReturn([]));
        $response = $this->postJson('/api/recommendations', $profile)->assertCreated();
        $this->assertSame([1], $response->json('data.input_data.skills'));
        $this->assertSame([0,1,2,3,1], $response->json('data.input_data.grade_answers'));
    }

    public function test_failure_during_calculation_does_not_leave_an_orphan_report(): void
    {
        $this->withoutExceptionHandling();
        $this->mock(RecommendationService::class, fn ($mock) => $mock->shouldReceive('recommend')->once()->andThrow(new \RuntimeException('simulated calculation failure')));
        try {
            $this->postJson('/api/recommendations', $this->profile());
            $this->fail('Expected failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulated calculation failure', $error->getMessage());
        }
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_failed_read_does_not_increment_successful_view_count(): void
    {
        $report = RecommendationReport::create(['report_uuid' => '11111111-1111-4111-8111-111111111111','session_id' => 'test','input_data' => [],'view_count' => 7,'last_viewed_at' => '2026-01-01 00:00:00']);
        $this->mock(RecommendationService::class, fn ($mock) => $mock->shouldReceive('recommend')->once()->andThrow(new \RuntimeException('simulated read failure')));
        try {
            $this->app->make(RecommendationReportService::class)->get($report->report_uuid);
            $this->fail('Expected failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulated read failure', $error->getMessage());
        }
        $report->refresh();
        $this->assertSame(7, $report->view_count);
        $this->assertSame('2026-01-01 00:00:00', $report->last_viewed_at->format('Y-m-d H:i:s'));
    }

    public function test_empty_market_returns_a_controlled_response_without_writing_report(): void
    {
        $this->postJson('/api/recommendations', $this->profile())->assertStatus(503)->assertJsonStructure(['message']);
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_missing_report_does_not_reveal_internal_model_names(): void
    {
        $response = $this->getJson('/api/recommendations/11111111-1111-4111-8111-111111111111')->assertNotFound();
        $this->assertStringNotContainsString('App\\Models', $response->getContent());
        $this->assertStringNotContainsString('No query results', $response->getContent());
    }

    public function test_category_cannot_be_submitted_under_another_group(): void
    {
        $profile = $this->profile();
        $a = VacancyGroup::create(['external_id' => 1,'title' => 'A']);
        $b = VacancyGroup::create(['external_id' => 2,'title' => 'B']);
        $category = VacancyCategory::create(['external_id' => 1,'title' => 'Category','alias' => 'category','group_id' => $a->id]);
        $this->postJson('/api/recommendations', $profile + ['group_id' => $b->id,'category_id' => $category->id])->assertUnprocessable();
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_unsupported_statistics_grade_is_rejected(): void
    {
        $group = VacancyGroup::create(['external_id' => 1,'title' => 'A']);
        $category = VacancyCategory::create(['external_id' => 1,'title' => 'Category','alias' => 'category','group_id' => $group->id]);
        $this->getJson('/hierarchy-structure/categories/' . $category->id . '/statistics?grade_id=999999')->assertUnprocessable();
    }

    public function test_missing_category_has_priority_over_invalid_filters(): void
    {
        $this->getJson('/hierarchy-structure/categories/999999/statistics?month=invalid')->assertNotFound();
    }
}
