<?php

use App\Enums\ReferenceKind;
use App\Enums\StructureRegisterKind;
use App\Http\Controllers\Admin\AcademicCoreController;
use App\Http\Controllers\Admin\AccountDirectoryController;
use App\Http\Controllers\Admin\AccountGrantReferenceController;
use App\Http\Controllers\Admin\AccountGrantsController;
use App\Http\Controllers\Admin\AssignmentDeskController;
use App\Http\Controllers\Admin\AttendanceDeskController;
use App\Http\Controllers\Admin\AttendanceSessionOptions;
use App\Http\Controllers\Admin\CalendarDeskController;
use App\Http\Controllers\Admin\CbtDeskController;
use App\Http\Controllers\Admin\CbtLookupController;
use App\Http\Controllers\Admin\CbtSchedulingController;
use App\Http\Controllers\Admin\ClassroomDeskController;
use App\Http\Controllers\Admin\ClassroomOfferingOptions;
use App\Http\Controllers\Admin\ClassroomRecordingController;
use App\Http\Controllers\Admin\CommunicationDeskController;
use App\Http\Controllers\Admin\ContentDeskController;
use App\Http\Controllers\Admin\ContentUploadController;
use App\Http\Controllers\Admin\CourseCatalogueController;
use App\Http\Controllers\Admin\CourseDeskController;
use App\Http\Controllers\Admin\CourseOptions;
use App\Http\Controllers\Admin\CurriculumDecisionController;
use App\Http\Controllers\Admin\CurriculumDeskController;
use App\Http\Controllers\Admin\DeliveryDeskController;
use App\Http\Controllers\Admin\DeliveryLinksController;
use App\Http\Controllers\Admin\GradebookDeskController;
use App\Http\Controllers\Admin\GradeBoundaryScaleController;
use App\Http\Controllers\Admin\OfferingOptions;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PlacementDeskController;
use App\Http\Controllers\Admin\QualityController;
use App\Http\Controllers\Admin\StructureController;
use App\Http\Controllers\Admin\StructureImportController;
use App\Http\Controllers\Admin\StructureRegisterController;
use App\Http\Controllers\Admin\StructureRegisterImportController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\BindAcademicDeskRecords;
use App\Models\User;
use App\Services\Academics\HierarchyChanges;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/placements')->name('admin.placements.')->withoutMiddleware(SubstituteBindings::class)
    ->middleware(['auth', 'can:review-placements', 'cache.headers:private;no_store', BindAcademicDeskRecords::class])->controller(PlacementDeskController::class)->group(function (): void {
        Route::get('/{update?}', 'index')->whereUuid('update')->middleware('inertia.encrypt')->name('index');
        Route::get('/csv/template', 'template')->name('template');
        Route::get('/csv/references', 'references')->name('references');
        Route::post('/csv', 'upload')->middleware('throttle:10,1,admin.placement-upload')->name('upload');
        Route::post('/{update}/approve', 'approve')->whereUuid('update')->name('approve');
        Route::post('/{update}/enrolment', 'link')->whereUuid('update')->name('link');
    });

Route::prefix('admin/delivery-links')->name('admin.delivery-links.')->withoutMiddleware(SubstituteBindings::class)
    ->middleware(['auth', 'can:manage-delivery-links', 'cache.headers:private;no_store', BindAcademicDeskRecords::class])->controller(DeliveryLinksController::class)->group(function (): void {
        Route::get('/{offering?}', 'index')->whereUuid('offering')->middleware('inertia.encrypt')->name('index');
        Route::post('/{offering}', 'store')->whereUuid('offering')->name('store');
    });

