<?php

namespace App\Providers;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Services\Sop\SopQueries;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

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
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        ViewFacade::composer([
            'dashboard',
            'pengelolaan.dalam-pengajuan',
            'pengelolaan.detail-db',
            'pengelolaan.draf-sop',
            'pengelolaan.perlu-revisi',
            'pengelolaan.pustaka-db',
        ], static function (View $view): void {
            $view->with('organizationNames', SopQueries::organizationNames());
        });

        Gate::before(function (User $user): ?bool {
            $request = request();

            if ($request->hasSession() && $user->is($request->user('web')) && EnsureSuperAdmin::allows($request)) {
                return true;
            }

            return null;
        });
    }
}
