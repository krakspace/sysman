<?php

use App\Http\Controllers\DraftBackup\DraftBackupController;
use App\Http\Controllers\Role\RoleController;
use App\Http\Controllers\Role\RolePagePermissionController;
use App\Http\Controllers\Sop\SopApprovalSettingsController;
use App\Http\Controllers\Sop\SopCatalogController;
use App\Http\Controllers\Sop\SopMasterController;
use App\Http\Controllers\Sop\SopReviewController;
use App\Http\Controllers\Sop\SopSubmissionController;
use App\Http\Controllers\Sop\SopVersionController;
use App\Http\Controllers\User\AccountSessionController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\User\UserImpersonationController;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::view('/', 'login')->name('login');
Route::view('/masuk', 'login')->name('account.login');
Route::post('/masuk', [AccountSessionController::class, 'store'])->middleware('throttle:15,1')->name('account.login.store');
Route::get('/dashboard', [SopCatalogController::class, 'dashboard'])->name('dashboard');

Route::middleware('auth:web')->group(function () {
    Route::post('/keluar', [AccountSessionController::class, 'destroy'])->name('account.logout');
    Route::prefix('administrasi/pengguna')->name('admin.users.')->middleware(EnsureSuperAdmin::class)
        ->controller(UserController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{user}/edit', 'edit')->whereUuid('user')->name('edit');
            Route::patch('/{user}', 'update')->whereUuid('user')->name('update');
            Route::delete('/{user}', 'destroy')->whereUuid('user')->name('destroy');
        });
    Route::post('/administrasi/pengguna/{user}/masuk', [UserImpersonationController::class, 'store'])
        ->whereUuid('user')->middleware(EnsureSuperAdmin::class)->name('admin.impersonation.store');
    Route::middleware(EnsureSuperAdmin::class)->group(function () {
        Route::get('/administrasi/rute-persetujuan', [SopApprovalSettingsController::class, 'edit'])->name('administrasi.rute-persetujuan');
        Route::put('/administrasi/rute-persetujuan', [SopApprovalSettingsController::class, 'update'])->name('administrasi.rute-persetujuan.update');
        Route::get('/administrasi/matriks-izin', [RolePagePermissionController::class, 'index'])->name('admin.users.permissions.index');
        Route::put('/administrasi/matriks-izin/{role}', [RolePagePermissionController::class, 'update'])
            ->whereUuid('role')->name('admin.users.permissions.update');
        Route::get('/administrasi/peran', [RoleController::class, 'index'])->name('admin.roles.index');
        Route::post('/administrasi/peran', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::delete('/administrasi/peran/{role}', [RoleController::class, 'destroy'])
            ->whereUuid('role')->name('admin.roles.destroy');
    });
    Route::delete('/impersonasi', [UserImpersonationController::class, 'destroy'])->name('admin.impersonation.destroy');
});

$pageMiddleware = ['auth:web', EnsurePageAccess::class];
$documentVersion = '(?:[0-9]{1,19}|[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12})';

Route::middleware($pageMiddleware)->group(function () {
    Route::get('/pengelolaan/draf-sop', [SopSubmissionController::class, 'draft'])->name('pengelolaan.draf-sop');
    Route::get('/pengelolaan/dalam-pengajuan', [SopSubmissionController::class, 'index'])->name('pengelolaan.dalam-pengajuan');
    Route::get('/pengelolaan/perlu-revisi', fn () => redirect()->route('pengelolaan.dalam-pengajuan'))->name('pengelolaan.perlu-revisi');
    Route::get('/pustaka/sop-berlaku', [SopCatalogController::class, 'index'])->name(EnsurePageAccess::SOP_LIBRARY);
    Route::get('/pustaka/master-list', [SopMasterController::class, 'index'])->name('pustaka.master-list');
    Route::get('/pustaka/arsip-sop', fn () => redirect()->route(EnsurePageAccess::SOP_LIBRARY, [
        ...request()->only('q'), 'status' => 'tidak-berlaku',
    ]))->name(EnsurePageAccess::SOP_LIBRARY_ARCHIVE);
    Route::get('/pustaka/seluruh-sop-terbit', fn () => redirect()->route(EnsurePageAccess::SOP_LIBRARY, [
        ...request()->only('q'),
    ]))->name(EnsurePageAccess::SOP_LIBRARY_ALL);
});

Route::get('/pengelolaan/dalam-pengajuan/{version}/pratinjau', [SopSubmissionController::class, 'preview'])
    ->where('version', $documentVersion)->middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.dalam-pengajuan'])->name('sop.submissions.preview');

Route::post('/pengelolaan/dalam-pengajuan/{version}/keputusan', [SopSubmissionController::class, 'decideSimsop'])
    ->whereNumber('version')->middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.dalam-pengajuan'])->name('simsop.decide');

Route::get('/pengelolaan/dalam-pengajuan/{version}/detail', [SopReviewController::class, 'workspace'])
    ->where('version', $documentVersion)->middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.dalam-pengajuan'])->name('sop.submissions.workspace');

Route::post('/pengelolaan/dalam-pengajuan/{version}/tetapkan', [SopSubmissionController::class, 'establish'])
    ->whereUuid('version')->middleware(['auth:web', EnsurePageAccess::class.':'.EnsurePageAccess::SOP_ESTABLISH])
    ->name('sop.submissions.establish');

