<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductionCheck extends Command
{
    protected $signature = 'app:production-check';

    protected $description = 'Check deployment settings without printing secrets';

    public function handle(): int
    {
        $url = config('app.url');
        $origin = parse_url((string) $url);
        $checks = [
            'Production mode without debug' => app()->isProduction() && ! config('app.debug'),
            'Application key' => filled(config('app.key')),
            'HTTPS application URL' => filter_var($url, FILTER_VALIDATE_URL) && ($origin['scheme'] ?? null) === 'https' && filled($origin['host'] ?? null)
                && in_array($origin['path'] ?? '', ['', '/'], true)
                && ! array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($origin)),
            'Encrypted secure sessions' => config('session.secure') && config('session.encrypt') && config('session.http_only') && in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Persistent sessions, cache and queue' => collect(['session.driver', 'cache.default', 'queue.default'])->every(fn ($key) => in_array(config($key), ['database', 'redis'], true)),
            'Compiled assets' => ! is_file(public_path('hot')) && is_file(public_path('build/manifest.json')),
        ];
        try {
            $checks['MySQL connectivity'] = config('database.default') === 'mysql' && DB::selectOne('SELECT 1 AS ready')->ready == 1;
        } catch (Throwable) {
            $checks['MySQL connectivity'] = false;
        }
        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS ' : 'FAIL ').$label);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
