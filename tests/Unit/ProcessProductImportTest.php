<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Jobs\ProcessProductImport;
use App\Models\ImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessProductImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_marks_import_log_as_failed_with_error_payload(): void
    {
        $log = ImportLog::create([
            'user_id' => User::factory()->create()->id,
            'filename' => 'f.csv',
            'stored_path' => 'f.csv',
            'status' => 'processing',
            'total_rows' => 0,
            'imported_count' => 0,
            'failed_count' => 0,
        ]);

        $job = new ProcessProductImport($log);
        $job->failed(new \RuntimeException('Queue worker died'));

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $this->assertIsArray($log->errors);
        $this->assertSame('Queue worker died', $log->errors[0]['message']);
    }
}
