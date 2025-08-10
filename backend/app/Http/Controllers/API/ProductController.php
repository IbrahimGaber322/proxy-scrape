<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ScrapingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

class ProductController extends Controller
{
    protected $scrapingService;

    public function __construct(ScrapingService $scrapingService)
    {
        $this->scrapingService = $scrapingService;
    }

    /**
     * Display a listing of the resource.
     *
     * @OA\Get(
     *   path="/api/products",
     *   tags={"Products"},
     *   summary="List products",
     *   @OA\Response(
     *     response=200,
     *     description="OK",
     *     @OA\JsonContent(
     *       type="object",
     *       @OA\Property(property="success", type="boolean"),
     *       @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Product")),
     *       @OA\Property(property="message", type="string")
     *     )
     *   )
     * )
     */
    public function index(): JsonResponse
    {
        $products = Product::orderBy('created_at', 'desc')->get();
        
        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Products retrieved successfully'
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @OA\Post(
     *   path="/api/products",
     *   tags={"Products"},
     *   summary="Create product",
     *   @OA\RequestBody(
     *     required=true,
     *     @OA\JsonContent(
     *       required={"title","price"},
     *       @OA\Property(property="title", type="string"),
     *       @OA\Property(property="price", type="number", format="float"),
     *       @OA\Property(property="image_url", type="string", nullable=true)
     *     )
     *   ),
     *   @OA\Response(response=201, description="Created")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'image_url' => 'nullable|url'
        ]);

        $product = Product::create($request->all());

        return response()->json([
            'success' => true,
            'data' => $product,
            'message' => 'Product created successfully'
        ], 201);
    }

    /**
     * Display the specified resource.
     *
     * @OA\Get(
     *   path="/api/products/{id}",
     *   tags={"Products"},
     *   summary="Get product",
     *   @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *   @OA\Response(response=200, description="OK"),
     *   @OA\Response(response=404, description="Not found")
     * )
     */
    public function show(string $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $product,
            'message' => 'Product retrieved successfully'
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @OA\Put(
     *   path="/api/products/{id}",
     *   tags={"Products"},
     *   summary="Update product",
     *   @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *   @OA\RequestBody(
     *     @OA\JsonContent(
     *       @OA\Property(property="title", type="string"),
     *       @OA\Property(property="price", type="number", format="float"),
     *       @OA\Property(property="image_url", type="string", nullable=true)
     *     )
     *   ),
     *   @OA\Response(response=200, description="OK"),
     *   @OA\Response(response=404, description="Not found")
     * )
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'price' => 'sometimes|required|numeric|min:0',
            'image_url' => 'nullable|url'
        ]);

        $product->update($request->all());

        return response()->json([
            'success' => true,
            'data' => $product,
            'message' => 'Product updated successfully'
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @OA\Delete(
     *   path="/api/products/{id}",
     *   tags={"Products"},
     *   summary="Delete product",
     *   @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *   @OA\Response(response=200, description="OK"),
     *   @OA\Response(response=404, description="Not found")
     * )
     */
    public function destroy(string $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully'
        ]);
    }

    /**
     * Scrape product from URL
     *
     * @OA\Post(
     *   path="/api/scrape",
     *   tags={"Products"},
     *   summary="Scrape a product by URL",
     *   @OA\RequestBody(
     *     required=true,
     *     @OA\JsonContent(required={"url"}, @OA\Property(property="url", type="string", format="uri"))
     *   ),
     *   @OA\Response(response=200, description="OK"),
     *   @OA\Response(response=422, description="Failed to scrape")
     * )
     */
    public function scrape(Request $request): JsonResponse
    {
        $request->validate([
            'url' => 'required|url',
            'deep' => 'nullable|boolean',
            'maxPages' => 'nullable|integer|min:1|max:2000',
        ]);

        $deep = filter_var($request->input('deep', true), FILTER_VALIDATE_BOOLEAN);
        $maxPages = (int) $request->input('maxPages', 500);

        if ($deep) {
            $count = $this->scrapingService->crawlAndStore($request->url, $maxPages);
            return response()->json([
                'success' => true,
                'message' => 'Deep crawl finished',
                'inserted' => $count,
            ]);
        }

        $success = $this->scrapingService->scrapeAndStore($request->url);
        if ($success) {
            return response()->json([
                'success' => true,
                'message' => 'Scraped successfully',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to scrape',
        ], 422);
    }
}
