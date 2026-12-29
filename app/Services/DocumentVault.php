<?php

namespace App\Services;

use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class DocumentVault
{
    public static function owned(Ledger $ledger): Builder
    {
        return DB::table('document_versions')->where('workspace_id', $ledger->workspace->id);
    }

    public static function reminders(Ledger $ledger): Builder
    {
        return self::owned($ledger)->whereNull('superseded_at')->where('renew_on', '<=', now($ledger->workspace->timezone)->addDays(30)->toDateString());
    }

    public static function shared(User $user): Builder
    {
        abort_unless($user->hasVerifiedEmail(), 403);

        return DB::table('document_versions as d')
            ->join('workspace_customers as c', 'c.id', '=', 'd.customer_id')
            ->join('workspaces as w', 'w.id', '=', 'd.workspace_id')
            ->whereColumn('c.workspace_id', 'd.workspace_id')->where('d.recipient_id', $user->id)
            ->where('d.recipient_hash', hash('sha256', $user->email))
            ->whereRaw(DB::connection()->getDriverName() === 'mysql' ? 'cast(c.email as binary) = ?' : 'c.email = ?', [$user->email])
            ->where('w.owner_id', '!=', $user->id)->whereNull('d.superseded_at')->where('d.expires_at', '>', now())
            ->where(function (Builder $query) use ($user): void {
                $query->whereNull('d.invoice_id')->orWhereIn('d.invoice_id', CustomerInvoices::accessible($user)->whereColumn('i.customer_id', 'd.customer_id')->select('i.id'));
            });
    }

    public static function content(object $version): string
    {
        $content = Crypt::decryptString($version->payload);
        abort_unless(hash_equals($version->digest, hash('sha256', $content)), 409);

        return $content;
    }

    public static function download(object $version): Response
    {
        $content = self::content($version);
        if ($version->kind === 'agreement') {
            $agreement = json_decode($content, false, flags: JSON_THROW_ON_ERROR);
            $signature = $version->signature ? json_decode(Crypt::decryptString($version->signature), false, flags: JSON_THROW_ON_ERROR) : null;
            abort_if($signature && ($signature->digest !== $version->digest || $signature->version !== $version->id), 409);
            $pdf = new Dompdf;
            $pdf->loadHtml(view('document-pdf', compact('agreement', 'signature', 'version'))->render(), 'UTF-8');
            $pdf->render();
            $content = $pdf->output();
        }
        $extension = match ($version->mime) {
            'application/pdf' => 'pdf','image/png' => 'png','image/jpeg' => 'jpg'
        };

        return response($content, 200, ['Content-Type' => $version->mime, 'Content-Disposition' => 'attachment; filename="document-'.$version->id.'-v'.$version->revision.'.'.$extension.'"']);
    }
}
