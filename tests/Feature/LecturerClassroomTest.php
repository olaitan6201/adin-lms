<?php

namespace Tests\Feature;

use App\Models\LearningMaterial;
use App\Models\Offering;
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
        $offering = $this->classroomFixture()['offering'];

        $this->get('/lecturer/classroom/'.$offering->id)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/lecturer/classroom/'.$offering->id)->assertForbidden();
    }

    public function test_the_bare_path_does_not_open_and_a_foreign_offering_is_forbidden(): void
    {
        $fixture = $this->classroomFixture();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());

        $this->get('/lecturer/classroom')->assertNotFound();

        $foreign = Offering::query()
            ->whereHas('curriculumCourse.course', fn ($course) => $course->where('code', 'ENG210'))
            ->firstOrFail();
        $this->get('/lecturer/classroom/'.$foreign->id)->assertForbidden();
    }

    public function test_an_allocation_without_classes_is_scoped_to_its_offering(): void
    {
        $fixture = $this->unmeasuredCoursesFixture();
        $data = $this->openClassroom($fixture);

        $this->assertArrayNotHasKey('description', $data);
        $this->assertSame([], $data['sessions']);
        $this->assertSame(['recordings' => []], $data['archive']);
        $this->assertNull($data['room']);
        $this->assertNull($data['attendanceSessionId']);
        $this->assertSame((string) $fixture['offering']->external_offering_id, $data['scope']['id']);
        $this->assertSame('ONE101 · Solo Module', $data['scope']['label']);
        $this->assertSame('/lecturer/classroom/'.$fixture['offering']->id, $data['store']);
        $this->assertSame('/lecturer/classroom/offerings', $data['offeringLookup']);
    }

    public function test_sessions_are_the_shared_scoped_read_in_time_order(): void
    {
        $fixture = $this->classroomFixture();
        $data = $this->openClassroom($fixture);

        $this->assertSame((string) $fixture['offering']->external_offering_id, $data['scope']['id']);
        $this->assertSame('ACC302 · Financial Accounting', $data['scope']['label']);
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
            $this->assertArrayNotHasKey('attachUrl', $session);
            $this->assertSame('/lecturer/classroom/offerings/'.$fixture['offering']->id.'/recordings', $session['recordingLookup']);
            $this->assertSame("/lecturer/classroom/sessions/{$session['id']}/register-data", $session['attendanceDataUrl']);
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
            'sessions', 'room', 'archive', 'store', 'offeringLookup', 'scope', 'attendanceSessionId',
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

    public function test_academic_navigation_opens_the_classroom_through_the_offering_picker(): void
    {
        $fixture = $this->classroomFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());
        $classroom = collect($links)->firstWhere('label', 'Live classroom');

        $this->assertSame('/lecturer/classroom', $classroom['href']);
        $this->assertSame('video', $classroom['icon']);
        $this->assertSame([
            'param' => 'offering',
            'lookup' => '/lecturer/classroom/offerings',
            'template' => '/lecturer/classroom/{offering}',
        ], $classroom['picker']);
    }
}
