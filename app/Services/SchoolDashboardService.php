<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentGrade;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SchoolDashboardService
{
    public function overview(): array
    {
        return DB::transaction(function (): array {
            $gradedRecords = StudentGrade::query()
                ->finalized();
            $average = StudentGrade::gradeAverageExpression();
            $gradeCount = (clone $gradedRecords)->count();
            $passingCount = (clone $gradedRecords)->whereRaw("{$average} >= 75")->count();

            $distribution = (clone $gradedRecords)
                ->selectRaw("CASE
                    WHEN {$average} >= 90 THEN '90+'
                    WHEN {$average} >= 80 THEN '80-89'
                    WHEN {$average} >= 75 THEN '75-79'
                    ELSE '<75'
                END AS band, COUNT(*) AS total")
                ->groupBy('band')
                ->pluck('total', 'band')
                ->all();

            $totals = [
                'students' => Student::count(),
                'subjects' => Subject::count(),
                'teachers' => Teacher::count(),
                'passing_rate' => $gradeCount === 0 ? 0 : round(($passingCount / $gradeCount) * 100, 1),
            ];
            $distribution = collect(['90+', '80-89', '75-79', '<75'])
                ->map(fn (string $band): array => [
                    'band' => $band,
                    'count' => (int) ($distribution[$band] ?? 0),
                ])
                ->values()
                ->all();

            $validator = Validator::make(
                ['totals' => $totals, 'distribution' => $distribution],
                [
                    'totals.students' => ['required', 'integer', 'min:0'],
                    'totals.subjects' => ['required', 'integer', 'min:0'],
                    'totals.teachers' => ['required', 'integer', 'min:0'],
                    'totals.passing_rate' => ['required', 'numeric', 'between:0,100'],
                    'distribution' => ['required', 'array', 'size:4'],
                    'distribution.*.band' => ['required', 'string', 'distinct', 'in:90+,80-89,75-79,<75'],
                    'distribution.*.count' => ['required', 'integer', 'min:0'],
                ],
            );
            $validator->after(function ($validator) use ($gradeCount, $passingCount, $distribution): void {
                if ($passingCount > $gradeCount) {
                    $validator->errors()->add('totals.passing_rate', 'The passing count exceeds the finalized grade count.');
                }

                if (array_sum(array_column($distribution, 'count')) !== $gradeCount) {
                    $validator->errors()->add('distribution', 'The distribution does not match the finalized grade count.');
                }
            });
            $validator->validate();

            $recentGrades = StudentGrade::query()
                ->finalized()
                ->select('student_grades.*')
                ->with(['student', 'subject', 'section'])
                ->orderByDesc('student_grades.created_at')
                ->limit(6)
                ->get();
            $recentGrades->each(function (StudentGrade $grade): void {
                if ($grade->student !== null) {
                    $grade->student->student_name = $this->sanitizeDisplayText($grade->student->student_name);
                }

                if ($grade->subject !== null) {
                    $grade->subject->subject_name = $this->sanitizeDisplayText($grade->subject->subject_name);
                }
            });

            return [
                'totals' => $totals,
                'distribution' => collect($distribution),
                'recentGrades' => $recentGrades,
            ];
        });
    }

    private function sanitizeDisplayText(string $value): string
    {
        return trim(strip_tags($value));
    }
}
