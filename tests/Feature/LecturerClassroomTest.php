<?php

namespace Tests\Feature;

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

        $this->assertSame(
            ['description', 'semester', 'room', 'sessionsBadge', 'sessions', 'recordings', 'note'],
            array_keys($data),
        );
        $this->assertSame('No courses are allocated to you this semester.', $data['description']);
        $this->assertNull($data['semester']);
        $this->assertNull($data['room']);
        $this->assertSame('', $data['sessionsBadge']);
        $this->assertSame([], $data['sessions']);
        $this->assertSame([], $data['recordings']);
        $this->assertStringStartsWith('Each class session keeps its own meeting link', $data['note']);
    }

    public function test_an_allocation_without_classes_says_so(): void
    {
        $data = $this->openClassroom($this->unmeasuredCoursesFixture());

        $this->assertSame('No classes are scheduled for your courses.', $data['description']);
        $this->assertSame('', $data['sessionsBadge']);
        $this->assertSame([], $data['sessions']);
        $this->assertSame([], $data['recordings']);
    }

    public function test_sessions_are_ordered_and_scoped_to_the_lecturers_offering(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);

        $this->assertSame(
            'Live classes across the courses allocated to you, each with its own meeting link and register.',
            $data['description'],
        );
        $this->assertSame('2026/2027: semester 1', $data['semester']);
        $this->assertSame([
            'Tutorial: consolidation',
            'Workshop: narrative voice',
            'Cancelled clinic',
            'Practical briefing: titration',
            'Foreign archive',
        ], array_column($data['sessions'], 'title'));
        $this->assertSame(['live', 'scheduled', 'cancelled', 'completed', 'completed'], array_column($data['sessions'], 'state'));
        $this->assertSame(['In session', 'Scheduled', 'Cancelled', 'Completed', 'Completed'], array_column($data['sessions'], 'stateLabel'));
        $this->assertSame(['Jitsi', 'In person', 'In person', 'Custom link', 'In person'], array_column($data['sessions'], 'mode'));
        $this->assertSame(['sky', 'slate', 'slate', 'sky', 'slate'], array_column($data['sessions'], 'modeTone'));
        $this->assertSame([2, 0, 0, 1, 0], array_column($data['sessions'], 'attendees'));
        $this->assertSame([3, 3, 3, 3, 3], array_column($data['sessions'], 'capacity'));
        $this->assertSame(['ACC302'], array_values(array_unique(array_column($data['sessions'], 'code'))));
        $this->assertSame('2 scheduled', $data['sessionsBadge']);
        $this->assertSame([
            'id', 'code', 'title', 'starts', 'startsAtIso', 'duration', 'mode',
            'modeTone', 'attendees', 'capacity', 'state', 'stateLabel',
        ], array_keys($data['sessions'][0]));
        $this->assertSame('60 min', $data['sessions'][0]['duration']);
    }

    public function test_recordings_come_only_from_attached_materials_in_the_same_offering(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);

        $this->assertCount(1, $data['recordings']);
        $this->assertSame(['id', 'title', 'code', 'module', 'date'], array_keys($data['recordings'][0]));
        $this->assertSame($fixture['material']->id, $data['recordings'][0]['id']);
        $this->assertSame('Tutorial recording', $data['recordings'][0]['title']);
        $this->assertSame('Week 3 — Volumetric analysis', $data['recordings'][0]['module']);
        $this->assertSame('29 Nov 2026', $data['recordings'][0]['date']);
    }

    public function test_the_payload_carries_no_admin_only_keys(): void
    {
        $data = $this->openClassroom($this->classroomFixture());
        $keys = [];
        array_walk_recursive($data, function (mixed $value, string $key) use (&$keys): void {
            $keys[] = $key;
        });

        foreach (['contentUrl', 'attendanceUrl', 'attendanceDataUrl', 'recordingUrl', 'recordingLookup', 'questionsUrl', 'transcript'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys);
        }
    }

    public function test_academic_navigation_offers_the_classroom_to_lecturers(): void
    {
        $fixture = $this->classroomFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());

        $this->assertContains(['label' => 'Live classroom', 'href' => '/lecturer/classroom'], $links);
        $this->assertSame('/lecturer/classroom', route('lecturer.classroom', absolute: false));
    }
}