Route::middleware(['auth', 'admin'])->group(function (): void {
    Route::get('admin/people', [AccountDirectoryController::class, 'index'])->can('viewAny', User::class)->middleware('cache.headers:private;no_store')->name('accounts.index');
    Route::get('admin/people/export', [AccountDirectoryController::class, 'export'])->can('viewAny', User::class)->middleware(['cache.headers:private;no_store', 'throttle:20,1,admin'])->name('accounts.export');

    Route::prefix('admin')->group(function (): void {
        Route::get('overview', OverviewController::class)->middleware(['can:view-admin-overview', 'cache.headers:private;no_store'])->name('admin.overview');
        Route::prefix('qa')->name('quality.')->controller(QualityController::class)->middleware(['can:view-quality-assurance', 'cache.headers:private;no_store'])->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('run', 'run')->middleware('throttle:10,1,admin.quality-run')->name('run');
            Route::get('report.csv', 'export')->middleware('throttle:20,1,admin')->name('export');
            Route::post('findings/{finding}/decision', 'decide')->whereUuid('finding')->middleware('throttle:20,1,admin')->name('finding.decide');
        });

        Route::middleware('cache.headers:private;no_store')->group(function (): void {
            Route::get('curriculum', CurriculumDeskController::class)->middleware('can:view-academic-core')->name('admin.curriculum');
            Route::get('courses', CourseCatalogueController::class)->middleware('can:view-academic-core')->name('admin.courses');
            Route::prefix('delivery')->name('admin.delivery')->controller(DeliveryDeskController::class)->middleware('can:manage-delivery-links')->group(function (): void {
                Route::get('/', 'index')->name('');
                Route::get('offerings', 'offerings')->middleware('throttle:60,1,admin')->name('.offerings');
                Route::get('export', 'export')->middleware('throttle:20,1,admin')->name('.export');
                Route::get('roster/template', 'template')->middleware('throttle:20,1,admin')->name('.roster.template');
                Route::post('{offering}/prepare', 'prepare')->whereUuid('offering')->middleware('throttle:30,1,admin')->name('.prepare');
                Route::post('{offering}/publish', 'publish')->whereUuid('offering')->middleware('throttle:30,1,admin')->name('.publish');
                Route::post('{offering}/unpublish', 'unpublish')->whereUuid('offering')->middleware('throttle:30,1,admin')->name('.unpublish');
                Route::post('{offering}/archive', 'archive')->whereUuid('offering')->middleware('throttle:30,1,admin')->name('.archive');
            });
            Route::prefix('content')->name('admin.content')->controller(ContentDeskController::class)->middleware('can:view-admin-content')->group(function (): void {
                Route::get('{offering}', 'index')->whereUuid('offering')->name('');
                Route::get('{offering}/report', 'report')->whereUuid('offering')->middleware('throttle:20,1,admin')->name('.report');
                Route::get('{offering}/lessons', 'lessons')->whereUuid('offering')->middleware('throttle:60,1,admin')->name('.lessons');
                Route::get('resource/{material}', 'resource')->whereUuid('material')->middleware('throttle:60,1,admin')->name('.resources.show');
                Route::get('{offering}/{version}/download', 'download')->whereUuid(['offering', 'version'])->middleware('throttle:60,1,admin')->name('.files.download');
                Route::post('{offering}/lessons/{lesson?}', 'saveLesson')->whereUuid(['offering', 'lesson'])->middleware('throttle:30,1,admin')->name('.lessons.save');
                Route::post('{offering}/{lesson}/materials/{material?}', 'storeMaterial')->whereUuid(['offering', 'lesson', 'material'])->middleware('throttle:30,1,admin')->name('.materials.store');
                Route::patch('{offering}/materials/{material}/access', 'updateAccess')->whereUuid(['offering', 'material'])->middleware('throttle:30,1,admin')->name('.materials.update');
                Route::controller(ContentUploadController::class)->group(function (): void {
                    Route::get('upload', 'show')->middleware('throttle:60,1,admin')->name('.upload');
                    Route::post('upload', 'save')->middleware('throttle:20,1,admin')->name('.upload.save');
                });
            });
            Route::get('uploads', [ContentUploadController::class, 'page'])->middleware('can:view-admin-content')->name('admin.uploads');
            Route::get('offerings', OfferingOptions::class)->middleware(['can:view-admin-content', 'throttle:60,1,admin'])->name('admin.offerings');
            Route::get('course/options', CourseOptions::class)->middleware(['can:view-admin-content', 'throttle:60,1,admin'])->name('admin.course.options');
            Route::get('course/{course}', [CourseDeskController::class, 'index'])->whereUuid('course')->middleware('can:view-admin-content')->name('admin.course');
            Route::prefix('classroom')->name('admin.classroom')->controller(ClassroomDeskController::class)->middleware('can:manage-delivery-links')->group(function (): void {
                Route::get('offerings', ClassroomOfferingOptions::class)->middleware('throttle:60,1,admin')->name('.offerings');
                Route::get('offerings/{offering}/recordings', [ClassroomRecordingController::class, 'index'])->whereUuid('offering')->middleware('throttle:60,1,admin')->name('.recordings');
                Route::get('{offering}', 'index')->whereUuid('offering')->name('');
                Route::post('{offering}/{session?}', 'store')->whereUuid(['offering', 'session'])->middleware('throttle:30,1,admin')->name('.store');
            });
            Route::prefix('communication')->name('admin.communication')->controller(CommunicationDeskController::class)->middleware('can:view-admin-communication')->group(function (): void {
                Route::get('/', 'index')->name('');
                Route::post('announcements', 'store')->middleware('throttle:20,1,admin')->name('.store');
            });
            Route::get('calendar', CalendarDeskController::class)->middleware('can:view-admin-calendar')->name('admin.calendar');
            Route::get('reports', [ReportController::class, 'page'])->name('admin.reports');
        });

        /** The structure and register import desks serve the same four CSV endpoints under a different prefix, name prefix and controller. */
        $importDesk = function (string $prefix, string $name, string $controller): void {
            Route::prefix($prefix)->name($name)->controller($controller)->middleware(['can:manage-academic-structure', 'throttle:30,1,admin', 'cache.headers:private;no_store'])->group(function (): void {
                Route::get('template', 'template')->name('template');
                Route::post('columns', 'columns')->name('columns');
                Route::post('preview', 'preview')->name('preview');
                Route::post('/', 'store')->name('store');
            });
        };
        Route::prefix('structure')->name('admin.structure')->controller(StructureController::class)->middleware(['can:manage-academic-structure', 'cache.headers:private;no_store'])->group(function (): void {
            Route::get('/', 'index')->name('');
            Route::post('records/{kind}', 'store')->whereIn('kind', HierarchyChanges::KINDS)->name('.store');
            Route::patch('records/{kind}/{record}', 'update')->whereIn('kind', HierarchyChanges::KINDS)->whereUuid('record')->name('.update');
        });
        Route::prefix('structure/register')->name('admin.structure.register.')->controller(StructureRegisterController::class)->middleware(['can:manage-academic-structure', 'cache.headers:private;no_store'])->group(function (): void {
            Route::post('{kind}', 'store')->whereIn('kind', StructureRegisterKind::cases())->name('store');
            Route::patch('{kind}/{record}', 'update')->whereIn('kind', [StructureRegisterKind::Programme, StructureRegisterKind::Level, StructureRegisterKind::Specialization])
                ->whereUuid('record')->name('update');
        });
        $importDesk('structure/import', 'admin.structure.import.', StructureImportController::class);
        $importDesk('structure/register/import', 'admin.structure.register.import.', StructureRegisterImportController::class);
    });

    Route::prefix('admin/academic-core')->name('admin.academic-core')->middleware(['can:view-academic-core', 'cache.headers:private;no_store'])->group(function (): void {
        Route::get('/', [AcademicCoreController::class, 'index'])->name('');
        Route::get('export', [AcademicCoreController::class, 'export'])->middleware('throttle:20,1,admin')->name('.export');
        Route::get('programmes', [AcademicCoreController::class, 'programmes'])->middleware('throttle:60,1,admin')->name('.programmes');
        Route::get('specialisations', [AcademicCoreController::class, 'specialisations'])->middleware('throttle:60,1,admin')->name('.specialisations');
        Route::post('curriculum/{version}/{action}', [CurriculumDecisionController::class, 'curriculum'])
            ->whereUuid('version')->whereIn('action', ['review', 'approve'])
            ->middleware('throttle:30,1,admin')->name('.curriculum.decision');
        Route::post('course-revisions/{revision}/{action}', [CurriculumDecisionController::class, 'revision'])
            ->whereUuid('revision')->whereIn('action', ['review', 'approve'])
            ->middleware('throttle:30,1,admin')->name('.revisions.decision');
    });

    Route::prefix('accounts')->name('accounts.')->middleware('throttle:20,1,admin.accounts')->group(function (): void {
        Route::controller(AccountDirectoryController::class)->group(function (): void {
            Route::post('/', 'invite')->can('create', User::class)->middleware('throttle:20,1,admin')->name('invite');
            Route::post('invitations/{invitation}/resend', 'resend')->whereUuid('invitation')->can('create', User::class)->name('invitations.resend');
            Route::patch('{account}', 'update')->whereUuid('account')->can('updateStatus', User::class)->name('status');
            Route::put('{account}', 'save')->whereUuid('account')->can('updateStatus', User::class)->name('record');
        });
        Route::get('references/{kind}', AccountGrantReferenceController::class)->whereIn('kind', ReferenceKind::cases())
            ->can('create', User::class)->middleware('throttle:60,1,admin')->name('references');
        Route::prefix('{account}/access')->controller(AccountGrantsController::class)->group(function (): void {
            Route::post('/', 'store')->whereUuid('account')->can('manageGrants', 'account')->name('access.grant');
            Route::get('references/{kind}', [AccountGrantReferenceController::class, 'forAccount'])->whereUuid('account')
                ->whereIn('kind', ReferenceKind::cases())->can('manageGrants', 'account')->middleware('throttle:60,1,admin')->name('access.references');
            Route::delete('{grant}', 'destroy')->whereUuid(['account', 'grant'])->can('manageGrants', 'account')->name('access.revoke');
        });
    });
});

