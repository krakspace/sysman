<?php

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/sop-notifications.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => route('account.login'));
        $middleware->web(append: [SetLocale::class]);
        $middleware->group('page-access', ['auth:web', EnsurePageAccess::class]);
        $draftSave = fn (Request $request) => $request->isMethod('put') && $request->is('pengelolaan/simpanan-draf/*', 'pengelolaan/draf-akun/*', 'simulasi/sop/*/draf');
        $middleware->trimStrings(except: [$draftSave, 'document.procedure.ops.*.insert']);
        $middleware->convertEmptyStringsToNull(except: [$draftSave]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
