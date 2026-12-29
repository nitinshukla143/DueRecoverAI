<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AnalyticsFiles;
use App\Services\Ledger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class BuildAnalyticsExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $id)
    {
        if (config('operations.priority')) {
            $this->onQueue('reports');
        }
    }

    public static function path(object $export): string
    {
        return 'reports/'.$export->reference.'.'.$export->format;
    }

    public function handle(AnalyticsFiles $files): void
    {
        $query = DB::table('analytics_exports')->where('id', $this->id);
        if (! (clone $query)->where('status', 'queued')->where('expires_at', '>', now())->update(['status' => 'building', 'updated_at' => now()])) {
            return;
        }
        $export = $query->first();
        $locale = app()->getLocale();
        try {
            $owner = User::findOrFail($export->owner_id);
            $request = new Request;
            $request->setUserResolver(fn () => $owner);
            $ledger = new Ledger($request, $export->workspace_id);
            $data = $files->data($ledger, $export->currency, $export->months, $export->days);
            $disk = Storage::disk('local');
            $path = self::path($export);
            if ($export->format === 'pdf') {
                if (! $disk->put($path, $files->pdf($data))) {
                    throw new RuntimeException('Report storage failed.');
                }
            } else {
                $disk->makeDirectory('reports');
                $files->excel($data, $disk->path($path));
            }
            if (! $disk->size($path) || ! $query->where('status', 'building')->where('expires_at', '>', now())->update(['status' => 'ready', 'updated_at' => now()])) {
                $disk->delete($path);
                throw new RuntimeException('Report expired or incomplete.');
            }
        } finally {
            app()->setLocale($locale);
        }
    }

    public function failed(?Throwable $error): void
    {
        DB::table('analytics_exports')->where('id', $this->id)->whereIn('status', ['queued', 'building'])->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
