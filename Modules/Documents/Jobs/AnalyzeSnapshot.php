<?php

namespace Modules\Documents\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Documents\Models\AiJob;
use Modules\Documents\Services\AiAssistant;

final class AnalyzeSnapshot implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 45;

    public function __construct(public int $jobId) {}

    public function handle(AiAssistant $assistant): void
    {
        $assistant->process($this->jobId);
    }

    public function failed(?\Throwable $error): void
    {
        AiJob::whereKey($this->jobId)->where('status', 'queued')
            ->update(['status' => 'failed', 'finished_at' => now(), 'error_message' => 'Không thể xử lý, hãy thử lại.']);
    }
}
