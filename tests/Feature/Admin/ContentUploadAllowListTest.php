<?php

namespace Tests\Feature\Admin;

use App\Enums\ContentUploadAction;
use App\Enums\UploadRuleGroup;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\LearningMaterial;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\Learning\ContentUploadLedger;
use App\Services\Learning\UploadAllowList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsContentDesk;
use Tests\TestCase;

/**
 * The contract the content desk allow-list panel and dropzone depend on: the payload the panel
 * renders, the save the editor posts, and the refusal RevisionWriter records before a file is
 * written. Every request runs against the registered admin.content.upload endpoints.
 */
final class ContentUploadAllowListTest extends TestCase
{
    use AcademicAccess, BuildsContentDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContentDesk();
    }

    public function test_the_desk_and_the_allow_list_payload_reach_an_entitled_role(): void
    {
        $this->academicUser();
        $this->get("/admin/content/{$this->offering->id}")->assertOk();

        $payload = $this->getJson('/admin/content/upload')->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeaderContains('Cache-Control', 'private')->json();

        $this->assertSame(UploadAllowList::MAX_SIZE_MIB, $payload['sizeLimitMib']);
        $this->assertCount(count(UploadRuleGroup::cases()), $payload['groups']);
        $this->assertSame(['group', 'label', 'extensions', 'accepted', 'checks'], array_keys($payload['groups'][0]));
        $this->assertSame(['mode', 'label'], array_keys($payload['groups'][0]['checks'][0]));
        $this->assertContains('pdf', $payload['allowed']);
        $this->assertSame([], $payload['rejections']);
    }

    public function test_a_role_without_the_desk_permission_is_refused_the_save(): void
    {
        $this->academicUser('ict_admin');
        $this->get("/admin/content/{$this->offering->id}")->assertForbidden();
        $this->get('/admin/uploads')->assertForbidden();

        $this->post('/admin/content/upload', $this->validSet())->assertForbidden();
        $this->assertSame(0, SystemConfiguration::where('key', UploadAllowList::KEY)->count());
    }

    public function test_the_policy_page_carries_the_allow_list_away_from_the_content_desk(): void
    {
        $this->academicUser();

        $this->get('/admin/uploads')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/UploadPolicy')
            ->where('endpoint', '/admin/content/upload'));
    }

    public function test_the_form_request_refuses_types_the_validator_cannot_admit(): void
    {
        $this->academicUser();

        $this->post('/admin/content/upload', ['groups' => [
            ['group' => UploadRuleGroup::Documents->value, 'extensions' => ['exe']],
            ['group' => UploadRuleGroup::Images->value, 'extensions' => ['dwg']],
            ['group' => 'not-a-group', 'extensions' => ['pdf']],
        ]])
            ->assertRedirect()
            ->assertSessionHasErrors(['groups.0.extensions.0', 'groups.1.extensions.0', 'groups.2.group']);

        $this->assertSame(0, SystemConfiguration::where('key', UploadAllowList::KEY)->count());
    }

    public function test_saving_the_valid_set_persists_the_key_and_audits_the_change(): void
    {
        $actor = $this->academicUser();

        $this->from("/admin/content/{$this->offering->id}")
            ->post('/admin/content/upload', $this->validSet())
            ->assertRedirect("/admin/content/{$this->offering->id}")
            ->assertSessionHas('content_receipt', 'Upload allow-list saved.')
            ->assertSessionHasNoErrors();

        $saved = SystemConfiguration::where('key', UploadAllowList::KEY)->sole()->value['groups'];
        $this->assertSame(['pdf', 'docx'], $saved[UploadRuleGroup::Documents->value]);
        $this->assertSame([], $saved[UploadRuleGroup::LinksAndEmbeds->value]);
        $this->assertNotContains('doc', app(UploadAllowList::class)->allowed());

        $audit = AuditLog::where('action', ContentUploadAction::AllowListSaved->value)->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(UploadAllowList::KEY, $audit->subject_key);
        $this->assertSame(['pdf', 'docx'], $audit->details['after'][UploadRuleGroup::Documents->value]);
    }

    public function test_a_refused_revision_write_never_reaches_private_storage(): void
    {
        Storage::fake('academic');
        $admin = $this->academicUser();
        $lecturer = User::whereEmail('lecturer@demo.example.test')->firstOrFail();
        $files = File::count();

        $this->actingAs($lecturer)->post(route('learning.revisions.store', [$this->offering, $this->lesson]), [
            'title' => 'Week one slides',
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent('slides.exe', 'Not a Windows binary.'),
        ])->assertSessionHasErrors(['file' => 'This file type is not on the institution upload allow-list.']);

        $this->assertSame($files, File::count());
        $this->assertSame([], Storage::disk('academic')->allFiles());
        $this->assertSame(0, LearningMaterial::where('title', 'Week one slides')->count());
        $this->assertCount(1, AuditLog::where('action', ContentUploadAction::UploadRejected->value)->get());
        $this->assertSame('executable-type', app(ContentUploadLedger::class)->recent()[0]['reason']);
        $this->actingAs($admin)->getJson('/admin/content/upload')->assertOk()
            ->assertJsonPath('rejections.0.file', 'slides.exe')
            ->assertJsonPath('rejections.0.reason', 'executable-type');
    }

    public function test_the_dropzone_endpoint_refuses_without_writing_a_version(): void
    {
        Storage::fake('academic');
        $this->academicUser();
        $files = File::count();

        $this->post("/admin/content/{$this->offering->id}/{$this->lesson->id}/materials", [
            'title' => 'Desk slides',
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent('desk.exe', 'Not a Windows binary.'),
        ])->assertSessionHasErrors('file');

        $this->assertSame($files, File::count());
        $this->assertSame([], Storage::disk('academic')->allFiles());
        $this->assertSame(0, LearningMaterial::where('title', 'Desk slides')->count());
    }

    /** @return array{groups: list<array{group: string, extensions: list<string>}>} */
    private function validSet(): array
    {
        return ['groups' => [
            ['group' => UploadRuleGroup::Documents->value, 'extensions' => ['pdf', 'docx']],
            ['group' => UploadRuleGroup::Images->value, 'extensions' => ['png']],
            ['group' => UploadRuleGroup::LinksAndEmbeds->value, 'extensions' => []],
        ]];
    }
}
