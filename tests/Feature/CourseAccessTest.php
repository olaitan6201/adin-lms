<?php

namespace Tests\Feature;

use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CourseAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_access_tracks_registration_even_in_an_existing_session(): void
    {
        $this->withoutVite();
        $this->get('/student/courses')->assertRedirect(route('login'));
        $user = User::factory()->create();
        $student = Student::factory()->create(['user_id' => $user->id]);
        $published = [
            'status' => 'published', 'section' => 'A', 'delivery_mode' => 'blended',
            'approved_by' => $user->id, 'approved_at' => now(), 'semester_id' => Semester::factory(),
            'curriculum_course_id' => CurriculumCourse::factory(),
        ];
        $course = Offering::factory()->create($published)->id;
        $other = Offering::factory()->create($published)->id;
        $enrolment = Enrolment::factory()->create(['student_id' => $student->id, 'offering_id' => $course])->id;

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('student.courses'));
        $this->get('/student/courses')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Student/Courses')->has('courses.courses', 1)->where('courses.courses.0.id', $course));
        $this->get("/student/courses/{$course}")->assertOk();
        $this->get("/student/courses/{$other}")->assertNotFound();

        DB::table('enrolments')->where('id', $enrolment)->update(['status' => 'withdrawn', 'source_revision' => 2]);
        $this->get("/student/courses/{$course}")->assertNotFound();
        $this->get('/student/courses')->assertInertia(fn (AssertableInertia $page) => $page->has('courses.courses', 0));
        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
