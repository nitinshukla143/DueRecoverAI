<?php

namespace App\Http\Controllers;

use App\Services\DocumentVault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SharedDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $documents = DocumentVault::shared($request->user())->latest('d.id')->paginate(12, ['d.id', 'd.kind', 'd.title', 'd.revision', 'd.expires_at', 'd.signed_at', 'd.invoice_id', 'w.name as business']);

        return view('shared-documents', compact('documents'));
    }

    public function review(Request $request, int $version): View
    {
        $document = DocumentVault::shared($request->user())->where('d.kind', 'agreement')->where('d.id', $version)->first(['d.*']);
        abort_unless($document, 404);
        $agreement = json_decode(DocumentVault::content($document), false, flags: JSON_THROW_ON_ERROR);

        return view('shared-documents', compact('document', 'agreement'));
    }

    public function download(Request $request, int $version): Response
    {
        $document = DocumentVault::shared($request->user())->where('d.id', $version)->first(['d.*']);
        abort_unless($document, 404);

        return DocumentVault::download($document);
    }

    public function sign(Request $request, int $version): RedirectResponse
    {
        $data = $request->validate(['signer' => 'required|string|max:120', 'agree' => 'accepted', 'current_password' => 'required|string|current_password', 'digest' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $version, $data): void {
            $user = $request->user();
            $document = DocumentVault::shared($user)->where('d.id', $version)->where('d.kind', 'agreement')->lockForUpdate()->first(['d.*']);
            abort_unless($document, 404);
            abort_if($document->signed_at || ! hash_equals($document->digest, $data['digest']), 409);
            DocumentVault::content($document);
            $signature = ['version' => $version, 'digest' => $document->digest, 'signer' => $data['signer'], 'account' => $user->id, 'email' => $user->email,
                'consent' => 'I have reviewed this version and agree to sign electronically.', 'time' => now('UTC')->toIso8601String()];
            DB::table('document_versions')->where('id', $version)->update(['signature' => Crypt::encryptString(json_encode($signature, JSON_THROW_ON_ERROR)), 'signed_at' => now(), 'updated_at' => now()]);
        }, 3);

        return to_route('shared-documents.review', $version)->with('status', 'Signature recorded. Download your copy before access expires.');
    }
}
