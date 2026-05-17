<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ImportFileRequest;
use App\Jobs\ProcessProductImport;
use App\Models\ImportLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    // POST /api/products/import — store file, create log, dispatch job
    public function store(ImportFileRequest $request): JsonResponse
    {
        // Task spec: storage/app/imports/ (dedicated `imports` disk)
        $storedPath = $request->file('file')->store('', 'imports');

        $log = ImportLog::create([
            'user_id' => $request->user()->id,
            'filename' => $request->file('file')->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'pending',
            'total_rows' => 0,
            'imported_count' => 0,
            'failed_count' => 0,
        ]);

        ProcessProductImport::dispatch($log);

        return response()->json([
            'import_log_id' => $log->id,
            'status_url' => '/api/imports/'.$log->id,
        ], 202);
    }

    // GET /api/imports/{importLog} — poll import progress (own imports only)
    public function show(Request $request, ImportLog $importLog): JsonResponse
    {
        // Users can only see their own import logs
        abort_if($importLog->user_id !== $request->user()->id, 404);

        return response()->json([
            'id' => $importLog->id,
            'filename' => $importLog->filename,
            'status' => $importLog->status,
            'total_rows' => $importLog->total_rows,
            'imported_count' => $importLog->imported_count,
            'failed_count' => $importLog->failed_count,
            'errors' => $importLog->errors ?? [],
        ]);
    }
}
