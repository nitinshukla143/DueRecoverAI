<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CustomerInvoices;
use App\Services\DocumentVault;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $invoice = $request->filled('invoice') ? $ledger->invoices()->find($request->integer('invoice')) : null;
        abort_if($request->filled('invoice') && ! $invoice, 404);
        $customers = $ledger->customers()->orderBy('name')->get(['id', 'name', 'email'])->keyBy('id');
        $query = DocumentVault::owned($ledger);
        if ($invoice) {
            $query->where('invoice_id', $invoice->id);
        }
        $history = $request->filled('series') ? $request->validate(['series' => 'uuid'])['series'] : null;
        if ($history) {
            $query->where('series', $history);
        } elseif ($request->boolean('renewals')) {
            $query->whereIn('id', DocumentVault::reminders($ledger)->select('id'));
        } else {
            $query->whereNull('superseded_at');
        }
        $documents = $query->latest('id')->paginate(15, ['id', 'series', 'revision', 'customer_id', 'invoice_id', 'title', 'kind', 'renew_on', 'superseded_at', 'expires_at', 'signed_at', 'created_at'])->withQueryString();
        $reminders = DocumentVault::reminders($ledger)->count();

        return view('documents', compact('workspace', 'today', 'invoice', 'customers', 'documents', 'history', 'reminders'));
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['previous' => 'nullable|integer|min:1', 'customer_id' => 'required_without:previous|integer', 'invoice_id' => 'nullable|integer', 'kind' => 'required|in:agreement,file', 'title' => 'required|string|max:120', 'renew_on' => 'nullable|date_format:Y-m-d',
            'terms' => 'required_if:kind,agreement|nullable|string|max:12000',
            'attachment' => 'required_if:kind,file|nullable|file|max:2048|mimetypes:application/pdf,image/jpeg,image/png|extensions:pdf,jpg,jpeg,png']);
        DB::transaction(function () use ($ledger, $request, $data): void {
            $previous = null;
            if (isset($data['previous'])) {
                $previous = DocumentVault::owned($ledger)->lockForUpdate()->find($data['previous']);
                abort_unless($previous, 404);
                abort_if($previous->superseded_at || $previous->kind !== $data['kind'], 409);
            }
            $customer = $ledger->customers()->find($previous ? $previous->customer_id : $data['customer_id']);
            abort_unless($customer, 404);
            $invoiceId = $previous ? $previous->invoice_id : ($data['invoice_id'] ?? null);
            $invoice = $invoiceId ? $ledger->invoices()->where('customer_id', $customer->id)->find($invoiceId) : null;
            abort_if($invoiceId !== null && ! $invoice, 404);
            $series = $previous?->series ?? (string) Str::uuid();
            $revision = ($previous?->revision ?? 0) + 1;
            if ($data['kind'] === 'agreement') {
                $mime = 'application/pdf';
                $content = json_encode(['series' => $series, 'revision' => $revision, 'title' => $data['title'], 'business' => $ledger->workspace->name,
                    'customer' => $customer->name, 'invoice' => $invoice?->number, 'terms' => $data['terms'], 'renewal' => $data['renew_on'] ?? null], JSON_THROW_ON_ERROR);
            } else {
                $file = $request->file('attachment');
                $content = $file->get();
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
                $expected = match (strtolower($file->getClientOriginalExtension())) {
                    'pdf' => 'application/pdf','png' => 'image/png','jpg','jpeg' => 'image/jpeg',default => null,
                };
                if ($expected !== $mime || ($mime === 'application/pdf' && (! str_starts_with($content, '%PDF-') || ! str_contains(substr($content, -1024), '%%EOF')))) {
                    throw ValidationException::withMessages(['attachment' => 'The file contents must match the selected PDF, JPEG or PNG format.']);
                }
            }
            if ($previous) {
                DocumentVault::owned($ledger)->where('id', $previous->id)->update(['superseded_at' => now(), 'expires_at' => null, 'recipient_id' => null, 'recipient_hash' => null, 'updated_at' => now()]);
            }
            DB::table('document_versions')->insert(['workspace_id' => $ledger->workspace->id, 'customer_id' => $customer->id, 'invoice_id' => $invoiceId,
                'series' => $series, 'revision' => $revision, 'title' => $data['title'], 'kind' => $data['kind'], 'mime' => $mime, 'renew_on' => $data['renew_on'] ?? null,
                'digest' => hash('sha256', $content), 'payload' => Crypt::encryptString($content), 'created_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('status', 'Private version saved. Share it when ready.');
    }

    public function share(Request $request, Ledger $ledger, int $version): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:share,revoke', 'days' => 'required_if:action,share|integer|between:1,30'])['action'];
        DB::transaction(function () use ($version, $action, $request, $ledger): void {
            $query = DocumentVault::owned($ledger)->where('id', $version);
            $document = $query->lockForUpdate()->first();
            abort_unless($document, 404);
            abort_if($document->superseded_at, 409);
            $recipient = null;
            if ($action === 'share') {
                $email = $ledger->customers()->where('id', $document->customer_id)->value('email');
                $recipient = User::where('email', $email)->whereNotNull('email_verified_at')->first();
                if (! $recipient || $recipient->email !== $email || $recipient->id === $ledger->workspace->owner_id) {
                    throw ValidationException::withMessages(['recipient' => 'A verified customer account matching the billing email is required.']);
                }
                if ($document->signature) {
                    $signed = json_decode(Crypt::decryptString($document->signature), false, flags: JSON_THROW_ON_ERROR);
                    abort_unless($signed->account === $recipient->id && $signed->email === $email, 409);
                }
                if ($document->invoice_id && ! CustomerInvoices::accessible($recipient)->where('i.id', $document->invoice_id)->where('i.customer_id', $document->customer_id)->exists()) {
                    throw ValidationException::withMessages(['recipient' => 'The customer must save the active invoice link first.']);
                }
            }
            $query->update(['recipient_id' => $recipient?->id, 'recipient_hash' => $recipient ? hash('sha256', $recipient->email) : null, 'expires_at' => $recipient ? now()->addDays($request->integer('days')) : null, 'updated_at' => now()]);
        });

        return back()->with('status', $action === 'share' ? 'Shared in the customer account. No email sent.' : 'Customer access revoked.');
    }

    public function download(Ledger $ledger, int $version): Response
    {
        $document = DocumentVault::owned($ledger)->find($version);
        abort_unless($document, 404);

        return DocumentVault::download($document);
    }
}
