<?php

namespace App\Services;

use App\Models\Section;
use App\Models\Student;
use App\Models\StudentGrade;
use App\Models\Subject;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentGradeService
{
    public function paginatedGrades(): LengthAwarePaginator
    {
        return DB::transaction(fn (): LengthAwarePaginator => StudentGrade::with(['student', 'section', 'subject.teacher'])
            ->orderByDesc('created_at')
            ->paginate(15));
    }

    public function creationData(): array
    {
        return DB::transaction(fn (): array => [
            'students' => Student::orderBy('student_name')
                ->get(['id', 'student_lrn', 'student_name']),
            'sections' => Section::orderBy('grade_level')
                ->orderBy('section_name')
                ->get(),
            'subjects' => Subject::with('teacher')
                ->orderBy('subject_name')
                ->get(),
        ]);
    }

    public function gradeEntryData(): array
    {
        return DB::transaction(fn (): array => [
            'sections' => Section::orderBy('grade_level')
                ->orderBy('section_name')
                ->get(),
            'subjects' => Subject::with('teacher')
                ->orderBy('subject_name')
                ->get(),
        ]);
    }

    public function createStudentGrade(array $data): StudentGrade
    {
        return DB::transaction(function () use ($data): StudentGrade {
            $lrn = $this->formatLrn($data['student_lrn']);
            $studentName = $this->sanitizeString($data['student_name']);
            $section = Section::findOrFail($data['section_id']);
            $periodGrades = $this->periodGrades($data, (int) $section->grade_level);
            $student = $this->findOrCreateStudent($lrn, $studentName);
            $this->ensureGradeIsAvailable($student->id, $data['section_id'], $data['subject_id']);

            $grade = StudentGrade::create([
                'student_id' => $student->id,
                'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'],
                ...$periodGrades,
            ]);

            return $grade->load(['student', 'section', 'subject.teacher']);
        });
    }

    public function enrollStudent(array $data): StudentGrade
    {
        return DB::transaction(function () use ($data): StudentGrade {
            $studentName = $this->sanitizeString($data['student_name']);
            $lrn = $this->formatLrn($data['student_lrn']);
            $student = $this->findOrCreateStudent($lrn, $studentName);
            $this->ensureGradeIsAvailable($student->id, $data['section_id'], $data['subject_id']);

            return StudentGrade::create([
                'student_id' => $student->id,
                'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'],
            ])->load(['student', 'section', 'subject.teacher']);
        });
    }

    public function updateStudentGrade(array $data, int $id): StudentGrade
    {
        return DB::transaction(function () use ($data, $id): StudentGrade {
            $grade = StudentGrade::findOrFail($id);
            $student = Student::findOrFail($grade->student_id);
            $section = Section::findOrFail($data['section_id']);
            $periodGrades = $this->periodGrades($data, (int) $section->grade_level);
            $periodGrades = array_merge([
                'quarter_1_grade' => null,
                'quarter_2_grade' => null,
                'quarter_3_grade' => null,
                'quarter_4_grade' => null,
                'semester_1_grade' => null,
                'semester_2_grade' => null,
            ], $periodGrades);
            $lrn = $this->formatLrn($data['student_lrn']);
            $this->ensureLrnIsAvailable($lrn, $student->id);
            $this->ensureGradeIsAvailable($student->id, $data['section_id'], $data['subject_id'], $grade->id);

            $student->update([
                'student_lrn' => $lrn,
                'student_name' => $this->sanitizeString($data['student_name']),
            ]);

            $grade->update([
                'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'],
                ...$periodGrades,
            ]);

            return $grade->load(['student', 'section', 'subject.teacher']);
        });
    }

    public function deleteStudentGrade(int $id): void
    {
        DB::transaction(fn () => StudentGrade::findOrFail($id)->delete());
    }

    private function sanitizeString(string $value): string
    {
        return trim(strip_tags($value));
    }

    private function formatLrn(string $lrn): string
    {
        $digits = preg_replace('/\D+/', '', strip_tags(trim($lrn)));

        return str_pad($digits, 12, '0', STR_PAD_LEFT);
    }

    private function periodGrades(array $data, int $gradeLevel): array
    {
        $fields = $gradeLevel <= 10
            ? ['quarter_1_grade', 'quarter_2_grade', 'quarter_3_grade', 'quarter_4_grade']
            : ['semester_1_grade', 'semester_2_grade'];
        $grades = [];

        foreach ($fields as $field) {
            if (! isset($data[$field]) || $data[$field] === '') {
                throw ValidationException::withMessages([
                    $field => 'Enter a grade for every required grading period.',
                ]);
            }

            $grades[$field] = round((float) $data[$field], 2);
        }

        return $grades;
    }

    private function findOrCreateStudent(string $lrn, string $name): Student
    {
        $student = Student::firstOrCreate(
            ['student_lrn' => $lrn],
            ['student_name' => $name]
        );

        if (! $student->wasRecentlyCreated && $student->student_name !== $name) {
            $student->update(['student_name' => $name]);
        }

        return $student;
    }

    private function ensureLrnIsAvailable(string $lrn, int $studentId): void
    {
        if (Student::where('student_lrn', $lrn)->where('id', '!=', $studentId)->exists()) {
            throw ValidationException::withMessages([
                'student_lrn' => 'That LRN already belongs to another student.',
            ]);
        }
    }

    private function ensureGradeIsAvailable(int $studentId, int $sectionId, int $subjectId, ?int $ignoreGradeId = null): void
    {
        $query = StudentGrade::where('student_id', $studentId)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId);

        if ($ignoreGradeId !== null) {
            $query->where('id', '!=', $ignoreGradeId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'subject_id' => 'This student already has a record for that subject in this section.',
            ]);
        }
    }
}
