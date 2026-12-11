<?php

use App\Http\Controllers\Web\CrmAuthController;
use App\Http\Controllers\Web\CrmDashboardController;
use App\Http\Controllers\Web\CrmLiveController;
use App\Http\Controllers\Web\CrmStoreController;
use App\Http\Controllers\Web\CrmSystemController;
use App\Http\Controllers\Web\CrmTeamController;
use App\Http\Controllers\Web\CrmUserController;
use Illuminate\Support\Facades\Route;

Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('crm.dashboard');
    }

    return view('crm.login');
});

Route::get('/login', fn () => redirect()->route('crm.login'))->name('login');

Route::prefix('crm')->name('crm.')->group(function () {
    Route::get('login', [CrmAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [CrmAuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.submit');

    Route::post('logout', [CrmAuthController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');

    Route::middleware(['auth', 'role:spv|manager|admin|superadmin'])->group(function () {
        Route::get('/', [CrmDashboardController::class, 'index'])->name('dashboard');
        Route::get('live-version', [CrmLiveController::class, 'version'])->name('live-version');
        Route::get('stores', [CrmStoreController::class, 'index'])->name('stores.index');
        Route::middleware(['active', 'role:admin|superadmin'])->group(function () {
            Route::get('stores/catalog-sync/targets', [CrmStoreController::class, 'catalogSyncTargets'])->name('stores.catalog-sync.targets');
            Route::post('stores/catalog-sync', [CrmStoreController::class, 'syncCatalog'])->name('stores.catalog-sync');
        });
        Route::get('stores/{store}', [CrmStoreController::class, 'show'])->name('stores.show');
        Route::patch('stores/{store}', [CrmStoreController::class, 'update'])->name('stores.update');
        Route::get('reports/visits/export', [CrmDashboardController::class, 'exportVisits'])
            ->middleware('throttle:export')
            ->name('export.visits');
        Route::get('reports/sales-summary/export', [CrmDashboardController::class, 'exportSalesSummary'])
            ->middleware('throttle:export')
            ->name('export.sales-summary');
    });

    Route::middleware(['auth', 'active', 'role:admin|superadmin'])->group(function () {
        Route::get('users', [CrmUserController::class, 'index'])->name('users.index');
        Route::get('users/import-template', [CrmUserController::class, 'importTemplate'])->name('users.import-template');
        Route::post('users/import', [CrmUserController::class, 'import'])->name('users.import');
        Route::get('users/create', [CrmUserController::class, 'create'])->name('users.create');
        Route::post('users', [CrmUserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [CrmUserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [CrmUserController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/toggle-active', [CrmUserController::class, 'toggleActive'])->name('users.toggle-active');
        Route::delete('users/{user}', [CrmUserController::class, 'destroy'])->name('users.destroy');

        Route::get('branches', [CrmTeamController::class, 'index'])->name('branches.index');
        Route::get('branches/{team}/edit', [CrmTeamController::class, 'edit'])->name('branches.edit');
        Route::put('branches/{team}', [CrmTeamController::class, 'update'])->name('branches.update');

        Route::middleware('role:superadmin')->group(function () {
            Route::get('branches/import-template', [CrmTeamController::class, 'importTemplate'])->name('branches.import-template');
            Route::post('branches/import', [CrmTeamController::class, 'import'])->name('branches.import');
            Route::get('branches/create', [CrmTeamController::class, 'create'])->name('branches.create');
            Route::post('branches', [CrmTeamController::class, 'store'])->name('branches.store');
            Route::delete('branches/{team}', [CrmTeamController::class, 'destroy'])->name('branches.destroy');
        });
    });

    Route::middleware(['auth', 'role:superadmin'])->group(function () {
        Route::get('system', [CrmSystemController::class, 'index'])->name('system.index');
    });
});
