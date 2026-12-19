<?php

use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\InboxWebhookController;
use App\Http\Controllers\InvoiceWebhookController;
use App\Http\Controllers\VoiceController;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::post('/webhooks/voice/{call}/{step}', [VoiceController::class, 'callback'])->whereNumber('call')->whereIn('step', ['answer', 'choice', 'speech', 'status'])->name('voice.callback');
            Route::get('/webhooks/inbox/whatsapp', [InboxWebhookController::class, 'verify']);
            Route::post('/webhooks/inbox/whatsapp', [InboxWebhookController::class, 'whatsapp']);
            Route::post('/webhooks/inbox/email', [InboxWebhookController::class, 'email']);
            Route::post('/webhooks/invoices/{provider}', InvoiceWebhookController::class)
                ->whereIn('provider', ['stripe', 'razorpay'])->name('invoices.webhook');
            Route::post('/webhooks/billing/{provider}', BillingWebhookController::class)
                ->whereIn('provider', ['stripe', 'razorpay'])->name('billing.webhook');
        },
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: [fn (Request $request): bool => $request->is('webhooks/voice/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $request): bool => $request->is('webhooks/voice/*')]);
        $middleware->trustHosts(subdomains: false);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'signature', 'invite', 'note', 'question']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
