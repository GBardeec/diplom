<?php

namespace Database\Seeders;

use App\Models\Qualification;
use Illuminate\Database\Seeder;

class QualificationSeeder extends Seeder
{
    public function run(): void
    {
        $qualifications = [
            'Intern',
            'Junior',
            'Middle',
            'Senior',
            'Lead',
        ];

        foreach ($qualifications as $qualification) {
            Qualification::firstOrCreate(
                ['title' => $qualification],
                ['title' => $qualification]
            );
        }
    }
}
