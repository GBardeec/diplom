<?php

namespace Tests\Unit;

use App\Models\Qualification;
use App\Services\Recommendations\ProfessionalLevelService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LevelBoundaryTest extends TestCase
{
    public static function boundaries(): array
    {
        return [
            'zero' => ['three_plus',true,[0,0,0,0,0],'Junior'],
            'below middle' => ['three_plus',true,[3,0,0,0,0],'Junior'],
            'middle threshold' => ['three_plus',true,[3,1,0,0,0],'Middle'],
            'below senior' => ['three_plus',true,[3,3,2,0,0],'Middle'],
            'senior threshold' => ['three_plus',true,[3,3,3,0,0],'Senior'],
            'below lead' => ['three_plus',true,[3,3,3,3,1],'Senior'],
            'lead threshold' => ['three_plus',true,[3,3,3,3,2],'Lead'],
            'maximum' => ['three_plus',true,[3,3,3,3,3],'Lead'],
            'no experience' => ['none',true,[3,3,3,3,3],'Intern'],
            'lead capped by experience' => ['up_to_year',true,[3,3,3,3,3],'Senior'],
            'lead capped by project' => ['three_plus',false,[3,3,3,3,3],'Senior'],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_grade_boundaries_are_deterministic(string $experience, bool $project, array $answers, string $expected): void
    {
        $qualifications = new Collection(array_map(fn ($title) => new Qualification(['title' => $title]), ['Intern','Junior','Middle','Senior','Lead','Head']));
        $service = new ProfessionalLevelService();
        $level = $service->currentLevel(['commercial_experience' => $experience,'completed_project' => $project,'grade_answers' => $answers], collect(), $qualifications);
        $this->assertSame($expected, $level->title);
    }
}
