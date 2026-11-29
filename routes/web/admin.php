<?php

use App\Enums\ReferenceKind;
use App\Enums\StructureRegisterKind;
use App\Http\Controllers\Admin\AcademicCoreController;
use App\Http\Controllers\Admin\AcademicCourseRevisionController;
use App\Http\Controllers\Admin\AccountDirectoryController;
use App\Http\Controllers\Admin\AccountGrantReferenceController;
use App\Http\Controllers\Admin\AccountGrantsController;
use App\Http\Controllers\Admin\AssignmentDeskController;
use App\Http\Controllers\Admin\AttendanceDeskController;
use App\Http\Controllers\Admin\CalendarDeskController;
use App\Http\Controllers\Admin\CbtDeskController;
use App\Http\Controllers\Admin\ClassroomDeskController;
use App\Http\Controllers\Admin\ClassroomOfferingOptions;
use App\Http\Controllers\Admin\CommunicationDeskController;
use App\Http\Controllers\Admin\ContentDeskController;
use App\Http\Controllers\Admin\CourseDeskController;
use App\Http\Controllers\Admin\CurriculumAdoptionController;
use App\Http\Controllers\Admin\CurriculumDeskController;
use App\Http\Controllers\Admin\DeliveryDeskController;
use App\Http\Controllers\Admin\DeliveryLinksController;
use App\Http\Controllers\Admin\DeskRedirectController;
use App\Http\Controllers\Admin\GradebookDeskController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PathwayCurriculumController;
use App\Http\Controllers\Admin\PlacementDeskController;
use App\Http\Controllers\Admin\QualityController;
use App\Http\Controllers\Admin\StructureController;
use App\Http\Controllers\Admin\StructureImportController;
use App\Http\Controllers\Admin\StructureRegisterController;
use App\Http\Controllers\Admin\StructureRegisterImportController;
use App\Http\Middleware\BindAcademicDeskRecords;
use App\Models\User;
use App\Services\Academics\HierarchyChanges;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/placements')->name('admin.placements.')
    ->withoutMiddleware(SubstituteBindings::class)
    ->middleware(['auth', 'can:review-placements', 'cache.headers:private;no_store', BindAcademicDeskRecords::class])
    ->controller(PlacementDeskController::class)->group(function (): void {
        Route::get('/{update?}', 'index')->whereUuid('update')->middleware('inertia.encrypt')->name('index');
        Route::get('/csv/template', 'template')->name('template');
        Route::get('/csv/references', 'references')->name('references');
        Route::post('/csv', 'upload')->middleware('throttle:10,1')->name('upload');
        Route::post('/{update}/approve', 'approve')->whereUuid('update')->name('approve');
        Route::post('/{update}/enrolment', 'link')->whereUuid('update')->name('link');
    });

Route::prefix('admin/delivery-links')->name('admin.delivery-links.')
    ->withoutMiddleware(SubstituteBindings::class)
    ->middleware(['auth', 'can:manage-delivery-links', 'cache.headers:private;no_store', BindAcademicDeskRecords::class])
    ->controller(DeliveryLinksController::class)->group(function (): void {
        Route::get('/{offering?}', 'index')->whereUuid('offering')->middleware('inertia.encrypt')->name('index');
        Route::post('/{offering}', 'store')->whereUuid('offering')->name('store');
    });

