<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ImportLog;
use App\Services\ProductImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessProductImport implements ShouldQueue
{
    use Queueable;

    // Retry up to 3 times before calling failed()
    public int $tries = 3;

    public function __construct(
        public readonly ImportLog $log
    ) {}

    // Backoff in seconds between retries: 10s, then 30s
    public function backoff(): array
    {
        return [10, 30];
    }

    // Main job logic — delegates all work to the service
    public function handle(ProductImportService $service): void
    {
        $service->process($this->log);
    }

    /**
     * Called automatically when all retries are exhausted.
     * Without this, a crashed job leaves the ImportLog stuck in 'processing'.
     */
    public function failed(\Throwable $e): void
    {
        $this->log->update([
            'status' => 'failed',
            'errors' => [['message' => $e->getMessage()]],
        ]);
    }
}
