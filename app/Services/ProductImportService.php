<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ImportLog;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductImportService
{
    public function process(ImportLog $log): void
    {
        $relativePath = $log->stored_path;
        if ($relativePath === null || $relativePath === '') {
            throw new \RuntimeException('Import log is missing stored_path.');
        }

        $fullPath = Storage::disk('imports')->path($relativePath);

        $handle = fopen($fullPath, 'r');

        if ($handle === false) {
            throw new \RuntimeException("Cannot open file: {$fullPath}");
        }

        try {
            DB::transaction(function () use ($handle, $log): void {
                $log->update(['status' => 'processing']);

                $errors = [];
                $importedCount = 0;
                $failedCount = 0;
                $rowNumber = 0;

                $insertedSkus = [];

                fgetcsv($handle);

                while (($row = fgetcsv($handle)) !== false) {
                    $rowNumber++;

                    [$sku, $name, $price, $stock, $category] = array_pad($row, 5, null);

                    $error = $this->validateRow($sku, $price, $stock, $insertedSkus);

                    if ($error !== null) {
                        $errors[] = ['row' => $rowNumber, 'message' => $error];
                        $failedCount++;

                        continue;
                    }

                    Product::create([
                        'sku' => trim((string) $sku),
                        'name' => trim((string) $name),
                        'price' => (float) $price,
                        'stock' => (int) $stock,
                        'category' => $category ? trim((string) $category) : null,
                        'status' => 'active',
                    ]);

                    $insertedSkus[] = trim((string) $sku);
                    $importedCount++;
                }

                $log->update([
                    'total_rows' => $rowNumber,
                    'imported_count' => $importedCount,
                    'failed_count' => $failedCount,
                    'errors' => $errors ?: null,
                    'status' => 'completed',
                ]);
            });
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }


    private function validateRow(
        mixed $sku,
        mixed $price,
        mixed $stock,
        array $insertedSkus
    ): ?string {
        // SKU must not be empty
        if (empty(trim((string) $sku))) {
            return 'sku is required';
        }

        // Price must be a number >= 0
        if (! is_numeric($price) || (float) $price < 0) {
            return 'price must be >= 0';
        }

        // Stock must be a non-negative integer (ctype_digit rejects negatives and floats)
        if (! ctype_digit(trim((string) $stock))) {
            return 'stock must be a non-negative integer';
        }

        $cleanSku = trim((string) $sku);

        // Same-file duplicate (after row 1 is inserted, DB would also match — check batch first)
        if (in_array($cleanSku, $insertedSkus, true)) {
            return 'sku duplicated in this file';
        }

        if (Product::where('sku', $cleanSku)->exists()) {
            return 'sku already exists';
        }

        return null;
    }
}
