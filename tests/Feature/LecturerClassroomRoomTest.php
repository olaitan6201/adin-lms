<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

class LecturerClassroomRoomTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_session_inside_its_window_opens_the_room(): void
    {
        Carbon::setTestNow('2026-12-03 16:20:00');
        $fixture = $this->classroomFixture();
        $page = $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/classroom');
        $page->assertOk();
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('Lecturer/Classroom'));
        $data = $page->inertiaProps('classroom');
        $room = $data['room'];

        $this->assertSame([
            'id', 'code', 'title', 'starts', 'ends', 'elapsed', 'presenter',
            'presentLabel', 'enrolledLabel', 'meeting', 'meetingNote', 'meetingAction',
        ], array_keys($room));
        $this->assertSame($fixture['live']->id, $room['id']);
        $this->assertSame('ACC302', $room['code']);
        $this->assertSame('Tutorial: consolidation', $room['title']);
        $this->assertSame('Today, 16:00', $room['starts']);
        $this->assertSame('17:00', $room['ends']);
        $this->assertSame('20 minutes since scheduled start', $room['elapsed']);
        $this->assertSame('Allocated lecturer: Amara Okeke', $room['presenter']);
        $this->assertSame('2 marked present', $room['presentLabel']);
        $this->assertSame('of 3 registered learners; not a connected count', $room['enrolledLabel']);
        $this->assertSame([
            'label' => 'Jitsi',
            'embeddable' => true,
            'embedUrl' => 'https://meet.example/adin-acc302',
            'joinUrl' => 'https://meet.example/adin-acc302',
        ], $room['meeting']);
        $this->assertSame('Meeting controls live inside the Jitsi room.', $room['meetingNote']);
        $this->assertSame('Open Jitsi in a new tab', $room['meetingAction']);
        $this->assertSame('live', $data['sessions'][0]['state']);
    }

    public function test_no_room_is_reported_outside_the_session_window(): void
    {
        Carbon::setTestNow('2026-12-03 16:20:00');
        $fixture = $this->classroomFixture();
        Carbon::setTestNow('2026-12-03 18:00:00');
        $data = $this->openClassroom($fixture);

        $this->assertNull($data['room']);
        $this->assertSame('scheduled', $data['sessions'][0]['state']);
        $this->assertSame('completed', collect($data['sessions'])->firstWhere('id', $fixture['live']->id)['state']);
        $this->assertSame('1 scheduled', $data['sessionsBadge']);
    }
}
