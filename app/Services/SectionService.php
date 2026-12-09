<?php

namespace App\Services;

use App\Models\Section;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SectionService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        return DB::transaction(fn (): LengthAwarePaginator => Section::query()
            ->withCount('grades')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->where(fn ($query) => $query
                    ->where('section_name', 'like', "%{$search}%")
                    ->orWhere('strand', 'like', "%{$search}%")))
            ->orderBy('grade_level')
            ->orderBy('section_name')
            ->paginate(12)
            ->withQueryString());
    }

    public function create(array $data): Section
    {
        return DB::transaction(fn (): Section => Section::create($this->sanitize($data)));
    }

    public function update(array $data, int $id): Section
    {
        return DB::transaction(function () use ($data, $id): Section {
            $section = Section::findOrFail($id);
            $section->update($this->sanitize($data));

            return $section;
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $section = Section::findOrFail($id);

            if ($section->grades()->exists()) {
                throw ValidationException::withMessages([
                    'record' => "Move or remove this section's enrollments before deleting the section.",
                ]);
            }

            $section->delete();
        });
    }

    private function sanitize(array $data): array
    {
        return [
            'section_name' => trim(strip_tags($data['section_name'])),
            'grade_level' => $data['grade_level'],
            'strand' => isset($data['strand']) ? trim(strip_tags($data['strand'])) : null,
        ];
    }
}
