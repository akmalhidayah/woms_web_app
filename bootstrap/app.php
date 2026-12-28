<?php

use App\Console\Commands\ManageOrganizationApiToken;
use App\Console\Commands\MigratePrivateDocumentsCommand;
use App\Console\Commands\ReprocessHppSignatureImages;
use App\Console\Commands\RunMaintenanceScanCommand;
use App\Console\Commands\SyncBastSmPengendali;
use App\Http\Middleware\EnsureAdminHasSubrole;
use App\Http\Middleware\EnsureAdminMenuAccess;
use App\Http\Middleware\EnsureAdminOrderMenuAccess;
use App\Http\Middleware\EnsureOrganizationApiToken;
use App\Http\Middleware\EnsurePkmPanelAccess;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RefreshAdminPresentationCache;
use App\Support\Api\V1\OrganizationApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        MigratePrivateDocumentsCommand::class,
        ReprocessHppSignatureImages::class,
        RunMaintenanceScanCommand::class,
        SyncBastSmPengendali::class,
        ManageOrganizationApiToken::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [RefreshAdminPresentationCache::class]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'admin_role' => EnsureAdminHasSubrole::class,
            'admin_menu' => EnsureAdminMenuAccess::class,
            'admin_order_menu' => EnsureAdminOrderMenuAccess::class,
            'pkm_panel' => EnsurePkmPanelAccess::class,
            'organization.api' => EnsureOrganizationApiToken::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(function (Request $request) {
            if ($request->user()) {
                return route('dashboard');
            }

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(
            fn (\Throwable $exception, Request $request) => app(OrganizationApiExceptionRenderer::class)
                ->render($exception, $request)
        );
    })->create();
