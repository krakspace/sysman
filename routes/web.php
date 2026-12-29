<?php

use App\Http\Controllers\AdminActivityController;
use App\Http\Controllers\DraftBackup\DraftBackupController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrganizationTreeController;
use App\Http\Controllers\Role\RoleController;
use App\Http\Controllers\Role\RolePagePermissionController;
use App\Http\Controllers\Sop\SopApprovalSettingsController;
use App\Http\Controllers\Sop\SopCatalogController;
use App\Http\Controllers\Sop\SopMasterController;
use App\Http\Controllers\Sop\SopNumberingController;
use App\Http\Controllers\Sop\SopReviewController;
use App\Http\Controllers\Sop\SopSubmissionController;
use App\Http\Controllers\Sop\SopUploadController;
use App\Http\Controllers\Sop\SopVerificationController;
use App\Http\Controllers\Sop\SopVersionController;
use App\Http\Controllers\User\AccountSessionController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\User\UserImpersonationController;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\RetireLegacySopRoute;
use Illuminate\Support\Facades\Route;

Route::get('/', [AccountSessionController::class, 'create'])->name('login');
Route::get('/masuk', [AccountSessionController::class, 'create'])->name('account.login');
Route::get('/masuk/captcha', [AccountSessionController::class, 'refreshCaptcha'])->middleware('throttle:30,1,login-captcha')->name('account.login.captcha');
Route::post('/masuk', [AccountSessionController::class, 'store'])->middleware('throttle:15,1')->name('account.login.store');
Route::post('/locale', LocaleController::class)->name('locale.update');
Route::get('/dashboard', [SopCatalogController::class, 'dashboard'])->name('dashboard');

Route::middleware('auth:web')->group(function () {
    Route::post('/keluar', [AccountSessionController::class, 'destroy'])->name('account.logout');

    Route::prefix('administrasi')->middleware(EnsureSuperAdmin::class)->group(function () {
        Route::get('/aktivitas-admin', AdminActivityController::class)->name('administrasi.aktivitas-admin');
        Route::prefix('struktur-organisasi')->name('administrasi.struktur-organisasi')->controller(OrganizationTreeController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/data', 'data')->name('.data');
            Route::get('/{organizationId}/jabatan', 'positions')->whereNumber('organizationId')->name('.positions');
        });
        Route::prefix('pengguna')->name('admin.users.')->controller(UserController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{user}/edit', 'edit')->whereUuid('user')->name('edit');
            Route::patch('/{user}', 'update')->whereUuid('user')->name('update');
            Route::delete('/{user}', 'destroy')->whereUuid('user')->name('destroy');
        });
        Route::post('/pengguna/{user}/masuk', [UserImpersonationController::class, 'store'])
            ->whereUuid('user')->name('admin.impersonation.store');
        Route::middleware(RetireLegacySopRoute::class)->group(function () {
            Route::get('/rute-persetujuan', [SopApprovalSettingsController::class, 'edit'])->name('administrasi.rute-persetujuan');
            Route::put('/rute-persetujuan', [SopApprovalSettingsController::class, 'update'])->name('administrasi.rute-persetujuan.update');
        });
        Route::get('/matriks-izin', [RolePagePermissionController::class, 'index'])->name('admin.users.permissions.index');
        Route::put('/matriks-izin/{role}', [RolePagePermissionController::class, 'update'])
            ->whereUuid('role')->name('admin.users.permissions.update');
        Route::get('/peran', [RoleController::class, 'index'])->name('admin.roles.index');
        Route::post('/peran', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::patch('/peran/{role}', [RoleController::class, 'update'])
            ->whereUuid('role')->name('admin.roles.update');
        Route::delete('/peran/{role}', [RoleController::class, 'destroy'])
            ->whereUuid('role')->name('admin.roles.destroy');
    });

    Route::delete('/impersonasi', [UserImpersonationController::class, 'destroy'])->name('admin.impersonation.destroy');
});

