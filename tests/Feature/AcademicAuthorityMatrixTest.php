<?php

namespace Tests\Feature;

use App\Enums\PermissionCode;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Offering;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use App\Services\Authority\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Track B / LMS-01-03 — the role and action matrix, kept as an executable record rather than a page.
 *
 * `AcademicAuthorityTest` pins the rail for the roles the hand-off named. This walks the whole catalogue:
 * every `RoleCode` against every door the academic register guards, so an out-of-scope combination is refused
 * at the door instead of merely being unlinked. Each cell comes from `RoleCatalogue::permissions()` — the one
 * statement of who holds what — so the test fails when a gate, the `admin` middleware or a desk drifts away
 * from it, in either direction. Roles whose own scope is narrower than the institution (dean, head of
 * department, lecturer) hold `roster.read` for one named faculty, department or offering, which
 * `ScopedAuthority::institutionAllows` cannot see, so every institutional door stays shut for them too.
 *
 * See `test_the_rail_withholds_every_door_the_role_cannot_open` for the matching navigation half: an action a
 * role may not perform must be absent from its rail, and a row the rail does publish must not answer 403.
 */
final class AcademicAuthorityMatrixTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** @var list<RoleCode> The accounts `EnsureAdminAccess` lets into the admin workspace. */
    private const WORKSPACE = [RoleCode::SuperAdmin, RoleCode::InstitutionalAdmin, RoleCode::IctAdmin, RoleCode::QualityAssuranceOfficer];

    public static function roles(): array
    {
        return array_map(fn (RoleCode $role): array => [$role], RoleCode::cases());
    }

    #[Test]
    #[DataProvider('roles')]
    public function every_role_is_refused_every_door_its_permissions_do_not_admit(RoleCode $role): void
    {
        $this->signIn($role);
        $held = array_map(fn (PermissionCode $code): string => $code->value, RoleCatalogue::permissions($role));
        $records = $this->records();

        foreach (self::doors() as $door) {
            $admitted = $role->scope() === ScopeType::Institution
                && array_intersect($held, $door['admits']) !== []
                && (! $door['workspace'] || in_array($role, self::WORKSPACE, true));
            $url = strtr($door['url'], $records);
            $payload = array_map(fn (string $value): string => strtr($value, $records), $door['payload']);
            $response = match ($door['method']) {
                'GET' => $this->get($url),
                'PATCH' => $this->patch($url, $payload),
                'DELETE' => $this->delete($url),
                default => $this->post($url, $payload),
            };

            $this->assertSame(
                $admitted ? $door['open'] : 403,
                $response->getStatusCode(),
                $role->value.' on '.$door['method'].' '.$door['url'],
            );
        }
    }

    #[Test]
    #[DataProvider('roles')]
    public function the_rail_withholds_every_door_the_role_cannot_open(RoleCode $role): void
    {
        $this->signIn($role);
        $links = collect($this->get('/dashboard')->assertOk()->viewData('page')['props']['academicLinks'])
            ->reject(fn (array $link): bool => array_key_exists('picker', $link));

        $this->assertNotEmpty($links->all(), $role->value.' is shown at least its own landing row.');

        foreach ($links as $link) {
            $this->assertNotSame(
                403,
                $this->get($link['href'])->getStatusCode(),
                $role->value.' was linked to '.$link['href'].' but cannot open it.',
            );
        }
    }

    /**
     * A door, the permissions that admit it, and the status an authorised actor is handed. `workspace` marks
     * the desks `EnsureAdminAccess` reserves for the four administrator accounts on top of their permission.
     *
     * @return list<array{method: string, url: string, admits: list<string>, open: int, workspace: bool, payload: array<string, string>}>
     */
    private static function doors(): array
    {
        $structure = [PermissionCode::AcademicsManage->value];
        $curriculum = [PermissionCode::CurriculumEdit->value, PermissionCode::CurriculumApprove->value, PermissionCode::ComplianceRead->value];
        $edit = [PermissionCode::CurriculumEdit->value];
        $map = [PermissionCode::ComplianceRead->value, PermissionCode::CurriculumApprove->value];
        $delivery = [PermissionCode::OfferingsManage->value];
        $oversight = [PermissionCode::RosterRead->value, PermissionCode::OperationsManage->value];

        return [
            self::door('GET', '/admin/structure', $structure),
            self::door('GET', '/admin/people', [PermissionCode::AccountsManage->value]),
            self::door('GET', '/admin/curriculum', $curriculum),
            self::door('GET', '/admin/courses', $curriculum),
            self::door('GET', '/academics/curriculum', $curriculum),
            self::door('GET', '/admin/uploads', array_merge($delivery, [PermissionCode::CurriculumEdit->value])),
            self::door('GET', '/admin/qa', [PermissionCode::ComplianceRead->value]),
            self::door('GET', '/admin/calendar', $oversight),
            self::door('GET', '/security/login-events', [PermissionCode::LoginEventsRead->value]),
            self::door('GET', '/admin/assignments', [PermissionCode::ExaminationsManage->value], workspace: false),
            self::door('GET', '/admin/delivery-links', $delivery, workspace: false),
            self::door('GET', '/academics/delivery', $delivery, workspace: false),
            self::door('GET', '/admin/placements', [PermissionCode::PlacementApprove->value], workspace: false),
            self::door('POST', '/academics/organisation/levels', $structure, open: 302, payload: ['label' => 'Matrix'], workspace: false),
            self::door('POST', '/academics/curriculum/{version}/approve', [PermissionCode::CurriculumApprove->value], open: 302, payload: ['status' => 'reviewed'], workspace: false),
            // The entry doors refuse on the record as well as the gate, so any status they answer proves only
            // that the actor got past `can:edit-academic-core`; `CurriculumEditorGuardTest` pins the refusals.
            self::door('POST', '/academics/curriculum/{version}/entries', $edit, open: 302, payload: ['title' => 'Matrix'], workspace: false),
            self::door('PATCH', '/academics/curriculum/{version}/entries/{entry}', $edit, open: 302, payload: ['title' => 'Matrix'], workspace: false),
            self::door('POST', '/academics/curriculum/{version}/entries/{entry}/prerequisites', $edit, open: 302, workspace: false),
            self::door('POST', '/academics/curriculum/{version}/fork', $edit, open: 302, workspace: false),
            // The statement doors answer behind the same gate as the entry doors and are refused by the same
            // version rule; `{target}` is this version's programme outcome and `{learned}` its course outcome.
            self::door('POST', '/academics/curriculum/{version}/programme-outcomes', $edit, open: 302, payload: ['statement' => 'Matrix promise.'], workspace: false),
            self::door('PATCH', '/academics/curriculum/{version}/programme-outcomes/{target}', $edit, open: 302, payload: ['statement' => 'Matrix promise.'], workspace: false),
            self::door('POST', '/academics/curriculum/{version}/entries/{entry}/course-outcomes', $edit, open: 302, payload: ['statement' => 'Matrix outcome.'], workspace: false),
            self::door('PATCH', '/academics/curriculum/{version}/course-outcomes/{learned}', $edit, open: 302, payload: ['statement' => 'Matrix outcome.'], workspace: false),
            // Likewise for the coverage map: `OutcomeMappingGuardTest` and `OutcomeMappingWritesTest` pin what
            // these doors write, so the cell records only which roles clear `can:map-outcomes`.
            self::door('POST', '/academics/curriculum/{version}/outcome-mappings', $map, open: 302, payload: ['course_outcome_id' => '{learned}', 'programme_outcome_id' => '{target}'], workspace: false),
            self::door('PATCH', '/academics/curriculum/{version}/outcome-mappings/{mapping}', $map, open: 302, payload: ['course_outcome_id' => '{learned}', 'programme_outcome_id' => '{other}'], workspace: false),
            self::door('DELETE', '/academics/curriculum/{version}/outcome-mappings/{mapping}', $map, open: 302, workspace: false),
        ];
    }

    /**
     * The records the doors name, keyed by the placeholder each door spells. A role is handed its own version and
     * its own link because the write doors really write: a delete the plan editor must not make would otherwise
     * leave the next role staring at a 404.
     *
     * @return array<string, string>
     */
    private function records(): array
    {
        $version = Curriculum::factory()->create(['status' => 'reviewed']);
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => $entry->id,
            'statement' => 'Matrix course outcome.',
        ]);
        $target = ProgrammeOutcome::forceCreate(['curriculum_id' => $version->id, 'statement' => 'Matrix promise.']);
        $other = ProgrammeOutcome::forceCreate(['curriculum_id' => $version->id, 'statement' => 'Another promise.']);
        $mapping = OutcomeMapping::forceCreate(['course_outcome_id' => $learned->id, 'programme_outcome_id' => $target->id]);

        return [
            '{version}' => $version->id,
            '{entry}' => $entry->id,
            '{learned}' => $learned->id,
            '{target}' => $target->id,
            '{other}' => $other->id,
            '{mapping}' => $mapping->id,
        ];
    }

    /**
     * @param  list<string>  $admits
     * @param  array<string, string>  $payload
     * @return array{method: string, url: string, admits: list<string>, open: int, workspace: bool, payload: array<string, string>}
     */
    private static function door(
        string $method,
        string $url,
        array $admits,
        int $open = 200,
        array $payload = [],
        bool $workspace = true,
    ): array {
        return compact('method', 'url', 'admits', 'open', 'workspace', 'payload');
    }

    private function signIn(RoleCode $role): void
    {
        $department = Department::factory()->create();
        $scope = match ($role) {
            RoleCode::Dean => ScopeType::Faculty->key($department->faculty_id),
            RoleCode::HeadOfDepartment => ScopeType::Department->key($department->id),
            RoleCode::Lecturer => ScopeType::Offering->key(Offering::factory()->create()->id),
            default => ScopeType::Institution->key(),
        };
        $this->academicUser($role->value, $scope);
    }
}
