<?php

namespace App\Providers;

use App\Enums\PermissionCode;
use App\Models\User;
use App\Services\Academics\AcademicNavigation;
use App\Services\Academics\AcademicPeriod;
use App\Services\Academics\AdminNavigation;
use App\Services\Academics\PortalIdentity;
use App\Services\Authority\ScopedAuthority;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Operations\InstitutionBranding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(PortalIdentity $identity, WorkspaceLanding $landing, ScopedAuthority $authority): void
    {
        Schema::defaultStringLength(191);
        Gate::define('view-admin-overview', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::RosterRead));
        Gate::define('view-quality-assurance', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::ComplianceRead));
        Gate::define('manage-academic-structure', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::AcademicsManage));
        Gate::define('edit-academic-core', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::CurriculumEdit));
        Gate::define('approve-academic-core', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::CurriculumApprove));
        Gate::define('review-placements', fn (User $actor): bool => $authority->registrarAllows($actor));
        Gate::define('manage-delivery-links', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::OfferingsManage));
        Gate::define('view-academic-core', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::CurriculumEdit)
            || $authority->institutionAllows($actor, PermissionCode::CurriculumApprove)
            || $authority->institutionAllows($actor, PermissionCode::ComplianceRead));
        Gate::define('map-outcomes', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::ComplianceRead)
            || $authority->institutionAllows($actor, PermissionCode::CurriculumApprove));
        Gate::define('view-admin-content', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::CurriculumEdit)
            || $authority->institutionAllows($actor, PermissionCode::OfferingsManage));
        Gate::define('view-admin-assessments', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::ExaminationsManage));
        Gate::define('view-admin-communication', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::RosterRead)
            || $authority->institutionAllows($actor, PermissionCode::OperationsManage));
        Gate::define('view-admin-calendar', fn (User $actor): bool => $authority->institutionAllows($actor, PermissionCode::RosterRead)
            || $authority->institutionAllows($actor, PermissionCode::OperationsManage));
        Inertia::share('branding', Inertia::always(fn () => app(InstitutionBranding::class)->display()));
        View::composer('scorm-runtime.layout', fn ($view) => $view->with('branding', app(InstitutionBranding::class)->display()));
        View::composer('mail.*', fn ($view) => $view->with('emailBrand', app(InstitutionBranding::class)->emailIdentity()));
        Inertia::share('signedIn', Inertia::always(fn () => $identity->account(request()) !== null));
        Inertia::share('offlineOwner', Inertia::always(fn () => $identity->account(request())?->id));
        Inertia::share('portalIdentity', Inertia::always(fn () => $identity->display($identity->account(request()))));
        Inertia::share('workspaceHome', Inertia::always(fn () => route(
            $landing->routeName($identity->account(request())),
            absolute: false,
        )));
        Inertia::share('academicLinks', Inertia::always(fn () => app(AcademicNavigation::class)->forUser($identity->account(request()))));
        Inertia::share('adminNavigation', Inertia::always(function () use ($identity) {
            $user = $identity->account(request());

            return $user ? app(AdminNavigation::class)->forUser($user) : [];
        }));
        Inertia::share('academicPeriod', Inertia::always(fn () => app(AcademicPeriod::class)->current()));

        Model::preventLazyLoading();
    }
}
