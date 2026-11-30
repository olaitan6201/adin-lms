<?php

namespace Tests\Feature\Admin;

use App\Enums\OrganisationAuditAction;
use App\Models\AcademicLevel;
use App\Models\AuditLog;
use App\Models\Faculty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * A hierarchy record has to be traceable from the moment it exists, not only after someone
 * corrects it, so every create entry point leaves the same trail the correction path already did.
 */
final class StructureHierarchyWriteTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_structure_desk_records_who_created_a_faculty(): void
    {
        $officer = $this->academicUser();

        $this->post(route('admin.structure.store', 'faculties'), [
            'code' => 'FAC-NEW',
            'name' => 'Faculty of new studies',
        ])->assertRedirect(route('admin.structure'));

        $faculty = Faculty::whereCode('FAC-NEW')->sole();
        $entry = AuditLog::where('subject_key', 'faculties:'.$faculty->id)->sole();
        $this->assertSame(OrganisationAuditAction::Created->value, $entry->action);
        $this->assertSame($officer->id, $entry->actor_id);
        $this->assertSame([], $entry->details['before']);
        $this->assertSame('FAC-NEW', $entry->details['after']['code']);
        $this->assertSame('Faculty of new studies', $entry->details['after']['name']);
        $this->assertCount(2, $entry->details['after']);
    }

    public function test_the_academic_workspace_audits_a_create_under_the_table_it_written(): void
    {
        $officer = $this->academicUser();

        $this->post(route('academics.organisation.store', 'levels'), ['label' => '400'])->assertRedirect();

        $entry = AuditLog::where('subject_key', 'academic_levels:'.AcademicLevel::whereLabel('400')->value('id'))->sole();
        $this->assertSame($officer->id, $entry->actor_id);
        $this->assertSame(OrganisationAuditAction::Created->value, $entry->action);
    }

    public function test_a_rejected_create_leaves_no_record_and_no_trail(): void
    {
        $this->academicUser();
        Faculty::forceCreate(['code' => 'FAC-TAKEN', 'name' => 'Existing faculty']);

        $this->post(route('admin.structure.store', 'faculties'), [
            'code' => 'FAC-TAKEN',
            'name' => 'Faculty of new studies',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, Faculty::count());
        $this->assertSame(0, AuditLog::where('action', OrganisationAuditAction::Created->value)->count());
    }
}
