<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProcessProductImport;
use App\Models\ImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The required test from the task spec:
     * Upload a CSV → expect 202, job dispatched, import_log row created.
     */
    public function test_post_products_import_dispatches_job_and_creates_pending_log(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        // Create a fake CSV file in memory
        $file = UploadedFile::fake()->createWithContent(
            'products.csv',
            "sku,name,price,stock,category\nABC-1,Pen,10,5,Stationery\n"
        );

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/products/import', ['file' => $file]);

        $response->assertStatus(202)
            ->assertJsonStructure(['import_log_id', 'status_url']);

        // The job must have been pushed to the queue
        Queue::assertPushed(ProcessProductImport::class);

        // A pending import_log row must exist for this user
        $this->assertDatabaseHas('import_logs', [
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
    }

    /**
     * Unauthenticated requests should be rejected with 401.
     */
    public function test_import_requires_authentication(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'products.csv',
            "sku,name,price,stock,category\nABC-1,Pen,10,5,Stationery\n"
        );

        $this->postJson('/api/products/import', ['file' => $file])
            ->assertStatus(401);
    }

    /**
     * Uploading a non-CSV file should fail validation (422).
     */
    public function test_import_rejects_non_csv_file(): void
    {
        $user = User::factory()->create();

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/products/import', ['file' => $file])
            ->assertStatus(422);
    }

    public function test_user_can_poll_own_import_status(): void
    {
        $user = User::factory()->create();
        $log = ImportLog::create([
            'user_id' => $user->id,
            'filename' => 'x.csv',
            'stored_path' => 'x.csv',
            'status' => 'completed',
            'total_rows' => 2,
            'imported_count' => 2,
            'failed_count' => 0,
            'errors' => null,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/imports/{$log->id}")
            ->assertOk()
            ->assertJsonPath('id', $log->id)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('total_rows', 2);
    }

    public function test_user_cannot_poll_another_users_import(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $log = ImportLog::create([
            'user_id' => $owner->id,
            'filename' => 'private.csv',
            'stored_path' => 'p.csv',
            'status' => 'pending',
            'total_rows' => 0,
            'imported_count' => 0,
            'failed_count' => 0,
        ]);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/imports/{$log->id}")
            ->assertNotFound();
    }

    /**
     * Task spec: GET /api/imports/{id} response includes id, filename, status,
     * total_rows, imported_count, failed_count, errors[{row,message}].
     */
    public function test_poll_import_response_matches_task_json_shape(): void
    {
        $user = User::factory()->create();
        $log = ImportLog::create([
            'user_id' => $user->id,
            'filename' => 'products.csv',
            'stored_path' => 'x.csv',
            'status' => 'completed',
            'total_rows' => 5,
            'imported_count' => 3,
            'failed_count' => 2,
            'errors' => [
                ['row' => 4, 'message' => 'sku already exists'],
                ['row' => 6, 'message' => 'price must be >= 0'],
            ],
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/imports/{$log->id}")
            ->assertOk()
            ->assertJsonStructure([
                'id',
                'filename',
                'status',
                'total_rows',
                'imported_count',
                'failed_count',
                'errors' => [
                    ['row', 'message'],
                    ['row', 'message'],
                ],
            ])
            ->assertJsonPath('errors.0.row', 4)
            ->assertJsonPath('errors.1.message', 'price must be >= 0');
    }

    /**
     * End-to-end: with sync queue, upload matches spec header row + columns;
     * job runs and import log ends completed with expected counts.
     */
    public function test_csv_import_runs_to_completion_with_expected_column_format(): void
    {
        Storage::fake('imports');

        $user = User::factory()->create();
        $csv = "sku,name,price,stock,category\n"
            ."PEN-001,Pen,10.00,50,Stationery\n"
            ."PEN-002,Pencil,5.00,100,Stationery\n";

        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/products/import', ['file' => $file]);

        $response->assertStatus(202);
        $importLogId = (int) $response->json('import_log_id');

        $this->assertDatabaseHas('products', ['sku' => 'PEN-001']);
        $this->assertDatabaseHas('products', ['sku' => 'PEN-002']);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/imports/{$importLogId}")
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('total_rows', 2)
            ->assertJsonPath('imported_count', 2)
            ->assertJsonPath('failed_count', 0)
            ->assertJsonPath('errors', []);
    }
}
