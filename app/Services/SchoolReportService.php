<?php

namespace App\Services;

use App\Models\Section;
use App\Models\StudentGrade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SchoolReportService
{
    public function report(?int $gradeLevel): array
    {
        return DB::transaction(function () use ($gradeLevel): array {
            $base = StudentGrade::query()
                ->finalized()
                ->when($gradeLevel !== null, fn (Builder $query) => $query->where('sections.grade_level', $gradeLevel));

            $grades = (clone $base)
                ->select('student_grades.*')
                ->with(['student', 'section', 'subject']);
            $average = StudentGrade::gradeAverageExpression();
            $total = (clone $base)->count();
            $passed = (clone $base)->whereRaw("{$average} >= 75")->count();

            $distribution = (clone $base)
                ->selectRaw("CASE
                    WHEN {$average} >= 90 THEN '90-100'
                    WHEN {$average} >= 80 THEN '80-89'
                    WHEN {$average} >= 75 THEN '75-79'
                    ELSE 'Below 75'
                END AS band, COUNT(*) AS total")
                ->groupBy('band')
                ->pluck('total', 'band');

            return [
                'gradeLevels' => Section::query()->distinct()->orderBy('grade_level')->pluck('grade_level'),
                'selectedGradeLevel' => $gradeLevel,
                'summary' => [
                    'total' => $total,
                    'average_gpa' => $total === 0 ? 0 : round((clone $base)->selectRaw("AVG({$average}) AS value")->value('value'), 2),
                    'passed' => $passed,
                    'passing_rate' => $total === 0 ? 0 : round(($passed / $total) * 100, 1),
                ],
                'distribution' => collect(['75-79', '80-89', '90-100', 'Below 75'])
                    ->map(fn (string $band): array => ['band' => $band, 'count' => (int) ($distribution[$band] ?? 0)])
                    ->values(),
                'grades' => $grades->orderByDesc('student_grades.created_at')->paginate(15)->withQueryString(),
            ];
        });
    }
}
