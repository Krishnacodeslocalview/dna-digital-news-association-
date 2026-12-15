<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->trimStrings(except: ['currentPassword', 'newPassword']);
        $csrf = Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class;
        $bindings = Illuminate\Routing\Middleware\SubstituteBindings::class;
        $middleware->web(
            append: [App\Http\Middleware\NewsroomSession::class, App\Http\Middleware\PublicLanguage::class, $csrf, $bindings],
            remove: [$csrf, $bindings],
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $error) =>
            $request->is('api/*') || $request->expectsJson());
    })->create();

