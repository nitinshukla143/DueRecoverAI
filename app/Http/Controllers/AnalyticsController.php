<?php

namespace App\Http\Controllers;

use App\Jobs\BuildAnalyticsExport;
use App\Services\AnalyticsFiles;
use App\Services\Ledger;
use App\Services\ListPages;
use App\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request, Ledger $ledger, AnalyticsFiles $files, ?string $format = null): View|Response|StreamedResponse
    {
        $currencies = $ledger->invoices()->distinct()->orderBy('currency')->pluck('currency')->all();
        $default = $ledger->workspace->currency;
        if (! $currencies) {
            $currencies = [$default];
        }
        $filters = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in($currencies)],
            'months' => 'sometimes|integer|in:3,6,12', 'days' => 'sometimes|integer|in:30,60,90',
        ]);
        $currency = $filters['currency'] ?? (in_array($default, $currencies, true) ? $default : $currencies[0]);
        $data = $files->data($ledger, $currency, (int) ($filters['months'] ?? 6), (int) ($filters['days'] ?? 30), $format !== null);
        $filename = "receivables-$currency-$ledger->today";
        if ($format === 'pdf') {
            return response($files->pdf($data), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        if ($format === 'xlsx') {
            return response()->streamDownload(fn () => $files->excel($data), $filename.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
            ]);
        }

        $exports = DB::table('analytics_exports')->where('workspace_id', $ledger->workspace->id)->where('owner_id', $request->user()->id)->where('expires_at', '>', now())->latest('id')->paginate(10, ['*'], 'export_page');

        $scoreRows = ListPages::slice(collect($data['customers']), 'score_page');

        return view('analytics', $data + compact('currencies', 'exports', 'scoreRows'));
    }

    public function queue(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['format' => 'required|in:pdf,xlsx', 'currency' => ['required', 'string', Rule::in($ledger->invoices()->distinct()->pluck('currency')->all())], 'months' => 'required|integer|in:3,6,12', 'days' => 'required|integer|in:30,60,90']);
        $id = DB::transaction(function () use ($ledger, $data, $request): int {
            $workspace = $ledger->workspace->id;
            Subscriptions::lock($workspace);
            if (DB::table('analytics_exports')->where('workspace_id', $workspace)->whereIn('status', ['queued', 'building'])->where('expires_at', '>', now())->count() >= 2) {
                throw ValidationException::withMessages(['report' => 'Two reports are already in progress.']);
            }

            return DB::table('analytics_exports')->insertGetId($data + ['workspace_id' => $workspace, 'owner_id' => $request->user()->id, 'reference' => (string) Str::uuid(), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        });
        try {
            BuildAnalyticsExport::dispatch($id);
        } catch (\Throwable $error) {
            DB::table('analytics_exports')->where('id', $id)->where('status', 'queued')->update(['status' => 'failed', 'updated_at' => now()]);
            report($error);
            throw ValidationException::withMessages(['report' => 'Report generation could not start. Check the queue before trying again.']);
        }
        unset($data['format']);

        return to_route('analytics', $data)->with('status', 'Report requested. Refresh Analytics to check its status.');
    }

    public function download(Request $request, Ledger $ledger, string $reference): StreamedResponse
    {
        $export = DB::table('analytics_exports')->where('workspace_id', $ledger->workspace->id)->where('owner_id', $request->user()->id)->where('reference', $reference)->where('status', 'ready')->where('expires_at', '>', now())->first();
        abort_unless($export, 404);
        $path = BuildAnalyticsExport::path($export);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'receivables-'.$export->currency.'.'.$export->format, ['Cache-Control' => 'private, no-store']);
    }
}
