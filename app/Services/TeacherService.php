<?php

namespace App\Services;

use App\Models\Teacher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        return DB::transaction(fn (): LengthAwarePaginator => Teacher::query()
            ->with('subjects')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->where(fn ($query) => $query
                    ->where('teacher_name', 'like', "%{$search}%")
                    ->orWhere('teacher_code', 'like', "%{$search}%")))
            ->orderBy('teacher_name')
            ->paginate(12)
            ->withQueryString());
    }

    public function create(array $data): Teacher
    {
        return DB::transaction(fn (): Teacher => Teacher::create([
            'teacher_code' => strtoupper(trim(strip_tags($data['teacher_code']))),
            'teacher_name' => trim(strip_tags($data['teacher_name'])),
        ]));
    }

    public function update(array $data, int $id): Teacher
    {
        return DB::transaction(function () use ($data, $id): Teacher {
            $teacher = Teacher::findOrFail($id);
            $teacher->update([
                'teacher_code' => strtoupper(trim(strip_tags($data['teacher_code']))),
                'teacher_name' => trim(strip_tags($data['teacher_name'])),
            ]);

            return $teacher;
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $teacher = Teacher::findOrFail($id);

            if ($teacher->subjects()->exists()) {
                throw ValidationException::withMessages([
                    'record' => "Reassign or remove this teacher's subjects before deleting the teacher.",
                ]);
            }

            $teacher->delete();
        });
    }
}
