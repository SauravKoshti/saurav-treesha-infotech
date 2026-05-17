<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    // GET /api/products — paginated list, 15 per page
    public function index(): AnonymousResourceCollection
    {
        return ProductResource::collection(Product::paginate(15));
    }

    // POST /api/products — create a new product
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        return response()->json(new ProductResource($product), 201);
    }

    // GET /api/products/{product} — single product or 404
    public function show(Product $product): ProductResource
    {
        return new ProductResource($product);
    }

    // PUT/PATCH /api/products/{product} — update a product
    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product);
    }

    // DELETE /api/products/{product} — delete and return 204
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(null, 204);
    }
}
