<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Enums\StaffAuditEvent;
use App\Http\Requests\StoreLecturerRequest;
use App\Models\AuditLog;
use App\Models\Lecturer;
use App\Models\TeachingAllocation;
use App\Services\Authority\ScopedAuthority;
use App\Services\Lookups\OfferingLabels;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LecturerDirectoryController extends Controller
{
    public function index(Request $request, ScopedAuthority $authority): Response
    {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::StaffManage), 403);
        $staff = Lecturer::join('departments', 'departments.id', '=', 'lecturers.department_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->orderBy('lecturers.staff_number')
            ->with([
                'allocations:id,lecturer_id,offering_id',
                'allocations.offering:id,external_offering_id,curriculum_course_id,semester_id,section',
                'allocations.offering.curriculumCourse.course:id,code',
                'allocations.offering.curriculumCourse:id,title,course_id',
                'allocations.offering.semester.session:id,label',
            ])
            ->simplePaginate(50, [
                'lecturers.id',
                'staff_number',
                'users.full_name',
                'departments.name as department',
            ]);

        return Inertia::render('Staff/Directory', [
            'staff' => $staff->getCollection()->map(
                fn (Lecturer $lecturer) => $lecturer->only('id', 'staff_number', 'full_name', 'department') + [
                    'offerings' => $lecturer->allocations
                        ->sortBy(fn (TeachingAllocation $allocation): string => (string) $allocation->offering?->external_offering_id)
                        ->map(fn (TeachingAllocation $allocation): array => [
                            'value' => (string) $allocation->offering?->external_offering_id,
                            'label' => OfferingLabels::label($allocation->offering),
                        ])
                        ->values(),
                ],
            ),
            'offering_options_href' => route('staff.offerings', absolute: false),
            'department_options_href' => route('staff.departments', absolute: false),
            'staff_options_href' => route('staff.lecturers', absolute: false),
            'previous' => $staff->previousPageUrl(),
            'next' => $staff->nextPageUrl(),
        ]);
    }

    public function store(StoreLecturerRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $staff = Lecturer::forceCreate(
                    $request->safe()->only('user_id', 'department_id', 'staff_number'),
                );
                AuditLog::forceCreate([
                    'subject_key' => AuditLog::subject($staff),
                    'action' => StaffAuditEvent::Registered->value,
                    'actor_id' => $request->user()->id,
                    'occurred_at' => now(),
                    'details' => [
                        'verified_account' => $staff->user_id,
                        'department' => $staff->department_id,
                    ],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'staff_number' => 'The account or staff number is already registered.',
            ]);
        }

        return to_route('staff.index');
    }

    public function transfer(Request $request, Lecturer $lecturer, ScopedAuthority $authority): RedirectResponse
    {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::StaffManage) && $lecturer->user_id !== $request->user()->id, 403);
        $department = $request->validate(['department_id' => 'required|uuid|exists:departments,id'])['department_id'];
        DB::transaction(function () use ($request, $lecturer, $department): void {
            $staff = Lecturer::lockForUpdate()->findOrFail($lecturer->id);
            $previous = $staff->department_id;
            if ($previous === $department) {
                return;
            }

            $staff->forceFill(['department_id' => $department])->save();
            AuditLog::forceCreate(['actor_id' => $request->user()->id, 'action' => StaffAuditEvent::Transferred->value,
                'subject_key' => AuditLog::subject($staff), 'occurred_at' => now(), 'details' => ['from' => $previous, 'to' => $department]]);
        });

        return back();
    }
}
