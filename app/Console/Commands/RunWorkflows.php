<?php

namespace App\Console\Commands;

use App\Services\WorkflowEngine;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('workflows:run')]
#[Description('Apply active collection rules to team cases')]
class RunWorkflows extends Command
{
    public function handle(WorkflowEngine $engine): int
    {
        $failed = false;
        $count = 0;
        foreach (DB::table('collection_workflows')->where('active', true)->select('id', 'workspace_id')->lazyById(100) as $rule) {
            try {
                $count += $engine->run($rule->workspace_id, $rule->id);
            } catch (Throwable $exception) {
                report($exception);
                $failed = true;
                $this->error("Workflow $rule->id failed.");
            }
        }
        $this->info("Case updates: $count");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
