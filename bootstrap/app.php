<?php
use App\Http\Middleware\BusinessAuditContext;
use App\Http\Middleware\PortalAuth;
use App\Http\Middleware\ResolveBusiness;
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
        $middleware->alias(['business.resolve' => ResolveBusiness::class, 'business.audit.context' => BusinessAuditContext::class, 'business.branch.context' => \App\Http\Middleware\BusinessBranchContext::class, 'business.approval.context' => \App\Http\Middleware\BusinessApprovalContext::class, 'portal.auth' => PortalAuth::class, 'authority.access' => \App\Http\Middleware\AuthorityAccess::class, 'authority.extra' => \App\Http\Middleware\AuthorityExtraPermission::class]);
        $middleware->validateCsrfTokens(except: ['payments/sslcommerz/callback','subscription/payments/sslcommerz/callback','notifications/twilio/opt-out']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['store_password', 'store_id']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
