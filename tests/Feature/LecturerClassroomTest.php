<?php

namespace Tests\Feature;

use App\Models\LearningMaterial;
use App\Models\User;
use App\Services\Academics\AcademicNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

class LecturerClassroomTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_redirected_and_non_lecturers_are_forbidden(): void
    {
        $this->get('/lecturer/classroom')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/lecturer/classroom')->assertForbidden();
    }

    public function test_an_unallocated_lecturer_gets_the_empty_payload(): void
    {
        $data = $this->openClassroom($this->emptyCoursesFixture());

        foreach ([
            'description', 'sessions', 'room', 'archive', 'store', 'offeringLookup',
            'scope', 'attendanceSessionId',
        ] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
        $this->assertSame('No courses are allocated to you this semester.', $data['description']);
        $this->assertSame([], $data['sessions']);
        $this->assertNull($data['room']);
        $this->assertSame(['recordings' => []], $data['archive']);
        $this->assertNull($data['scope']);
        $this->assertNull($data['attendanceSessionId']);
        $this->assertSame('/lecturer/classroom', $data['store']);
        $this->assertSame('/lecturer/classroom/offerings', $data['offeringLookup']);
    }

    public function test_an_allocation_without_classes_says_so(): void
    {
        $data = $this->openClassroom($this->unmeasuredCoursesFixture());

        $this->assertSame('No classes are scheduled for your courses.', $data['description']);
        $this->assertSame([], $data['sessions']);
        $this->assertSame(['recordings' => []], $data['archive']);
        $this->assertNull($data['room']);
        $this->assertNull($data['attendanceSessionId']);
    }

    public function test_sessions_are_the_shared_scoped_read_in_time_order(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);

        $this->assertSame(
            'Live classes across the courses allocated to you, each with its own meeting link and register.',
            $data['description'],
        );
        $this->assertSame([
            'Foreign archive',
            'Practical briefing: titration',
            'Cancelled clinic',
            'Tutorial: consolidation',
            'Workshop: narrative voice',
        ], array_column($data['sessions'], 'title'));
        $this->assertSame(
            ['completed', 'completed', 'cancelled', 'scheduled', 'scheduled'],
            array_column($data['sessions'], 'state'),
        );
        $this->assertSame(
            ['In person', 'Custom link', 'In person', 'Jitsi', 'In person'],
            array_column($data['sessions'], 'mode'),
        );
        $this->assertSame([0, 1, 0, 2, 0], array_column($data['sessions'], 'attendees'));
        $this->assertSame([3, 3, 3, 3, 3], array_column($data['sessions'], 'capacity'));
        $this->assertSame(['ACC302'], array_values(array_unique(array_column($data['sessions'], 'course'))));
        $this->assertSame('60 min', $data['sessions'][0]['duration']);
    }

    public function test_links_stay_inside_the_lecturers_surface(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);
        $byTitle = collect($data['sessions'])->keyBy('title');

        $this->assertSame($fixture['live']->id, $data['attendanceSessionId']);
        $this->assertSame($fixture['live']->id, $data['room']['id']);
        $this->assertSame('2 marked present', $data['room']['joined']);

        foreach ($data['sessions'] as $session) {
            $this->assertNull($session['contentUrl']);
            $this->assertNull($session['attendanceUrl']);
            $this->assertSame('/lecturer/classroom/offerings/'.$fixture['offering']->id.'/recordings', $session['recordingLookup']);
            $this->assertSame("/lecturer/classroom/sessions/{$session['id']}/register-data", $session['attendanceDataUrl']);
            $this->assertSame("/lecturer/classroom/sessions/{$session['id']}/recording", $session['attachUrl']);
        }

        $recording = $byTitle['Practical briefing: titration']['recordingUrl'];
        $this->assertStringStartsWith('/lecturer/courses/'.$fixture['offering']->id.'?tab=resources', $recording);
        $this->assertStringContainsString('module='.$fixture['material']->module_id, $recording);
        $this->assertStringContainsString('q=Tutorial+recording', $recording);
        $this->assertNull($byTitle['Foreign archive']['recordingUrl']);
    }

    public function test_recordings_come_only_from_materials_in_the_same_offering(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);

        $this->assertCount(1, $data['archive']['recordings']);
        $recording = $data['archive']['recordings'][0];
        $this->assertSame(
            ['id', 'title', 'course', 'date', 'length', 'views', 'transcript', 'resourceUrl'],
            array_keys($recording),
        );
        $this->assertSame($fixture['material']->id, $recording['id']);
        $this->assertSame('Tutorial recording', $recording['title']);
        $this->assertSame('ACC302', $recording['course']);
        $this->assertSame('—', $recording['length']);
        $this->assertSame('—', $recording['views']);
        $this->assertStringStartsWith('/lecturer/courses/'.$fixture['offering']->id, $recording['resourceUrl']);
        $this->assertSame($fixture['material']->id, LearningMaterial::query()->findOrFail($recording['id'])->id);
    }

    public function test_the_payload_carries_no_admin_destination(): void
    {
        $data = $this->openClassroom($this->classroomFixture());
        $classroom = array_intersect_key($data, array_flip([
            'description', 'sessions', 'room', 'archive', 'store', 'offeringLookup',
            'scope', 'attendanceSessionId',
        ]));

        array_walk_recursive($classroom, function (mixed $value): void {
            if (! is_string($value)) {
                return;
            }

            foreach (['/admin/', 'admin.classroom', 'admin.attendance', 'admin.content'] as $admin) {
                $this->assertStringNotContainsString($admin, $value);
            }
        });
    }

    public function test_academic_navigation_offers_the_classroom_to_lecturers(): void
    {
        $fixture = $this->classroomFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());

        $this->assertContains(['label' => 'Live classroom', 'href' => '/lecturer/classroom'], $links);
        $this->assertSame('/lecturer/classroom', route('lecturer.classroom', absolute: false));
    }
}
