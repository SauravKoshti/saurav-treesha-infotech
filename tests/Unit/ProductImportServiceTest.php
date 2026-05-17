<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\ImportLog;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeLog(User $user, string $storedPath): ImportLog
    {
        return ImportLog::create([
            'user_id' => $user->id,
            'filename' => 'upload.csv',
            'stored_path' => $storedPath,
            'status' => 'pending',
            'total_rows' => 0,
            'imported_count' => 0,
            'failed_count' => 0,
        ]);
    }

    public function test_process_inserts_valid_rows_and_sets_import_to_completed(): void
    {
        Storage::fake('imports');

        $csv = "sku,name,price,stock,category\nABC-1,Pen,10,5,Stationery\nABC-2,Pencil,5,10,Stationery\n";
        Storage::disk('imports')->put('run.csv', $csv);

        $log = $this->makeLog(User::factory()->create(), 'run.csv');

        app(ProductImportService::class)->process($log);

        $this->assertDatabaseHas('products', ['sku' => 'ABC-1', 'name' => 'Pen']);
        $this->assertDatabaseHas('products', ['sku' => 'ABC-2', 'name' => 'Pencil']);

        $log->refresh();
        $this->assertSame('completed', $log->status);
        $this->assertSame(2, $log->total_rows);
        $this->assertSame(2, $log->imported_count);
        $this->assertSame(0, $log->failed_count);
        $this->assertNull($log->errors);
    }

    public function test_process_records_per_row_errors_and_partial_import(): void
    {
        Storage::fake('imports');

        $csv = "sku,name,price,stock,category\n"
            ."GOOD-1,Ok,1,1,Cat\n"
            .",Bad sku,1,1,Cat\n"
            ."GOOD-2,Also ok,2,2,Cat\n";
        Storage::disk('imports')->put('mixed.csv', $csv);

        $log = $this->makeLog(User::factory()->create(), 'mixed.csv');

        app(ProductImportService::class)->process($log);

        $this->assertDatabaseHas('products', ['sku' => 'GOOD-1']);
        $this->assertDatabaseHas('products', ['sku' => 'GOOD-2']);

        $log->refresh();
        $this->assertSame('completed', $log->status);
        $this->assertSame(3, $log->total_rows);
        $this->assertSame(2, $log->imported_count);
        $this->assertSame(1, $log->failed_count);
        $this->assertIsArray($log->errors);
        $this->assertSame(2, $log->errors[0]['row']);
        $this->assertSame('sku is required', $log->errors[0]['message']);
    }

    public function test_process_rejects_duplicate_sku_already_in_database(): void
    {
        Storage::fake('imports');

        Product::factory()->create(['sku' => 'EXIST-1']);

        $csv = "sku,name,price,stock,category\nEXIST-1,Clash,1,1,X\nNEW-1,Fresh,2,2,Y\n";
        Storage::disk('imports')->put('dup.csv', $csv);

        $log = $this->makeLog(User::factory()->create(), 'dup.csv');

        app(ProductImportService::class)->process($log);

        $this->assertDatabaseHas('products', ['sku' => 'NEW-1']);
        $this->assertDatabaseCount('products', 2);

        $log->refresh();
        $this->assertSame(1, $log->failed_count);
        $this->assertSame('sku already exists', $log->errors[0]['message']);
    }

    public function test_process_rejects_duplicate_sku_within_same_file(): void
    {
        Storage::fake('imports');

        $csv = "sku,name,price,stock,category\nDUP-1,First,1,1,A\nDUP-1,Second,2,2,B\n";
        Storage::disk('imports')->put('same-file.csv', $csv);

        $log = $this->makeLog(User::factory()->create(), 'same-file.csv');

        app(ProductImportService::class)->process($log);

        $this->assertDatabaseCount('products', 1);

        $log->refresh();
        $this->assertSame(1, $log->imported_count);
        $this->assertSame(1, $log->failed_count);
        $this->assertSame('sku duplicated in this file', $log->errors[0]['message']);
    }

    public function test_process_throws_when_stored_path_missing(): void
    {
        Storage::fake('imports');

        $log = ImportLog::create([
            'user_id' => User::factory()->create()->id,
            'filename' => 'x.csv',
            'stored_path' => null,
            'status' => 'pending',
            'total_rows' => 0,
            'imported_count' => 0,
            'failed_count' => 0,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Import log is missing stored_path.');

        app(ProductImportService::class)->process($log);
    }
}