Route::middleware('page-access')->group(function () {
    Route::get('/administrasi/aturan-penomoran', SopNumberingController::class)->name('administrasi.aturan-penomoran');
    Route::get('/pengelolaan/draf-sop', [SopSubmissionController::class, 'draft'])->name('pengelolaan.draf-sop');
    Route::get('/pengelolaan/dalam-pengajuan', [SopSubmissionController::class, 'index'])->name('pengelolaan.dalam-pengajuan');
    Route::get('/pengelolaan/perlu-revisi', fn () => redirect()->route('pengelolaan.dalam-pengajuan'))->name('pengelolaan.perlu-revisi');
    Route::get('/pustaka/master-list', fn () => to_route(EnsurePageAccess::SOP_LIBRARY, [
        ...request()->only('page', 'acuan', 'unlinked'), 'tab' => 'master-list',
    ]))->name(EnsurePageAccess::SOP_MASTER_LIST);
    Route::get('/verifikasi/cek-status-sop', SopVerificationController::class)->name('verifikasi.cek-status-sop');
    Route::get('/verifikasi/periksa-pdf', SopVerificationController::class)->name('verifikasi.periksa-pdf');
    Route::get('/pustaka/arsip-sop', fn () => redirect()->route(EnsurePageAccess::SOP_LIBRARY, [
        ...request()->only('q', 'organization'), 'status' => 'tidak-berlaku',
    ]))->name(EnsurePageAccess::SOP_LIBRARY_ARCHIVE);
    Route::get('/pustaka/seluruh-sop-terbit', fn () => redirect()->route(EnsurePageAccess::SOP_LIBRARY, [
        ...request()->only('q'),
    ]))->name(EnsurePageAccess::SOP_LIBRARY_ALL);
});

