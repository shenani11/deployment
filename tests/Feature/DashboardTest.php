<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\StudentGrade;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')->assertOk();
    }

    public function test_dashboard_sanitizes_recent_grade_display_values_and_validates_aggregates(): void
    {
        $this->actingAs(User::factory()->create());

        $student = Student::create([
            'student_lrn' => '000000000001',
            'student_name' => '<b>Alex</b> Student',
        ]);
        $teacher = Teacher::create(['teacher_code' => 'T001', 'teacher_name' => 'Ms. Reyes']);
        $subject = Subject::create([
            'subject_code' => 'MATH',
            'subject_name' => '<i>Mathematics</i>',
            'teacher_id' => $teacher->id,
        ]);
        $section = Section::create(['section_name' => 'STEM 1', 'grade_level' => 11]);
        StudentGrade::create([
            'student_id' => $student->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'prelim_grade' => 80,
            'midterm_grade' => 80,
            'final_grade' => 80,
        ]);

        $this->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('totals.students', 1)
            ->where('totals.subjects', 1)
            ->where('totals.teachers', 1)
            ->where('totals.passing_rate', 100)
            ->where('distribution.1.count', 1)
            ->where('recentGrades.0.student.student_name', 'Alex Student')
            ->where('recentGrades.0.subject.subject_name', 'Mathematics'));
    }
}
