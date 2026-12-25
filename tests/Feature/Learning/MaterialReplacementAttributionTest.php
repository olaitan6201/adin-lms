<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentAuditAction;
use App\Models\AuditLog;
use App\Models\LearningMaterial;
use App\Models\Lecturer;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UploadFixtures;

/**
 * A replaced file stays attributable: the new bytes become a revision of their own, the author whose version
 * was replaced keeps their revision and their file, and putting the old one back is a third revision rather
 * than an edit of history.
 *
 * Two lecturers on one offering are the case that matters, because the person who replaces a file is not the
 * person who wrote the version being replaced. Every write goes through the lecturer workspace so the audit
 * trail is written with it.
 */
class MaterialReplacementAttributionTest extends LearningTestCase
{
    use UploadFixtures;

    private User $coTeacher;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coTeacher = $this->allocate('Amina Bello');
    }

    public function test_a_replaced_file_keeps_both_authors_and_lets_the_earlier_one_be_read_back(): void
    {
        Storage::fake('academic');
        $lesson = Module::whereOfferingId($this->offering->id)->sole();

        $this->attach($this->teacher, $lesson, 'figure-v1.png', self::PNG);
        $first = $this->revision(1);
        $this->assertSame($this->teacher->id, $first->created_by);

        $this->attach($this->coTeacher, $lesson, 'figure-v2.jpg', self::JPEG);
        $second = $this->revision(2);
        $this->assertSame($this->coTeacher->id, $second->created_by);
        $this->assertNotSame($first->file_id, $second->file_id);
        $this->assertSame(2, MaterialVersion::where('material_id', $this->material->id)->count());

        $this->assertSame(self::PNG, Storage::disk('academic')->get($first->file->object_key));
        $this->assertSame(hash('sha256', self::PNG), $first->file->checksum);
        $this->assertSame(self::JPEG, Storage::disk('academic')->get($second->file->object_key));

        $desk = $this->versionsOf($this->base, $lesson, $this->teacher);
        $this->assertSame([2, 1], array_column($desk, 'revision'));
        $this->assertSame(
            [$this->coTeacher->full_name, $this->teacher->full_name],
            array_column($desk, 'author'),
        );

        $player = $this->versionsOf($this->play, $lesson, $this->learner);
        $this->assertSame([2], array_column($player, 'revision'));
        $this->assertNull($player[0]['author']);

        $this->actingAs($this->learner)->get(route('learning.download', [$this->offering, $second]))->assertOk();
        $this->actingAs($this->learner)
            ->get(route('learning.download', [$this->offering, $first]))
            ->assertNotFound();
    }

    public function test_restoring_an_earlier_revision_appends_it_as_the_current_one_under_the_restorer(): void
    {
        Storage::fake('academic');
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $this->attach($this->teacher, $lesson, 'figure-v1.png', self::PNG);
        $this->attach($this->coTeacher, $lesson, 'figure-v2.jpg', self::JPEG);
        $first = $this->revision(1);

        $this->actingAs($this->teacher)
            ->post(route('lecturer.courses.materials.restore', [
                'offering' => $this->offering,
                'lesson' => $lesson,
                'material' => $this->material,
                'version' => $first,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $this->offering->id, 'tab' => 'resources']));

        $third = $this->revision(3);
        $this->assertSame($this->teacher->id, $third->created_by, 'The restore was written as somebody else.');
        $this->assertSame($first->file_id, $third->file_id, 'Restoring copied the file instead of reusing it.');
        $this->assertSame($this->coTeacher->id, $this->revision(2)->created_by, 'Restoring rewrote the version it replaced.');

        $desk = $this->versionsOf($this->base, $lesson, $this->teacher);
        $this->assertSame([3, 2, 1], array_column($desk, 'revision'));
        $this->assertSame(
            [$this->teacher->full_name, $this->coTeacher->full_name, $this->teacher->full_name],
            array_column($desk, 'author'),
        );
        $this->assertSame([3], array_column($this->versionsOf($this->play, $lesson, $this->learner), 'revision'));

        $this->assertSame(
            self::PNG,
            $this->actingAs($this->teacher)->get(route('learning.download', [$this->offering, $third]))
                ->assertOk()
                ->streamedContent(),
        );
        $this->assertSame(
            self::JPEG,
            $this->get(route('learning.download', [$this->offering, $this->revision(2)]))
                ->assertOk()
                ->streamedContent(),
        );

        $audits = AuditLog::where('subject_key', 'learning_materials:'.$this->material->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
        $this->assertSame([
            ContentAuditAction::MaterialRevised->value,
            ContentAuditAction::MaterialRevised->value,
            ContentAuditAction::MaterialRestored->value,
        ], $audits->pluck('action')->all());
        $this->assertSame(
            [$this->teacher->id, $this->coTeacher->id, $this->teacher->id],
            $audits->pluck('actor_id')->all(),
        );
        $this->assertSame(1, $audits->last()->details['restored_from']);
        $this->assertSame($first->file_id, $audits->last()->details['file']);
    }

    /** Writes a replacement to the same material through the lecturer's own workspace door. */
    private function attach(User $actor, Module $lesson, string $filename, string $bytes): void
    {
        $door = route('lecturer.courses.materials.store', array_filter([
            'offering' => $this->offering,
            'lesson' => $lesson,
            'material' => $this->material->id ?? null,
        ]));
        $this->actingAs($actor)->post($door, [
            'title' => 'Week one figure',
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent($filename, $bytes),
        ])->assertSessionHasNoErrors();

        $this->material ??= LearningMaterial::where('module_id', $lesson->id)->whereTitle('Week one figure')->sole();
    }

    private function revision(int $revision): MaterialVersion
    {
        return MaterialVersion::where('material_id', $this->material->id)->where('revision', $revision)->sole();
    }

    /**
     * The revision rows one desk page hands for this lesson's material, newest first, as the given account.
     *
     * @return list<array<string, mixed>>
     */
    private function versionsOf(string $page, Module $lesson, User $actor): array
    {
        $this->actingAs($actor);
        $lessons = $this->get($page)->assertOk()->viewData('page')['props']['lessons'];

        foreach ($lessons as $row) {
            if ($row['id'] !== $lesson->id) {
                continue;
            }

            foreach ($row['materials'] as $material) {
                if ($material['id'] === $this->material->id) {
                    return $material['versions'];
                }
            }
        }

        $this->fail("{$page} does not list material {$this->material->id} for {$actor->email}.");
    }

    /** A second lecturer on the same offering, as an allocation edit would create one. */
    private function allocate(string $name): User
    {
        $account = User::factory()->create(['full_name' => $name]);
        $lecturer = Lecturer::factory()->create(['user_id' => $account->id]);
        TeachingAllocation::factory()->create([
            'lecturer_id' => $lecturer->id,
            'offering_id' => $this->offering->id,
        ]);

        return $account;
    }
}