Route::middleware(['auth', 'admin'])->group(function (): void {
    Route::get('admin/people', [AccountDirectoryController::class, 'index'])
        ->can('viewAny', User::class)
        ->middleware('cache.headers:private;no_store')
        ->name('accounts.index');

    Route::prefix('admin')->group(function (): void {
        Route::get('overview', OverviewController::class)
            ->middleware(['can:view-admin-overview', 'cache.headers:private;no_store'])
            ->name('admin.overview');
        Route::get('qa', QualityController::class)
            ->middleware('can:view-quality-assurance')
            ->name('quality.index');

        Route::middleware('cache.headers:private;no_store')->group(function (): void {
            Route::get('curriculum', CurriculumDeskController::class)->middleware('can:view-academic-core')->name('admin.curriculum');
            Route::prefix('delivery')
                ->name('admin.delivery')
                ->controller(DeliveryDeskController::class)
                ->middleware('can:manage-delivery-links')
                ->group(function (): void {
                    Route::get('/', 'index')->name('');
                    Route::get('offerings', 'offerings')->middleware('throttle:60,1')->name('.offerings');
                    Route::post('{offering}/unpublish', 'unpublish')->whereUuid('offering')->middleware('throttle:30,1')->name('.unpublish');
                });
            Route::prefix('content')
                ->name('admin.content')
                ->controller(ContentDeskController::class)
                ->middleware('can:view-admin-content')
                ->group(function (): void {
                    Route::get('/', 'index')->name('');
                    Route::get('offerings', 'offerings')->middleware('throttle:60,1')->name('.offerings');
                    Route::get('{offering}/lessons', 'lessons')->whereUuid('offering')->middleware('throttle:60,1')->name('.lessons');
                    Route::get('resource/{material}', 'resource')->whereUuid('material')->middleware('throttle:60,1')->name('.resources.show');
                    Route::get('{offering}/{version}/download', 'download')
                        ->whereUuid(['offering', 'version'])
                        ->middleware('throttle:60,1')
                        ->name('.files.download');
                    Route::post('{offering}/lessons/{lesson?}', 'saveLesson')
                        ->whereUuid(['offering', 'lesson'])
                        ->middleware('throttle:30,1')
                        ->name('.lessons.save');
                    Route::post('{offering}/{lesson}/materials/{material?}', 'storeMaterial')
                        ->whereUuid(['offering', 'lesson', 'material'])
                        ->middleware('throttle:30,1')
                        ->name('.materials.store');
                    Route::patch('{offering}/materials/{material}/access', 'updateAccess')
                        ->whereUuid(['offering', 'material'])
                        ->middleware('throttle:30,1')
                        ->name('.materials.update');
                });
            Route::get('course', [CourseDeskController::class, 'index'])->middleware('can:view-admin-content')->name('admin.course');
            Route::get('course/courses', [CourseDeskController::class, 'courses'])
                ->middleware(['can:view-admin-content', 'throttle:60,1'])->name('admin.course.courses');
            Route::prefix('classroom')
                ->name('admin.classroom')
                ->controller(ClassroomDeskController::class)
                ->middleware('can:manage-delivery-links')
                ->group(function (): void {
                    Route::get('/', 'index')->name('');
                    Route::get('offerings', ClassroomOfferingOptions::class)->middleware('throttle:60,1')->name('.offerings');
                    Route::post('/{session?}', 'store')->whereUuid('session')->middleware('throttle:30,1')->name('.store');
                });
            Route::prefix('communication')
                ->name('admin.communication')
                ->controller(CommunicationDeskController::class)
                ->middleware('can:view-admin-communication')
                ->group(function (): void {
                    Route::get('/', 'index')->name('');
                    Route::post('announcements', 'store')->middleware('throttle:20,1')->name('.store');
                });
            Route::get('calendar', CalendarDeskController::class)
                ->middleware('can:view-admin-calendar')
                ->name('admin.calendar');
            Route::controller(DeskRedirectController::class)->group(function (): void {
                Route::get('reports', 'reports')->name('admin.reports');
                Route::get('administration', 'administration')->name('admin.administration');
                Route::get('settings/notifications', 'notifications')->name('admin.settings.notifications');
            });
        });

        Route::prefix('structure')
            ->name('admin.structure')
            ->controller(StructureController::class)
            ->middleware(['can:manage-academic-structure', 'cache.headers:private;no_store'])
            ->group(function (): void {
                Route::get('/', 'index')->name('');
                Route::post('records/{kind}', 'store')
                    ->whereIn('kind', HierarchyChanges::KINDS)
                    ->name('.store');
                Route::patch('records/{kind}/{record}', 'update')
                    ->whereIn('kind', HierarchyChanges::KINDS)
                    ->whereUuid('record')
                    ->name('.update');
            });
        Route::prefix('structure/register')
            ->name('admin.structure.register.')
            ->controller(StructureRegisterController::class)
            ->middleware(['can:manage-academic-structure', 'cache.headers:private;no_store'])
            ->group(function (): void {
                Route::post('{kind}', 'store')
                    ->whereIn('kind', StructureRegisterKind::cases())
                    ->name('store');
                Route::patch('{kind}/{record}', 'update')
                    ->whereIn('kind', [StructureRegisterKind::Programme, StructureRegisterKind::Level, StructureRegisterKind::Specialization])
                    ->whereUuid('record')
                    ->name('update');
            });
        Route::prefix('structure/import')
            ->name('admin.structure.import.')
            ->controller(StructureImportController::class)
            ->middleware(['can:manage-academic-structure', 'throttle:30,1', 'cache.headers:private;no_store'])
            ->group(function (): void {
                Route::get('template', 'template')->name('template');
                Route::post('columns', 'columns')->name('columns');
                Route::post('preview', 'preview')->name('preview');
                Route::post('/', 'store')->name('store');
            });
        Route::prefix('structure/register/import')
            ->name('admin.structure.register.import.')
            ->controller(StructureRegisterImportController::class)
            ->middleware(['can:manage-academic-structure', 'throttle:30,1', 'cache.headers:private;no_store'])
            ->group(function (): void {
                Route::get('template', 'template')->name('template');
                Route::post('columns', 'columns')->name('columns');
                Route::post('preview', 'preview')->name('preview');
                Route::post('/', 'store')->name('store');
            });
    });

    Route::prefix('admin/academic-core')->name('admin.academic-core')
        ->middleware(['can:view-academic-core', 'cache.headers:private;no_store'])->group(function (): void {
            Route::get('/', [AcademicCoreController::class, 'index'])->name('');
            Route::controller(AcademicCourseRevisionController::class)->group(function (): void {
                Route::middleware('can:edit-academic-core')->group(function (): void {
                    Route::post('courses', 'storeCourse')->name('.courses.store');
                    Route::post('courses/{course}/revisions', 'store')->whereUuid('course')->name('.revisions.store');
                    Route::patch('revisions/{revision}', 'update')->whereUuid('revision')->name('.revisions.update');
                    Route::post('revisions/{revision}/review', 'review')->whereUuid('revision')->name('.revisions.review');
                });
                Route::post('revisions/{revision}/approve', 'approve')->whereUuid('revision')
                    ->middleware('can:approve-academic-core')->name('.revisions.approve');
            });
            Route::prefix('curricula')->name('.curricula.')->controller(PathwayCurriculumController::class)
                ->group(function (): void {
                    Route::middleware('can:edit-academic-core')->group(function (): void {
                        Route::post('/', 'store')->name('store');
                        Route::prefix('{curriculum}')->where(['curriculum' => '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}'])->group(function (): void {
                            Route::post('assignments', 'assignment')->name('assignment');
                            Route::patch('assignments/{entry}', 'updateAssignment')->whereUuid('entry')->name('assignments.update');
                            Route::post('choices', 'choice')->name('choice');
                            Route::post('prerequisites', 'prerequisite')->name('prerequisite');
                            Route::post('course-outcomes', 'courseOutcome')->name('course-outcome');
                            Route::post('programme-outcomes', 'programmeOutcome')->name('programme-outcome');
                            Route::post('outcome-mappings', 'mapping')->name('mapping');
                            Route::post('review', 'review')->name('review');
                            Route::post('fork', 'fork')->name('fork');
                        });
                    });
                    Route::post('{curriculum}/approve', 'approve')->whereUuid('curriculum')
                        ->middleware('can:approve-academic-core')->name('approve');
                });
            Route::controller(CurriculumAdoptionController::class)->group(function (): void {
                Route::post('cohorts', 'cohort')->middleware('can:edit-academic-core')->name('.cohorts.store');
                Route::post('adoptions', 'store')->middleware('can:approve-academic-core')->name('.adoptions.store');
            });
        });

    Route::prefix('accounts')
        ->name('accounts.')
        ->group(function (): void {
            Route::get('/', fn (Request $request) => redirect()->route('accounts.index', $request->query()))
                ->middleware('cache.headers:private;no_store')
                ->name('redirect');

            Route::controller(AccountDirectoryController::class)
                ->group(function (): void {
                    Route::post('/', 'store')
                        ->can('create', User::class)
                        ->middleware('throttle:20,1')
                        ->name('store');
                    Route::patch('{account}', 'update')
                        ->whereUuid('account')
                        ->can('updateStatus', User::class)
                        ->name('status');
                });

            Route::prefix('{account}/access')
                ->controller(AccountGrantsController::class)
                ->group(function (): void {
                    Route::get('/', 'show')
                        ->whereUuid('account')
                        ->can('viewAccess', User::class)
                        ->name('access');
                    Route::post('/', 'store')
                        ->whereUuid('account')
                        ->can('manageGrants', 'account')
                        ->name('access.grant');
                    Route::get('references/{kind}', AccountGrantReferenceController::class)
                        ->whereUuid('account')
                        ->whereIn('kind', ReferenceKind::cases())
                        ->can('manageGrants', 'account')
                        ->middleware('throttle:60,1')
                        ->name('access.references');
                    Route::delete('{grant}', 'destroy')
                        ->whereUuid(['account', 'grant'])
                        ->can('manageGrants', 'account')
                        ->name('access.revoke');
                });
        });
});

