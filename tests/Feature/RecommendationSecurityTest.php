<?php

namespace Tests\Feature;

use App\Models\RecommendationReport;
use App\Models\Skill;
use App\Services\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecommendationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): array
    {
        $skill = Skill::firstOrCreate(['external_id' => 100001], ['title' => 'PHP', 'alias' => 'php']);

        return [
            'commercial_experience' => 'none',
            'completed_project' => false,
            'grade_answers' => [0,0,0,0,0],
            'skills' => [$skill->id],
        ];
    }

    public static function invalidProfiles(): array
    {
        return [
            'unknown experience' => [['commercial_experience' => 'senior']],
            'script payload' => [['commercial_experience' => '<script>alert(1)</script>']],
            'SQL payload' => [['skills' => ["1 OR 1=1"]]],
            'unknown skill' => [['skills' => [99999999]]],
            'empty skills' => [['skills' => []]],
            'oversized skills' => [['skills' => array_fill(0, 51, 1)]],
            'duplicate skills' => [['skills' => [1,1]]],
            'non-list skills' => [['skills' => ['x' => 1]]],
            'non-list answers' => [['grade_answers' => ['a' => 0,'b' => 0,'c' => 0,'d' => 0,'e' => 0]]],
            'short answers' => [['grade_answers' => [0]]],
            'long answers' => [['grade_answers' => [0,0,0,0,0,0]]],
            'negative answer' => [['grade_answers' => [-1,0,0,0,0]]],
            'excessive answer' => [['grade_answers' => [4,0,0,0,0]]],
            'fractional answer' => [['grade_answers' => [0.5,0,0,0,0]]],
            'wrong project type' => [['completed_project' => 'wrong']],
            'unknown category' => [['category_id' => 99999999]],
            'unknown group' => [['group_id' => 99999999]],
            'unknown qualification' => [['qualification_id' => 99999999]],
            'extreme exponent' => [['grade_answers' => ['1e10000000',0,0,0,0]]],
        ];
    }

    #[DataProvider('invalidProfiles')]
    public function test_invalid_profile_is_rejected_without_writing_report(array $changes): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->postJson('/api/recommendations', array_replace($this->profile(), $changes))->assertUnprocessable();
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_valid_report_can_be_created_and_retrieved_using_random_uuid(): void
    {
        $this->mock(RecommendationService::class, function ($mock) {
            $mock->shouldReceive('recommend')->twice()->andReturn(['grade' => 'Intern']);
        });
        $profile = $this->profile();
        $response = $this->postJson('/api/recommendations', $profile)->assertCreated();
        $uuid = $response->json('data.report_uuid');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        $this->assertDatabaseCount('recommendation_reports', 1);
        $result = $this->getJson('/api/recommendations/' . $uuid)->assertOk()->assertJsonPath('data.input_data.skills', $profile['skills']);
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $result->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertSame(2, RecommendationReport::first()->view_count);
    }

    public function test_report_identifiers_cannot_be_used_as_sql(): void
    {
        $this->getJson('/api/recommendations/' . rawurlencode("' OR 1=1--"))->assertNotFound();
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_invalid_category_identifier_does_not_produce_server_error(): void
    {
        $this->getJson('/hierarchy-structure/categories/abc/statistics')->assertNotFound();
        $this->getJson('/hierarchy-structure/categories/99999999/statistics')->assertNotFound();
    }

    public function test_reading_reports_does_not_consume_creation_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/recommendations/00000000-0000-4000-8000-000000000000')->assertNotFound();
        }
        $this->postJson('/api/recommendations', [])->assertUnprocessable();
    }

    public function test_report_creation_rate_limit_is_enforced(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/recommendations', [])->assertUnprocessable();
        }
        $this->postJson('/api/recommendations', [])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseCount('recommendation_reports', 0);
    }

    public function test_report_read_rate_limit_is_enforced(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/recommendations/00000000-0000-4000-8000-000000000000')->assertNotFound();
        }
        $this->getJson('/api/recommendations/00000000-0000-4000-8000-000000000000')->assertTooManyRequests();
    }

    public function test_unknown_input_keys_cannot_override_report_metadata(): void
    {
        $this->mock(RecommendationService::class, function ($mock) {
            $mock->shouldReceive('recommend')->once()->andReturn([]);
        });
        $this->postJson('/api/recommendations', $this->profile() + ['report_uuid' => 'chosen', 'view_count' => 999, 'session_id' => 'chosen'])->assertCreated();
        $report = RecommendationReport::first();
        $this->assertNotSame('chosen', $report->report_uuid);
        $this->assertSame(1, $report->view_count);
        $this->assertArrayNotHasKey('report_uuid', $report->input_data);
    }
}
