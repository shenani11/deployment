<?php

namespace App\Services;

use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubjectService
{
    public function paginatedSubjects(): LengthAwarePaginator
    {
        return DB::transaction(fn (): LengthAwarePaginator => Subject::with('teacher')
            ->orderBy('subject_code')
            ->paginate(15));
    }

    public function creationData(): array
    {
        return DB::transaction(fn (): array => [
            'teachers' => Teacher::orderBy('teacher_name')
                ->get(['id', 'teacher_code', 'teacher_name']),
        ]);
    }

    public function createSubject(array $data): Subject
    {
        return DB::transaction(function () use ($data): Subject {
            $subject = Subject::create([
                'subject_code' => strtoupper($this->sanitizeString($data['subject_code'])),
                'subject_name' => $this->sanitizeString($data['subject_name']),
                'teacher_id' => $data['teacher_id'],
            ]);

            return $subject->load('teacher');
        });
    }

    public function updateSubject(array $data, int $id): Subject
    {
        return DB::transaction(function () use ($data, $id): Subject {
            $subject = Subject::findOrFail($id);
            $subject->update([
                'subject_code' => strtoupper($this->sanitizeString($data['subject_code'])),
                'subject_name' => $this->sanitizeString($data['subject_name']),
                'teacher_id' => $data['teacher_id'],
            ]);

            return $subject->load('teacher');
        });
    }

    public function deleteSubject(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $subject = Subject::findOrFail($id);

            if ($subject->grades()->exists()) {
                throw ValidationException::withMessages([
                    'subject' => 'This subject has grade records and cannot be deleted.',
                ]);
            }

            $subject->delete();
        });
    }

    private function sanitizeString(string $value): string
    {
        return trim(strip_tags($value));
    }
}