Route::post('/pustaka/detail/{version}/tindak-lanjut', [SopSubmissionController::class, 'lifecycle'])
    ->whereUuid('version')->middleware(['auth:web', EnsurePageAccess::class.':'.EnsurePageAccess::SOP_ESTABLISH])
    ->name('pustaka.lifecycle');
Route::post('/pustaka/detail/{version}/revisi', [SopSubmissionController::class, 'startSimsopRevision'])
    ->whereNumber('version')->middleware(['auth:web', EnsurePageAccess::class.':'.EnsurePageAccess::SOP_LIBRARY])
    ->name('simsop.revisions.start');

Route::post('/pengelolaan/pengajuan', [SopSubmissionController::class, 'store'])
    ->middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.draf-sop'])->name('sop.submissions.store');

Route::post('/pengelolaan/draf-sop/{draft}/ajukan', [SopSubmissionController::class, 'storeLegacy'])
    ->where('draft', '[A-Za-z0-9_-]{1,80}')
    ->middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.draf-sop'])
    ->name('pengelolaan.draf-sop.submit');

Route::middleware('auth:web')->group(function () use ($documentVersion) {
    Route::get('/pengelolaan/draf-sop/revisi/{version}', [SopVersionController::class, 'editRevision'])
        ->whereUuid('version')->name('sop.revisions.edit');
    Route::get('/pustaka/detail/{version}', [SopCatalogController::class, 'show'])->where('version', $documentVersion)
        ->middleware(EnsurePageAccess::class.':'.EnsurePageAccess::SOP_LIBRARY)->name('pustaka.detail');

    Route::prefix('pengelolaan/sop-versi')->name('sop.versions.')->controller(SopVersionController::class)->group(function () {
        Route::get('/draf', 'drafts')->name('drafts');
        Route::get('/arsip', 'archives')->name('archives');
        Route::get('/verifikasi-paraf/{token}', 'verifyApproval')->whereUuid('token')->name('verify-approval');
        Route::post('/', 'store')->name('store');
        Route::get('/{version}', 'show')->whereUuid('version')->name('show');
        Route::get('/{version}/tracking', 'tracking')->whereUuid('version')->name('tracking');
        Route::patch('/{version}', 'update')->whereUuid('version')->name('update');
        Route::post('/{version}/revisi', 'revise')->whereUuid('version')->name('revise');
        Route::post('/{version}/ajukan', 'submit')->whereUuid('version')->name('submit');
    });

    Route::prefix('pengelolaan/review')->name('sop.review.')->controller(SopReviewController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{version}', 'show')->whereUuid('version')->name('show');
        Route::post('/{version}/reviewer', 'assign')->whereUuid('version')->middleware(EnsureSuperAdmin::class)->name('assign');
        Route::post('/{version}', 'update')->whereUuid('version')->name('update');
    });

    Route::prefix('pustaka/master-list')->name('sop.master.')->middleware(EnsureSuperAdmin::class)
        ->controller(SopMasterController::class)->group(function () {
            Route::post('/', 'save')->name('store');
            Route::patch('/{entry}', 'save')->whereNumber('entry')->name('update');
            Route::delete('/{entry}', 'destroy')->whereNumber('entry')->name('destroy');
        });
});

Route::get('/verify/{uuid}', function (string $uuid) {
    $document = config('sop.documents')[$uuid] ?? null;
    abort_unless($document, 404);

    return view('pengelolaan.verifikasi', [
        'document' => $document,
        'uuid' => $uuid,
        'label' => 'Verifikasi Dokumen',
        'section' => 'Verifikasi Dokumen',
    ]);
})->whereUuid('uuid')->name('verifikasi.publik');

if (app()->environment('local', 'testing')) {
    Route::middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.draf-sop'])
        ->prefix('pengelolaan/simpanan-draf')->name('draft-backups.')->group(function () {
            Route::get('/', [DraftBackupController::class, 'index'])->name('index');
            Route::get('/{key}', [DraftBackupController::class, 'show'])->where('key', '[A-Za-z0-9_-]{1,80}')->name('show');
            Route::put('/{key}', [DraftBackupController::class, 'save'])->where('key', '[A-Za-z0-9_-]{1,80}')->name('save');
        });
}

$dedicatedRoutes = [
    'admin.users.index',
    'admin.users.permissions.index',
    'administrasi.rute-persetujuan',
    'pengelolaan.draf-sop',
    'pengelolaan.dalam-pengajuan',
    EnsurePageAccess::SOP_LIBRARY,
    'pustaka.master-list',
];

foreach (config('sidebar') as $section => $items) {
    foreach ($items as $label => $name) {
        if (in_array($name, $dedicatedRoutes, true)) {
            continue;
        }

        $view = match ($section) {
            'Verifikasi Dokumen' => 'pengelolaan.verifikasi',
            default => 'sidebar-page',
        };

        Route::view('/'.str_replace('.', '/', $name), $view, [
            'section' => $section,
            'label' => $label,
        ])->middleware($pageMiddleware)->name($name);
    }
}
