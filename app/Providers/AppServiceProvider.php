<?php

namespace App\Providers;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Branding;
use App\Services\EmployeeRequests;
use App\Services\ReportPages;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Branding::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::addNamespace('hris', base_path('Modules/Hris/resources/views'));
        View::addNamespace('asset', base_path('Modules/Asset/resources/views'));
        View::addNamespace('report', base_path('Modules/Report/resources/views'));
        Paginator::defaultView('components.pagination');

        Gate::define('report.access', fn (User $user) => $user->hasAnyPermission(ReportPages::PERMISSIONS));
        Gate::define('hris.settings.delete', fn (User $user) => $user->hasRole('Super Admin'));
        Gate::define('superuser', fn (User $user) => $user->hasRole('Super Admin'));
        View::share('brand', $this->app->make(Branding::class));
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User ? app(ActivityLogger::class)->account('login', $event->user, request(), note: $event->remember ? 'Ingat saya aktif' : null) : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User ? app(ActivityLogger::class)->account('logout', $event->user, request()) : null);
        Event::listen(Failed::class, fn (Failed $event) => app(ActivityLogger::class)->account('login_failed', $event->user instanceof User ? $event->user : null, request(), $event->credentials['username'] ?? null, 'Password salah atau akun tidak ada'));

        View::composer('components.layouts.app', function ($view) {
            $user = auth()->user();
            $reviews = $user && ($user->can('hris.attendance.manage') || $user->can('hris.team.view'));
            $view->with('pendingCorrections', $reviews ? AttendanceCorrection::reviewableBy($user)->where('status', 'pending')->count() : 0)
                ->with('pendingApprovals', $user ? app(EmployeeRequests::class)->pendingFor($user)->count() : 0)
                ->with('assetRequestsWaiting', $user?->can('asset.view') ? DB::table('asset_requests')->whereIn('status', ['pending', 'approved'])->count() : 0)
                ->with('employeesWithoutSite', $user?->can('hris.settings.manage') ? Employee::withoutSite()->count() : 0)
                ->with('employeesWithoutShift', $user?->can('hris.settings.manage') ? Employee::withoutShift()->count() : 0);
        });
    }
}
