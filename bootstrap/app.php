<?php

use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureTeamMember;
use App\Http\Middleware\FrameProtection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(FrameProtection::class);
        $middleware->preventRequestsDuringMaintenance(except: ['admin', 'admin/*', 'user', 'user/*']);
        $middleware->alias(['admin' => EnsureAdministrator::class, 'team-member' => EnsureTeamMember::class]);
        $middleware->redirectGuestsTo(fn (Request $request): string => route($request->is('user', 'user/*') ? 'user.login' : 'admin.login'));
        $middleware->redirectUsersTo(fn (Request $request): string => route($request->user()?->is_admin ? 'admin.dashboard' : 'user.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