Route::prefix('admin')->middleware(['auth', 'cache.headers:private;no_store', 'can:view-admin-assessments'])->group(function (): void {
    Route::prefix('attendance')->name('admin.attendance')->controller(AttendanceDeskController::class)->group(function (): void {
        Route::get('sessions', AttendanceSessionOptions::class)->middleware('throttle:60,1,admin')->name('.sessions');
        Route::get('{session}/register', 'register')->whereUuid('session')->name('.register');
        Route::get('{session}/register-data', 'data')->whereUuid('session')->middleware('throttle:60,1,admin')->name('.data');
        Route::post('{session}/register', 'store')->whereUuid('session')->middleware('throttle:30,1,admin')->name('.store');
    });
    Route::prefix('assignments')->name('admin.assignments')->controller(AssignmentDeskController::class)->group(function (): void {
        Route::get('/', 'index')->name('');
        Route::get('items', 'items')->middleware('throttle:60,1,admin')->name('.items');
        Route::post('items', 'storeItem')->middleware('throttle:30,1,admin')->name('.items.store');
        Route::get('options', 'options')->middleware('throttle:60,1,admin')->name('.options');
        Route::post('/', 'store')->middleware('throttle:30,1,admin')->name('.store');
        Route::put('{assignment}', 'update')->whereUuid('assignment')->middleware('throttle:30,1,admin')->name('.update');
        Route::post('versions/{version}/mark', 'mark')->whereUuid('version')->middleware('throttle:60,1,admin')->name('.mark');
    });
    Route::prefix('cbt')->name('admin.cbt')->controller(CbtDeskController::class)->group(function (): void {
        Route::get('/', 'index')->name('');
        Route::get('courses', 'courses')->middleware('throttle:60,1,admin')->name('.courses');
        Route::get('banks/{bank}', 'bank')->whereUuid('bank')->middleware('throttle:60,1,admin')->name('.banks.show');
        Route::get('examinations/{examination}', 'examination')->whereUuid('examination')->middleware('throttle:60,1,admin')->name('.examinations.show');
        Route::post('questions', 'storeQuestion')->middleware('throttle:30,1,admin')->name('.questions.store');
        Route::put('questions/{question}', 'updateQuestion')->whereUuid('question')->middleware('throttle:30,1,admin')->name('.questions.update');
        Route::post('figures', 'storeFigure')->middleware('throttle:30,1,admin')->name('.figures');
    });
    // The scheduling drawer's reads, in the order its choices depend on each other.
    Route::prefix('cbt')->name('admin.cbt')->controller(CbtLookupController::class)->group(function (): void {
        Route::get('offerings', 'offerings')->middleware('throttle:60,1,admin')->name('.offerings');
        Route::get('items', 'items')->middleware('throttle:60,1,admin')->name('.items');
        Route::get('banks', 'banks')->middleware('throttle:60,1,admin')->name('.banks');
        Route::get('paper', 'paper')->middleware('throttle:60,1,admin')->name('.paper');
    });
    Route::prefix('cbt')->name('admin.cbt')->controller(CbtSchedulingController::class)->group(function (): void {
        Route::get('blueprint', 'blueprint')->middleware('throttle:60,1,admin')->name('.blueprint');
        Route::post('banks/copy', 'copyBank')->middleware('throttle:10,1,admin.bank-copy')->name('.banks.copy');
        Route::post('examinations', 'storeExamination')->middleware('throttle:30,1,admin')->name('.examinations.store');
    });
    Route::prefix('gradebook')->name('admin.gradebook')->controller(GradebookDeskController::class)->group(function (): void {
        Route::get('/', 'index')->name('');
        Route::get('offerings', 'offerings')->middleware('throttle:60,1,admin')->name('.offerings');
        Route::post('publish', 'publish')->middleware('throttle:20,1,admin')->name('.publish');
    });
    Route::prefix('grade-boundaries')->name('admin.grade-boundaries')->controller(GradeBoundaryScaleController::class)->group(function (): void {
        Route::get('/', 'page')->name('');
        Route::put('/', 'save')->middleware('throttle:20,1,admin')->name('.save');
    });
});
