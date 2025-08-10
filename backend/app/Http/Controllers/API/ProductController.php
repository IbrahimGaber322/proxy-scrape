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
     *   summary="List products with pagination and sorting",
     *   @OA\Parameter(name="page", in="query", @OA\Schema(type="integer", minimum=1)),
     *   @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer", minimum=1, maximum=100)),
     *   @OA\Parameter(name="sort_by", in="query", @OA\Schema(type="string", enum={"title", "price", "stars", "created_at"})),
     *   @OA\Parameter(name="sort_order", in="query", @OA\Schema(type="string", enum={"asc", "desc"})),
     *   @OA\Parameter(name="search", in="query", @OA\Schema(type="string")),
     *   @OA\Response(
     *     response=200,
     *     description="OK",
     *     @OA\JsonContent(
     *       type="object",
     *       @OA\Property(property="success", type="boolean"),
     *       @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/Product")),
     *       @OA\Property(property="message", type="string"),
     *       @OA\Property(property="pagination", type="object",
     *         @OA\Property(property="current_page", type="integer"),
     *         @OA\Property(property="total", type="integer"),
     *         @OA\Property(property="per_page", type="integer"),
     *         @OA\Property(property="last_page", type="integer")
     *       )
     *     )
     *   )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'page' => 'integer|min:1',
            'per_page' => 'integer|min:1|max:100',
            'sort_by' => 'in:title,price,stars,created_at',
            'sort_order' => 'in:asc,desc',
            'search' => 'string|max:255'
        ]);

        $perPage = min((int) $request->get('per_page', 20), 100);
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $search = $request->get('search');

        $query = Product::query();

        // Search functionality
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply sorting
        $query->orderBy($sortBy, $sortOrder);

        // Add secondary sort by ID for consistent pagination
        if ($sortBy !== 'id') {
            $query->orderBy('id', 'desc');
        }

        $products = $query->paginate($perPage);
        
        return response()->json([
            'success' => true,
            'data' => $products->items(),
            'message' => 'Products retrieved successfully',
            'pagination' => [
                'current_page' => $products->currentPage(),
                'total' => $products->total(),
                'per_page' => $products->perPage(),
                'last_page' => $products->lastPage(),
                'from' => $products->firstItem(),
                'to' => $products->lastItem()
            ]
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

        $deep = filter_var($request->input('deep', false), FILTER_VALIDATE_BOOLEAN);
        $maxPages = (int) $request->input('maxPages', 500);

        // Set execution time limit based on scraping mode
        $timeLimit = $deep ? 300 : 90; // 5 minutes for deep crawl, 90 seconds for single page
        set_time_limit($timeLimit);

        // Auto-detect scraping mode based on URL pattern if not explicitly set
        if (!$request->has('deep')) {
            $deep = $this->shouldUseDeepCrawl($request->url);
        }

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

    /**
     * Determine if URL should use deep crawl based on pattern analysis
     */
    private function shouldUseDeepCrawl(string $url): bool
    {
        $url = strtolower($url);
        
        // Category/listing page indicators (use deep crawl)
        $categoryPatterns = [
            '/category/',
            '/categories/',
            '/shop/',
            '/products/',
            '/collection/',
            '/collections/',
            '/browse/',
            '/search/',
            '/laptop/',
            '/computer/',
            '/phone/',
            '/electronics/'
        ];
        
        foreach ($categoryPatterns as $pattern) {
            if (strpos($url, $pattern) !== false) {
                return true;
            }
        }
        
        // Single product page indicators (don't use deep crawl)
        $productPatterns = [
            '/product/',
            '/item/',
            '/p/',
            '/details/',
            '-p-',
            '/dp/',
            '/pid/',
            '/model/'
        ];
        
        foreach ($productPatterns as $pattern) {
            if (strpos($url, $pattern) !== false) {
                return false;
            }
        }
        
        // Check for numeric product IDs (usually single products)
        if (preg_match('/\/\d+(?:\/|$)/', $url)) {
            return false;
        }
        
        // Default to false (single product) for safety
        return false;
    }
}
