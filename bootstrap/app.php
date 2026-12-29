<?php

use App\Http\Controllers\AgencyController;
use App\Http\Controllers\BankFeedController;
use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\InboxWebhookController;
use App\Http\Controllers\InvoiceWebhookController;
use App\Http\Controllers\RecurringPaymentController;
use App\Http\Controllers\VoiceController;
use App\Http\Middleware\PortalHost;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Agency;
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
            Route::post('/webhooks/bank/truelayer', [BankFeedController::class, 'webhook'])->middleware('throttle:120,1,bank')->name('feeds.webhook');
            Route::post('/webhooks/agency/{provider}', [RecurringPaymentController::class, 'webhook'])->whereIn('provider', ['stripe', 'razorpayx'])->name('agency.webhook');
            Route::get('/client/{token}', [AgencyController::class, 'client'])->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1,client')->name('client.show');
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
        $middleware->trustHosts(at: fn (): array => array_map(fn (string $host): string => '^'.preg_quote($host, '/').'$', [Agency::mainHost(), ...array_keys(Agency::domains())]), subdomains: false);
        $middleware->append(PortalHost::class);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['terms', 'signer', 'digest', 'credential', 'subscription', 'invoice_link', 'login_code', 'factor', 'recovery_code', 'setup_code', 'secret', 'allowed_ips', 'token', 'signature', 'invite', 'note', 'question']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