Route::middleware('auth:web')->group(function () {
    Route::get('/pustaka/sop-berlaku', [SopCatalogController::class, 'index'])->name(EnsurePageAccess::SOP_LIBRARY);

    Route::prefix('pengelolaan/unggah-sop')
        ->middleware(EnsurePageAccess::class.':pengelolaan.unggah-sop')
        ->controller(SopUploadController::class)->group(function (): void {
            Route::get('/', 'index')->name('pengelolaan.unggah-sop');
            Route::post('/', 'store')->name('pengelolaan.unggah-sop.store');
            Route::get('/{upload}/pratinjau', 'preview')->whereUuid('upload')->name('pengelolaan.unggah-sop.preview');
            Route::get('/{upload}/unduh', 'download')->whereUuid('upload')->name('pengelolaan.unggah-sop.download');
        });

    Route::prefix('pengelolaan/dalam-pengajuan/{version}')->group(function () {
        Route::middleware(EnsurePageAccess::class.':pengelolaan.dalam-pengajuan')->group(function () {
            Route::get('/pratinjau', [SopSubmissionController::class, 'preview'])
                ->where('version', config('sop.document_version_pattern'))->name('sop.submissions.preview');
            Route::post('/keputusan', [SopSubmissionController::class, 'decideSimsop'])
                ->whereNumber('version')->name('simsop.decide');
            Route::get('/detail', [SopReviewController::class, 'workspace'])
                ->where('version', config('sop.document_version_pattern'))->name('sop.submissions.workspace');
        });

        Route::post('/tetapkan', [SopSubmissionController::class, 'establish'])
            ->whereUuid('version')->middleware([EnsurePageAccess::class.':'.EnsurePageAccess::SOP_ESTABLISH, RetireLegacySopRoute::class])
            ->name('sop.submissions.establish');
    });

    Route::prefix('pengelolaan')->group(function () {
        Route::middleware(EnsurePageAccess::class.':pengelolaan.draf-sop')->group(function () {
            Route::get('/draf-sop/rute-otomatis', [SopSubmissionController::class, 'autoApprovalRoute'])->name('pengelolaan.draf-sop.auto-approval');
            Route::post('/pengajuan', [SopSubmissionController::class, 'store'])->name('sop.submissions.store');
            Route::post('/draf-sop/{draft}/ajukan', [SopSubmissionController::class, 'storeLegacy'])
                ->where('draft', '[A-Za-z0-9_-]{1,80}')->name('pengelolaan.draf-sop.submit');
        });

        Route::get('/draf-sop/revisi/{version}', [SopVersionController::class, 'editRevision'])
            ->whereUuid('version')->middleware(RetireLegacySopRoute::class)->name('sop.revisions.edit');
    });

    Route::prefix('pustaka/detail/{version}')->group(function () {
        Route::get('/', [SopCatalogController::class, 'show'])
            ->where('version', config('sop.document_version_pattern'))
            ->middleware(EnsurePageAccess::class.':'.EnsurePageAccess::SOP_LIBRARY)->name('pustaka.detail');

        Route::get('/proses', [SopCatalogController::class, 'processDetail'])
            ->where('version', config('sop.document_version_pattern'))
            ->middleware(EnsurePageAccess::class.':'.EnsurePageAccess::SOP_LIBRARY)->name('pustaka.detail.process');

        Route::post('/tindak-lanjut', [SopSubmissionController::class, 'lifecycle'])
            ->whereUuid('version')->middleware([EnsurePageAccess::class.':'.EnsurePageAccess::SOP_ESTABLISH, RetireLegacySopRoute::class])
            ->name('pustaka.lifecycle');

        Route::post('/revisi', [SopSubmissionController::class, 'startSimsopRevision'])
            ->whereNumber('version')->middleware(EnsurePageAccess::class.':'.EnsurePageAccess::SOP_LIBRARY)
            ->name('simsop.revisions.start');
    });

    Route::prefix('pengelolaan/sop-versi')->name('sop.versions.')->controller(SopVersionController::class)->group(function () {
        Route::get('/draf', 'drafts')->middleware(RetireLegacySopRoute::class.':pengelolaan.draf-sop')->name('drafts');
        Route::get('/arsip', 'archives')->middleware(RetireLegacySopRoute::class.':'.EnsurePageAccess::SOP_LIBRARY_ARCHIVE)->name('archives');
        Route::get('/verifikasi-paraf/{token}', 'verifyApproval')->whereUuid('token')->name('verify-approval');

        Route::middleware(RetireLegacySopRoute::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::get('/{version}', 'show')->whereUuid('version')->name('show');
            Route::get('/{version}/tracking', 'tracking')->whereUuid('version')->name('tracking');
            Route::patch('/{version}', 'update')->whereUuid('version')->name('update');
            Route::post('/{version}/revisi', 'revise')->whereUuid('version')->name('revise');
            Route::post('/{version}/ajukan', 'submit')->whereUuid('version')->name('submit');
        });
    });

    Route::prefix('pengelolaan/review')->name('sop.review.')->controller(SopReviewController::class)->group(function () {
        Route::get('/', 'index')->name('index');

        Route::middleware(RetireLegacySopRoute::class)->group(function () {
            Route::get('/{version}', 'show')->whereUuid('version')->name('show');
            Route::post('/{version}', 'update')->whereUuid('version')->name('update');
        });

        Route::post('/{version}/reviewer', 'assign')->whereUuid('version')
            ->middleware([EnsureSuperAdmin::class, RetireLegacySopRoute::class])->name('assign');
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

Route::middleware(['auth:web', EnsurePageAccess::class.':pengelolaan.draf-sop'])
    ->prefix('pengelolaan/draf-akun')->name('account-drafts.')->group(function () {
        Route::get('/', [DraftBackupController::class, 'accountIndex'])->name('index');
        Route::put('/{key}', [DraftBackupController::class, 'accountSave'])->where('key', '[A-Za-z0-9_-]{1,80}')->name('save');
        Route::delete('/{key}', [DraftBackupController::class, 'accountDelete'])->where('key', '[A-Za-z0-9_-]{1,80}')->name('delete');
    });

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
    'administrasi.aturan-penomoran',
    'administrasi.aktivitas-admin',
    'administrasi.struktur-organisasi',
    'pengelolaan.draf-sop',
    'pengelolaan.dalam-pengajuan',
    'pengelolaan.unggah-sop',
    EnsurePageAccess::SOP_LIBRARY,
    'verifikasi.cek-status-sop',
    'verifikasi.periksa-pdf',
];

foreach (config('sidebar') as $section => $items) {
    foreach ($items as $label => $name) {
        if (in_array($name, $dedicatedRoutes, true)) {
            continue;
        }

        Route::view('/'.str_replace('.', '/', $name), 'sidebar-page', [
            'section' => $section,
            'label' => $label,
        ])->middleware('page-access')->name($name);
    }
}
