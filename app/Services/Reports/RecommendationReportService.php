<?php

namespace App\Services\Reports;

use App\Models\RecommendationReport;
use App\Services\RecommendationService;
use Illuminate\Support\Str;

class RecommendationReportService
{
    public function __construct(private readonly RecommendationService $recommendations)
    {
    }

    public function create(array $input): array
    {
        $result = $this->recommendations->recommend($input);
        $report = RecommendationReport::create([
            'report_uuid' => (string) Str::uuid(),

            'session_id' => (string) Str::uuid(),
            'input_data' => $input,
            'view_count' => 1,
            'last_viewed_at' => now(),
        ]);

        return $this->payload($report, $result);
    }

    public function get(string $reportUuid): array
    {
        $report = RecommendationReport::where('report_uuid', $reportUuid)->firstOrFail();
        $result = $this->recommendations->recommend($report->input_data);
        $report->increment('view_count', 1, ['last_viewed_at' => now()]);

        return $this->payload($report, $result);
    }

    private function payload(RecommendationReport $report, array $result): array
    {
        return $result + [
            'report_uuid' => $report->report_uuid,
            'report_url' => url('/recommendations/' . $report->report_uuid),
            'input_data' => $report->input_data,
        ];
    }
}
