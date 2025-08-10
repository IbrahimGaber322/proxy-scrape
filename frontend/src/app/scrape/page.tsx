"use client";

import { useState } from "react";
import Link from "next/link";
import ProductCard from "@/components/ProductCard";
import { Product } from "@/types/product";

interface ScrapeResult {
  success: boolean;
  message: string;
  inserted?: number;
}

interface ProgressState {
  phase: "analyzing" | "scraping" | "processing" | "complete";
  message: string;
  elapsed: number;
}

export default function ScrapePage() {
  const [url, setUrl] = useState("");
  const [deep, setDeep] = useState(false);
  const [maxPages, setMaxPages] = useState(100);
  const [loading, setLoading] = useState(false);
  const [progress, setProgress] = useState<ProgressState | null>(null);
  const [result, setResult] = useState<ScrapeResult | null>(null);
  const [scrapedProducts, setScrapedProducts] = useState<Product[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [urlSuggestion, setUrlSuggestion] = useState<string>("");

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setResult(null);
    setScrapedProducts([]);
    setError(null);
    setProgress(null);

    // Start progress simulation
    const startTime = Date.now();

    const updateProgress = () => {
      const elapsed = Math.floor((Date.now() - startTime) / 1000);

      if (elapsed < 3) {
        setProgress({
          phase: "analyzing",
          message: "Analyzing URL and detecting page structure...",
          elapsed,
        });
      } else if (elapsed < 8) {
        setProgress({
          phase: "scraping",
          message: deep
            ? `Crawling pages and extracting products... (${Math.min(
                elapsed - 2,
                maxPages
              )} pages processed)`
            : "Extracting product information from page...",
          elapsed,
        });
      } else {
        setProgress({
          phase: "processing",
          message: "Processing and saving product data...",
          elapsed,
        });
      }
    };

    updateProgress();
    const progressTimer: NodeJS.Timeout = setInterval(updateProgress, 1000);

    try {
      // Create abort controller for timeout
      const controller = new AbortController();
      const timeoutId = setTimeout(
        () => {
          controller.abort();
        },
        deep ? 300000 : 60000
      ); // 5 minutes for deep crawl, 1 minute for single page

      const response = await fetch("http://localhost:8000/api/scrape", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          url,
          deep,
          maxPages: deep ? maxPages : undefined,
        }),
        signal: controller.signal,
      });

      clearTimeout(timeoutId);

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
      }

      const data: ScrapeResult = await response.json();
      setResult(data);

      if (data.success) {
        setProgress({
          phase: "complete",
          message: "Successfully completed! Fetching scraped products...",
          elapsed: Math.floor((Date.now() - startTime) / 1000),
        });

        // Fetch the latest products to show what was just scraped
        await fetchLatestProducts();
      }
    } catch (err) {
      if (err instanceof Error) {
        if (err.name === "AbortError") {
          setError(
            `Request timed out. Please try again with fewer pages or a simpler URL.`
          );
        } else {
          setError(err.message);
        }
      } else {
        setError("An unexpected error occurred.");
      }
    } finally {
      clearInterval(progressTimer);
      setLoading(false);
      setProgress(null);
    }
  };

  const fetchLatestProducts = async () => {
    try {
      const response = await fetch(
        "http://localhost:8000/api/products?per_page=20&sort_by=created_at&sort_order=desc"
      );
      if (response.ok) {
        const data = await response.json();
        if (data.success) {
          // Show products from the last 5 minutes (likely the ones just scraped)
          const recentCutoff = Date.now() - 5 * 60 * 1000;
          const recentProducts = data.data.filter((product: Product) => {
            return new Date(product.created_at).getTime() > recentCutoff;
          });
          setScrapedProducts(recentProducts.slice(0, 12)); // Show max 12 recent products
        }
      }
    } catch (err) {
      console.error("Failed to fetch latest products:", err);
    }
  };

  // Auto-detect URL type and provide suggestions
  const handleUrlChange = (newUrl: string) => {
    setUrl(newUrl);

    if (!newUrl.trim()) {
      setUrlSuggestion("");
      return;
    }

    const lowerUrl = newUrl.toLowerCase();

    // Check for category/listing patterns
    const categoryPatterns = [
      "category",
      "categories",
      "shop",
      "products",
      "collection",
      "collections",
      "browse",
      "search",
      "laptop",
      "computer",
      "phone",
    ];

    // Check for product patterns
    const productPatterns = [
      "product",
      "item",
      "/p/",
      "details",
      "-p-",
      "/dp/",
      "/pid/",
      "model",
    ];

    const hasCategory = categoryPatterns.some((pattern) =>
      lowerUrl.includes(pattern)
    );
    const hasProduct = productPatterns.some((pattern) =>
      lowerUrl.includes(pattern)
    );
    const hasNumericId = /\/\d+(?:\/|$)/.test(lowerUrl);

    if (hasCategory && !hasProduct) {
      setUrlSuggestion(
        "🔍 This looks like a category page - Deep crawl recommended"
      );
      setDeep(true);
    } else if (hasProduct || hasNumericId) {
      setUrlSuggestion(
        "📦 This looks like a single product page - Deep crawl not needed"
      );
      setDeep(false);
    } else {
      setUrlSuggestion(
        "❓ URL type unclear - Deep crawl will be auto-detected"
      );
    }
  };

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <div className="bg-white shadow-sm">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div className="flex items-center justify-between">
            <div>
              <h1 className="text-3xl font-bold text-gray-900">
                Scrape Products
              </h1>
              <p className="text-gray-600 mt-1">
                Extract product data from eCommerce websites
              </p>
            </div>
            <Link
              href="/products"
              className="inline-flex items-center px-4 py-2 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors"
            >
              <svg
                className="w-4 h-4 mr-2"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"
                />
              </svg>
              View All Products
            </Link>
          </div>
        </div>
      </div>

      {/* Content */}
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="grid lg:grid-cols-3 gap-8">
          {/* Scrape Form */}
          <div className="lg:col-span-1">
            <div className="bg-white rounded-xl shadow-lg border border-gray-200 p-6 sticky top-8">
              <div className="flex items-center mb-6">
                <div className="bg-gradient-to-r from-blue-500 to-purple-600 rounded-lg p-2 mr-3">
                  <svg
                    className="w-6 h-6 text-white"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      strokeLinecap="round"
                      strokeLinejoin="round"
                      strokeWidth={2}
                      d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                    />
                  </svg>
                </div>
                <h2 className="text-xl font-semibold text-gray-900">
                  Scraping Configuration
                </h2>
              </div>

              <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                  <label
                    htmlFor="url"
                    className="block text-sm font-medium text-gray-700 mb-2"
                  >
                    Product URL
                  </label>
                  <div className="relative">
                    <input
                      id="url"
                      type="url"
                      className="w-full text-black border border-gray-300 rounded-lg px-4 py-3 pl-10 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                      placeholder="https://example.com/product-page"
                      value={url}
                      onChange={(e) => handleUrlChange(e.target.value)}
                      required
                    />
                    <svg
                      className="absolute left-3 top-3.5 w-4 h-4 text-gray-400"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeWidth={2}
                        d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"
                      />
                    </svg>
                  </div>
                  {urlSuggestion ? (
                    <p className="text-xs text-blue-700 mt-2 bg-blue-50 px-3 py-1 rounded-md border border-blue-200">
                      {urlSuggestion}
                    </p>
                  ) : (
                    <p className="text-xs text-gray-600 mt-1">
                      Enter a product page or category URL to scrape
                    </p>
                  )}
                </div>

                <div className="flex items-center p-3 bg-gray-50 rounded-lg border border-gray-200">
                  <input
                    id="deep"
                    type="checkbox"
                    checked={deep}
                    onChange={(e) => setDeep(e.target.checked)}
                    className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded cursor-pointer"
                  />
                  <label
                    htmlFor="deep"
                    className="ml-3 block text-sm font-medium text-gray-900"
                  >
                    Deep crawl (follow links)
                  </label>
                  <div className="ml-auto">
                    <span
                      className={`inline-flex px-2 py-1 text-xs font-medium rounded-full ${
                        deep
                          ? "bg-blue-100 text-blue-800"
                          : "bg-gray-100 text-gray-600"
                      }`}
                    >
                      {deep ? "ON" : "OFF"}
                    </span>
                  </div>
                </div>

                {deep && (
                  <div>
                    <label
                      htmlFor="maxPages"
                      className="block text-sm font-medium text-gray-700 mb-2"
                    >
                      Max Pages to Crawl
                    </label>
                    <input
                      id="maxPages"
                      type="number"
                      min="1"
                      max="2000"
                      value={maxPages}
                      onChange={(e) => setMaxPages(Number(e.target.value))}
                      className="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                    />
                    <p className="text-xs text-gray-600 mt-1">
                      Limit the number of pages to crawl (1-2000)
                    </p>
                  </div>
                )}

                <button
                  type="submit"
                  disabled={loading}
                  className="w-full cursor-pointer bg-gradient-to-r from-blue-600 to-purple-600 text-white rounded-lg px-4 py-4 font-semibold hover:from-blue-700 hover:to-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition-all duration-200 flex items-center justify-center shadow-md hover:shadow-lg transform hover:-translate-y-0.5"
                >
                  {loading ? (
                    <>
                      <div className="animate-spin rounded-full h-5 w-5 border-b-2 border-white mr-2"></div>
                      {deep ? "Crawling..." : "Scraping..."}
                    </>
                  ) : (
                    <>
                      <svg
                        className="w-5 h-5 mr-2"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          strokeLinecap="round"
                          strokeLinejoin="round"
                          strokeWidth={2}
                          d="M12 4v16m8-8H4"
                        />
                      </svg>
                      {deep ? "Start Crawling" : "Scrape Products"}
                    </>
                  )}
                </button>

                {/* Progress Indicator */}
                {loading && progress && (
                  <div className="mt-4 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4">
                    <div className="flex items-center justify-between mb-3">
                      <div className="flex items-center">
                        <div className="animate-pulse bg-blue-500 rounded-full p-1 mr-2">
                          <svg
                            className="w-4 h-4 text-white"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                          >
                            {progress.phase === "analyzing" && (
                              <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={2}
                                d="M9 5H7a2 2 0 00-2 2v6a2 2 0 002 2h6a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
                              />
                            )}
                            {progress.phase === "scraping" && (
                              <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={2}
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                              />
                            )}
                            {progress.phase === "processing" && (
                              <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={2}
                                d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                              />
                            )}
                            {progress.phase === "complete" && (
                              <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={2}
                                d="M5 13l4 4L19 7"
                              />
                            )}
                          </svg>
                        </div>
                        <span className="font-medium text-blue-900 capitalize">
                          {progress.phase}
                        </span>
                      </div>
                      <span className="text-sm text-blue-700 font-mono">
                        {progress.elapsed}s
                      </span>
                    </div>
                    <p className="text-sm text-blue-800 mb-3">
                      {progress.message}
                    </p>

                    {/* Progress Bar */}
                    <div className="w-full bg-blue-100 rounded-full h-2">
                      <div
                        className="bg-gradient-to-r from-blue-600 to-indigo-600 h-2 rounded-full transition-all duration-500 animate-pulse"
                        style={{
                          width:
                            progress.phase === "analyzing"
                              ? "25%"
                              : progress.phase === "scraping"
                              ? "60%"
                              : progress.phase === "processing"
                              ? "85%"
                              : "100%",
                        }}
                      />
                    </div>
                  </div>
                )}
              </form>

              {/* Status Messages */}
              {error && (
                <div className="mt-6 bg-gradient-to-r from-red-50 to-pink-50 border border-red-200 rounded-lg p-4 shadow-sm">
                  <div className="flex items-start">
                    <div className="flex-shrink-0">
                      <svg
                        className="w-5 h-5 text-red-600 mt-0.5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          strokeLinecap="round"
                          strokeLinejoin="round"
                          strokeWidth={2}
                          d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                      </svg>
                    </div>
                    <div className="ml-3">
                      <h3 className="text-sm font-medium text-red-800 mb-1">
                        Error
                      </h3>
                      <p className="text-sm text-red-700">{error}</p>
                    </div>
                  </div>
                </div>
              )}

              {result && (
                <div
                  className={`mt-6 border rounded-lg p-4 shadow-sm ${
                    result.success
                      ? "bg-gradient-to-r from-green-50 to-emerald-50 border-green-200"
                      : "bg-gradient-to-r from-red-50 to-pink-50 border-red-200"
                  }`}
                >
                  <div className="flex items-start">
                    <div className="flex-shrink-0">
                      <svg
                        className={`w-5 h-5 mt-0.5 ${
                          result.success ? "text-green-600" : "text-red-600"
                        }`}
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        {result.success ? (
                          <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth={2}
                            d="M5 13l4 4L19 7"
                          />
                        ) : (
                          <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth={2}
                            d="M6 18L18 6M6 6l12 12"
                          />
                        )}
                      </svg>
                    </div>
                    <div className="ml-3">
                      <h3
                        className={`text-sm font-medium mb-1 ${
                          result.success ? "text-green-800" : "text-red-800"
                        }`}
                      >
                        {result.success ? "Success!" : "Failed"}
                      </h3>
                      <p
                        className={`text-sm ${
                          result.success ? "text-green-700" : "text-red-700"
                        }`}
                      >
                        {result.message}
                      </p>
                      {result.success && result.inserted && (
                        <div className="mt-2 text-sm text-green-700 font-medium">
                          ✨ {result.inserted} products{" "}
                          {result.inserted === 1 ? "was" : "were"} successfully
                          scraped
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              )}
            </div>
          </div>

          {/* Results */}
          <div className="lg:col-span-2">
            {scrapedProducts.length > 0 && (
              <div className="bg-white rounded-xl shadow-lg border border-gray-200 p-6">
                <div className="flex items-center justify-between mb-6">
                  <div className="flex items-center">
                    <div className="bg-gradient-to-r from-green-500 to-emerald-600 rounded-lg p-2 mr-3">
                      <svg
                        className="w-6 h-6 text-white"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          strokeLinecap="round"
                          strokeLinejoin="round"
                          strokeWidth={2}
                          d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                      </svg>
                    </div>
                    <h2 className="text-xl font-semibold text-gray-900">
                      Recently Scraped Products
                    </h2>
                  </div>
                  <span className="bg-gradient-to-r from-green-100 to-emerald-100 text-green-800 text-sm font-semibold px-4 py-2 rounded-full border border-green-200">
                    {scrapedProducts.length} products
                  </span>
                </div>

                <div className="grid sm:grid-cols-2 gap-6">
                  {scrapedProducts.map((product) => (
                    <ProductCard
                      key={product.id}
                      product={product}
                      showDescription={true}
                    />
                  ))}
                </div>

                <div className="mt-6 text-center">
                  <Link
                    href="/products"
                    className="inline-flex items-center px-4 py-2 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors"
                  >
                    View All Products
                    <svg
                      className="w-4 h-4 ml-2"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeWidth={2}
                        d="M13 7l5 5m0 0l-5 5m5-5H6"
                      />
                    </svg>
                  </Link>
                </div>
              </div>
            )}

            {/* Instructions */}
            {!result && !loading && (
              <div className="bg-gradient-to-br from-white to-blue-50 rounded-xl shadow-lg border border-blue-100 p-6">
                <div className="flex items-center mb-6">
                  <div className="bg-gradient-to-r from-blue-500 to-indigo-600 rounded-lg p-2 mr-3">
                    <svg
                      className="w-6 h-6 text-white"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeWidth={2}
                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                      />
                    </svg>
                  </div>
                  <h2 className="text-xl font-semibold text-gray-900">
                    How to Scrape Products
                  </h2>
                </div>

                <div className="space-y-4">
                  <div className="flex items-start">
                    <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
                      1
                    </div>
                    <div className="ml-4">
                      <h3 className="font-medium text-gray-900">
                        Enter a Product URL
                      </h3>
                      <p className="text-gray-600 text-sm mt-1">
                        Paste a URL from an eCommerce site. It can be a single
                        product page or a category page.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start">
                    <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
                      2
                    </div>
                    <div className="ml-4">
                      <h3 className="font-medium text-gray-900">
                        Choose Scraping Mode
                      </h3>
                      <p className="text-gray-600 text-sm mt-1">
                        For single products, leave Deep crawl unchecked. For
                        category pages, enable it to follow product links.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start">
                    <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
                      3
                    </div>
                    <div className="ml-4">
                      <h3 className="font-medium text-gray-900">
                        Start Scraping
                      </h3>
                      <p className="text-gray-600 text-sm mt-1">
                        Click the scrape button and wait. Scraped products will
                        appear below and be saved to your database.
                      </p>
                    </div>
                  </div>
                </div>

                <div className="mt-6 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4">
                  <h4 className="font-semibold text-blue-900 mb-3 flex items-center">
                    <span className="text-xl mr-2">💡</span>
                    Try these test URLs:
                  </h4>
                  <div className="space-y-2 text-sm">
                    <div>
                      <strong className="text-gray-900">
                        Laptop Category:
                      </strong>
                      <button
                        onClick={() =>
                          handleUrlChange(
                            "https://webscraper.io/test-sites/e-commerce/allinone/computers/laptops"
                          )
                        }
                        className="ml-2 text-blue-600 hover:text-blue-800 underline cursor-pointer flex"
                      >
                        webscraper.io/test-sites/e-commerce/allinone/computers/laptops
                        <svg
                          className="w-4 h-4 ml-2"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth={2}
                            d="M13 7l5 5m0 0l-5 5m5-5H6"
                          />
                        </svg>
                      </button>
                    </div>
                    <div>
                      <strong className="text-gray-900">Single Product:</strong>
                      <button
                        onClick={() =>
                          handleUrlChange(
                            "https://webscraper.io/test-sites/e-commerce/allinone/product/60"
                          )
                        }
                        className="ml-2 text-blue-600 hover:text-blue-800 underline cursor-pointer flex"
                      >
                        https://webscraper.io/test-sites/e-commerce/allinone/product/60
                        <svg
                          className="w-4 h-4 ml-2"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth={2}
                            d="M13 7l5 5m0 0l-5 5m5-5H6"
                          />
                        </svg>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
