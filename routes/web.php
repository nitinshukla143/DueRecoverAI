<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\CopilotController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\IntelligenceController;
use App\Http\Controllers\InvoicePortalController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\NegotiationController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\RegionalController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\VoiceController;
use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::view('/payment-return', 'payment-return')->name('portal.return');
Route::prefix('pay/{token}')->where(['token' => '[a-f0-9]{64}'])->middleware('throttle:40,1,portal')->group(function (): void {
    Route::get('/', [InvoicePortalController::class, 'show'])->name('portal.show');
    Route::get('/pdf', [InvoicePortalController::class, 'pdf'])->name('portal.pdf');
    Route::get('/receipts/{receipt}', [InvoicePortalController::class, 'pdf'])->whereNumber('receipt')->name('portal.receipt');
    Route::post('/checkout', [InvoicePortalController::class, 'checkout'])->middleware('throttle:8,1,checkout')->name('portal.checkout');
    Route::post('/unsubscribe', [InvoicePortalController::class, 'unsubscribe'])->middleware('throttle:6,1,unsubscribe')->name('portal.unsubscribe');
    Route::post('/plan', [InvoicePortalController::class, 'plan'])->middleware('throttle:8,1,plan-response')->name('portal.plan');
    Route::post('/reply', [InvoicePortalController::class, 'reply'])->middleware('throttle:5,1,portal-reply')->name('portal.reply');
});

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth', ['mode' => 'login'])->name('login');
    Route::view('/register', 'auth', ['mode' => 'register'])->name('register');
    Route::view('/forgot-password', 'auth', ['mode' => 'forgot'])->name('password.request');
    Route::view('/reset-password/{token}', 'auth', ['mode' => 'reset'])->name('password.reset');

    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:8,1,login')->name('login.store');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,register')->name('register.store');
    Route::post('/forgot-password', [AuthController::class, 'email'])->middleware('throttle:4,1,email')->name('password.email');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:6,1,reset')->name('password.update');
});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/negotiations', [NegotiationController::class, 'index'])->name('negotiations');
    Route::post('/negotiations/rules', [NegotiationController::class, 'rules'])->name('negotiations.rules');
    Route::post('/negotiations/{invoice}', [NegotiationController::class, 'change'])->whereNumber('invoice')->middleware('throttle:15,1,negotiations')->name('negotiations.change');
    Route::get('/regional', [RegionalController::class, 'index'])->name('regional');
    Route::post('/regional/rates', [RegionalController::class, 'rate'])->name('regional.rate');
    Route::post('/regional/privacy', [RegionalController::class, 'privacy'])->name('regional.privacy');
    Route::post('/regional/redact', [RegionalController::class, 'redact'])->name('regional.redact');
    Route::post('/regional/{customer}/consent', [RegionalController::class, 'consent'])->whereNumber('customer')->name('regional.consent');
    Route::get('/regional/{customer}/export', [RegionalController::class, 'export'])->whereNumber('customer')->name('regional.export');
    Route::get('/accounting', [AccountingController::class, 'index'])->name('accounting');
    Route::post('/accounting/{provider}', [AccountingController::class, 'sync'])->whereIn('provider', ['quickbooks', 'xero', 'zoho', 'tally'])->middleware('throttle:6,1,accounting')->name('accounting.sync');
    Route::get('/workflows', [WorkflowController::class, 'index'])->name('workflows');
    Route::post('/workflows', [WorkflowController::class, 'store'])->middleware('throttle:30,1,workflow')->name('workflows.store');
    Route::post('/workflows/{workflow}', [WorkflowController::class, 'change'])->whereNumber('workflow')->middleware('throttle:20,1,workflow-action')->name('workflows.change');
    Route::get('/team', [TeamController::class, 'index'])->name('team');
    Route::post('/team/join', [TeamController::class, 'join'])->middleware('throttle:8,1,team-join')->name('team.join');
    Route::prefix('team/{workspace}')->where(['workspace' => '[0-9]+'])->group(function (): void {
        Route::get('/', [TeamController::class, 'board'])->name('team.board');
        Route::post('/members', [TeamController::class, 'member'])->middleware('throttle:30,1,team-admin')->name('team.member');
        Route::post('/cases/{invoice}', [TeamController::class, 'change'])->whereNumber('invoice')->name('team.change');
    });
    Route::get('/admin', SuperAdminController::class)->middleware('can:super-admin')->name('admin');
    Route::get('/billing', [BillingController::class, 'index'])->name('billing');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:5,1,billing')->name('billing.checkout');
    Route::post('/billing/cancel', [BillingController::class, 'cancel'])->middleware('throttle:3,1,cancel')->name('billing.cancel');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [LedgerController::class, 'dashboard'])->name('dashboard');
    Route::get('/onboarding', [WorkspaceController::class, 'create'])->name('onboarding');
    Route::post('/onboarding', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::get('/workspaces/{workspace}/edit', [WorkspaceController::class, 'edit'])->whereNumber('workspace')->name('workspaces.edit');
    Route::put('/workspaces/{workspace}', [WorkspaceController::class, 'update'])->whereNumber('workspace')->name('workspaces.update');
    Route::get('/customers', [LedgerController::class, 'customers'])->name('customers');
    Route::post('/customers', [LedgerController::class, 'saveCustomer'])->name('customers.store');
    Route::get('/customers/{customer}/edit', [LedgerController::class, 'customers'])->whereNumber('customer')->name('customers.edit');
    Route::put('/customers/{customer}', [LedgerController::class, 'saveCustomer'])->whereNumber('customer')->name('customers.update');
    Route::delete('/customers/{customer}', [LedgerController::class, 'deleteCustomer'])->whereNumber('customer')->name('customers.destroy');
    Route::get('/invoices', [LedgerController::class, 'invoices'])->name('invoices');
    Route::get('/invoices/create', [LedgerController::class, 'form'])->name('invoices.create');
    Route::post('/invoices', [LedgerController::class, 'save'])->name('invoices.store');
    Route::get('/invoices/{invoice}', [LedgerController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('/invoices/{invoice}/edit', [LedgerController::class, 'form'])->whereNumber('invoice')->name('invoices.edit');
    Route::put('/invoices/{invoice}', [LedgerController::class, 'save'])->whereNumber('invoice')->name('invoices.update');
    Route::get('/invoices/{invoice}/pdf', [LedgerController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
    Route::post('/invoices/{invoice}/portal', [InvoicePortalController::class, 'issue'])->whereNumber('invoice')->name('portal.issue');
    Route::delete('/invoices/{invoice}/portal', [InvoicePortalController::class, 'revoke'])->whereNumber('invoice')->name('portal.revoke');
    Route::post('/invoices/{invoice}/payments', [LedgerController::class, 'payment'])->whereNumber('invoice')->name('payments.store');
    Route::get('/imports', [LedgerController::class, 'imports'])->name('imports');
    Route::get('/imports/template', [LedgerController::class, 'template'])->name('imports.template');
    Route::post('/imports', [LedgerController::class, 'upload'])->middleware('throttle:5,1,upload')->name('imports.store');
    Route::get('/recovery', [RecoveryController::class, 'index'])->name('recovery');
    Route::get('/invoices/{invoice}/recovery', [RecoveryController::class, 'index'])->whereNumber('invoice')->name('recovery.invoice');
    Route::post('/invoices/{invoice}/recovery', [RecoveryController::class, 'store'])->whereNumber('invoice')->middleware('throttle:12,1,recovery')->name('recovery.store');
    Route::patch('/invoices/{invoice}/recovery/{entry}', [RecoveryController::class, 'review'])->whereNumber(['invoice', 'entry'])->name('recovery.review');
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox');
    Route::post('/inbox', [InboxController::class, 'store'])->middleware('throttle:30,1,inbox')->name('inbox.store');
    Route::patch('/inbox/{message}', [InboxController::class, 'update'])->whereNumber('message')->name('inbox.update');
    Route::post('/inbox/{message}/classify', [InboxController::class, 'classify'])->whereNumber('message')->middleware('throttle:8,1,inbox-ai')->name('inbox.classify');
    Route::get('/voice', [VoiceController::class, 'index'])->name('voice');
    Route::post('/voice/invoices/{invoice}', [VoiceController::class, 'store'])->whereNumber('invoice')->middleware('throttle:15,1,voice')->name('voice.store');
    Route::post('/voice/calls/{call}', [VoiceController::class, 'update'])->whereNumber('call')->name('voice.update');
    Route::get('/communications', [CommunicationController::class, 'index'])->name('communications');
    Route::get('/communications/schedule/{entry}', [CommunicationController::class, 'create'])->whereNumber('entry')->name('communications.create');
    Route::post('/communications/schedule/{entry}', [CommunicationController::class, 'store'])->whereNumber('entry')->middleware('throttle:10,1,communications')->name('communications.store');
    Route::delete('/communications/{delivery}', [CommunicationController::class, 'cancel'])->whereNumber('delivery')->name('communications.cancel');
    Route::get('/intelligence', [IntelligenceController::class, 'index'])->name('intelligence');
    Route::post('/intelligence/{invoice}/strategy', [IntelligenceController::class, 'strategy'])->whereNumber('invoice')->middleware('throttle:6,1,strategy')->name('intelligence.strategy');
    Route::get('/copilot', CopilotController::class)->name('copilot');
    Route::post('/copilot', CopilotController::class)->middleware('throttle:12,1,copilot')->name('copilot.run');
    Route::get('/analytics', AnalyticsController::class)->name('analytics');
    Route::get('/analytics/export/{format}', AnalyticsController::class)->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:10,1,analytics')->name('analytics.export');
});