Route::prefix('admin')->middleware(['auth', 'cache.headers:private;no_store'])->group(function (): void {
    Route::prefix('attendance')
        ->name('admin.attendance')
        ->controller(AttendanceDeskController::class)
        ->middleware('can:view-admin-assessments')
        ->group(function (): void {
            Route::get('/', 'index')->name('');
            Route::get('{session}/register', 'register')->whereUuid('session')->name('.register');
            Route::post('{session}/register', 'store')
                ->whereUuid('session')
                ->middleware('throttle:30,1')
                ->name('.store');
            Route::post('{session}/code', 'rotateCode')
                ->whereUuid('session')
                ->middleware('throttle:30,1')
                ->name('.code');
        });
    Route::prefix('assignments')
        ->name('admin.assignments')
        ->controller(AssignmentDeskController::class)
        ->middleware('can:view-admin-assessments')
        ->group(function (): void {
            Route::get('/', 'index')->name('');
            Route::get('items', 'items')->middleware('throttle:60,1')->name('.items');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('.store');
            Route::put('{assignment}', 'update')->whereUuid('assignment')->middleware('throttle:30,1')->name('.update');
            Route::post('versions/{version}/mark', 'mark')
                ->whereUuid('version')
                ->middleware('throttle:60,1')
                ->name('.mark');
        });
    Route::prefix('cbt')
        ->name('admin.cbt')
        ->controller(CbtDeskController::class)
        ->middleware('can:view-admin-assessments')
        ->group(function (): void {
            Route::get('/', 'index')->name('');
            Route::get('courses', 'courses')->middleware('throttle:60,1')->name('.courses');
            Route::get('items', 'items')->middleware('throttle:60,1')->name('.items');
            Route::get('blueprint', 'blueprint')->middleware('throttle:60,1')->name('.blueprint');
            Route::get('banks/{bank}', 'bank')->whereUuid('bank')->middleware('throttle:60,1')->name('.banks.show');
            Route::get('examinations/{examination}', 'examination')
                ->whereUuid('examination')
                ->middleware('throttle:60,1')
                ->name('.examinations.show');
            Route::post('questions', 'storeQuestion')->middleware('throttle:30,1')->name('.questions.store');
            Route::put('questions/{question}', 'updateQuestion')
                ->whereUuid('question')
                ->middleware('throttle:30,1')
                ->name('.questions.update');
            Route::post('examinations', 'storeExamination')->middleware('throttle:30,1')->name('.examinations.store');
        });
    Route::prefix('gradebook')
        ->name('admin.gradebook')
        ->controller(GradebookDeskController::class)
        ->middleware('can:view-admin-assessments')
        ->group(function (): void {
            Route::get('/', 'index')->name('');
            Route::get('offerings', 'offerings')->middleware('throttle:60,1')->name('.offerings');
        });
});
