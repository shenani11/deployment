<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        return DB::transaction(fn (): LengthAwarePaginator => Student::query()
            ->with('latestGrade.section')
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(fn ($query) => $query
                    ->where('student_name', 'like', "%{$search}%")
                    ->orWhere('student_lrn', 'like', "%{$search}%"));
            })
            ->when($filters['grade_level'] ?? null, fn ($query, string $gradeLevel) => $query->whereHas(
                'grades.section',
                fn ($query) => $query->where('grade_level', $gradeLevel)
            ))
            ->orderBy('student_name')
            ->paginate(12)
            ->withQueryString());
    }

    public function create(array $data): Student
    {
        return DB::transaction(function () use ($data): Student {
            $lrn = $this->formatLrn($data['student_lrn']);
            $this->ensureLrnAvailable($lrn);

            return Student::create([
                'student_lrn' => $lrn,
                'student_name' => $this->sanitize($data['student_name']),
            ]);
        });
    }

    public function update(array $data, int $id): Student
    {
        return DB::transaction(function () use ($data, $id): Student {
            $student = Student::findOrFail($id);
            $lrn = $this->formatLrn($data['student_lrn']);
            $this->ensureLrnAvailable($lrn, $student->id);

            $student->update([
                'student_lrn' => $lrn,
                'student_name' => $this->sanitize($data['student_name']),
            ]);

            return $student;
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(fn () => Student::findOrFail($id)->delete());
    }

    private function ensureLrnAvailable(string $lrn, ?int $ignoreId = null): void
    {
        $query = Student::where('student_lrn', $lrn);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'student_lrn' => 'That LRN already belongs to a student.',
            ]);
        }
    }

    private function formatLrn(string $value): string
    {
        return str_pad(preg_replace('/\D+/', '', trim($value)), 12, '0', STR_PAD_LEFT);
    }

    private function sanitize(string $value): string
    {
        return trim(strip_tags($value));
    }
}
