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

export default function ScrapePage() {
  const [url, setUrl] = useState("");
  const [deep, setDeep] = useState(false);
  const [maxPages, setMaxPages] = useState(100);
  const [loading, setLoading] = useState(false);
  const [result, setResult] = useState<ScrapeResult | null>(null);
  const [scrapedProducts, setScrapedProducts] = useState<Product[]>([]);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setResult(null);
    setScrapedProducts([]);
    setError(null);

    try {
      const response = await fetch("http://localhost:8000/api/scrape", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({ 
          url, 
          deep,
          maxPages: deep ? maxPages : undefined 
        }),
      });
      
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
      }

      const data: ScrapeResult = await response.json();
      setResult(data);

      if (data.success) {
        // Fetch the latest products to show what was just scraped
        await fetchLatestProducts();
      }
    } catch (err) {
      setError(
        err instanceof Error ? err.message : "An unexpected error occurred."
      );
    } finally {
      setLoading(false);
    }
  };

  const fetchLatestProducts = async () => {
    try {
      const response = await fetch("http://localhost:8000/api/products?per_page=20&sort_by=created_at&sort_order=desc");
      if (response.ok) {
        const data = await response.json();
        if (data.success) {
          // Show products from the last 5 minutes (likely the ones just scraped)
          const recentCutoff = Date.now() - (5 * 60 * 1000);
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

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <div className="bg-white shadow-sm">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div className="flex items-center justify-between">
            <div>
              <h1 className="text-3xl font-bold text-gray-900">Scrape Products</h1>
              <p className="text-gray-600 mt-1">
                Extract product data from eCommerce websites
              </p>
            </div>
            <Link
              href="/products"
              className="inline-flex items-center px-4 py-2 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors"
            >
              <svg className="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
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
                  <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                  </svg>
                </div>
                <h2 className="text-xl font-semibold text-gray-900">
                  Scraping Configuration
                </h2>
              </div>
              
              <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                  <label htmlFor="url" className="block text-sm font-medium text-gray-700 mb-2">
                    Product URL
                  </label>
                  <div className="relative">
                    <input
                      id="url"
                      type="url"
                      className="w-full text-black border border-gray-300 rounded-lg px-4 py-3 pl-10 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                      placeholder="https://example.com/product-page"
                      value={url}
                      onChange={(e) => setUrl(e.target.value)}
                      required
                    />
                    <svg className="absolute left-3 top-3.5 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                    </svg>
                  </div>
                  <p className="text-xs text-gray-600 mt-1">
                    Enter a product page or category URL to scrape
                  </p>
                </div>

                <div className="flex items-center p-3 bg-gray-50 rounded-lg border border-gray-200">
                  <input
                    id="deep"
                    type="checkbox"
                    checked={deep}
                    onChange={(e) => setDeep(e.target.checked)}
                    className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded cursor-pointer"
                  />
                  <label htmlFor="deep" className="ml-3 block text-sm font-medium text-gray-900">
                    Deep crawl (follow links)
                  </label>
                  <div className="ml-auto">
                    <span className={`inline-flex px-2 py-1 text-xs font-medium rounded-full ${
                      deep ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600'
                    }`}>
                      {deep ? 'ON' : 'OFF'}
                    </span>
                  </div>
                </div>

                {deep && (
                  <div>
                    <label htmlFor="maxPages" className="block text-sm font-medium text-gray-700 mb-2">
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
                      {deep ? 'Crawling...' : 'Scraping...'}
                    </>
                  ) : (
                    <>
                      <svg className="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                      </svg>
                      {deep ? 'Start Crawling' : 'Scrape Products'}
                    </>
                  )}
                </button>
              </form>

              {/* Status Messages */}
              {error && (
                <div className="mt-6 bg-gradient-to-r from-red-50 to-pink-50 border border-red-200 rounded-lg p-4 shadow-sm">
                  <div className="flex items-start">
                    <div className="flex-shrink-0">
                      <svg className="w-5 h-5 text-red-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                      </svg>
                    </div>
                    <div className="ml-3">
                      <h3 className="text-sm font-medium text-red-800 mb-1">Error</h3>
                      <p className="text-sm text-red-700">{error}</p>
                    </div>
                  </div>
                </div>
              )}

              {result && (
                <div className={`mt-6 border rounded-lg p-4 shadow-sm ${
                  result.success 
                    ? 'bg-gradient-to-r from-green-50 to-emerald-50 border-green-200' 
                    : 'bg-gradient-to-r from-red-50 to-pink-50 border-red-200'
                }`}>
                  <div className="flex items-start">
                    <div className="flex-shrink-0">
                      <svg 
                        className={`w-5 h-5 mt-0.5 ${
                          result.success ? 'text-green-600' : 'text-red-600'
                        }`} 
                        fill="none" 
                        stroke="currentColor" 
                        viewBox="0 0 24 24"
                      >
                        {result.success ? (
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                        ) : (
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                        )}
                      </svg>
                    </div>
                    <div className="ml-3">
                      <h3 className={`text-sm font-medium mb-1 ${
                        result.success ? 'text-green-800' : 'text-red-800'
                      }`}>
                        {result.success ? 'Success!' : 'Failed'}
                      </h3>
                      <p className={`text-sm ${
                        result.success ? 'text-green-700' : 'text-red-700'
                      }`}>
                        {result.message}
                      </p>
                      {result.success && result.inserted && (
                        <div className="mt-2 text-sm text-green-700 font-medium">
                          ✨ {result.inserted} products {result.inserted === 1 ? 'was' : 'were'} successfully scraped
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
                      <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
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
                    <svg className="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7l5 5m0 0l-5 5m5-5H6" />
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
                    <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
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
                      <h3 className="font-medium text-gray-900">Enter a Product URL</h3>
                      <p className="text-gray-600 text-sm mt-1">
                        Paste a URL from an eCommerce site. It can be a single product page or a category page.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start">
                    <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
                      2
                    </div>
                    <div className="ml-4">
                      <h3 className="font-medium text-gray-900">Choose Scraping Mode</h3>
                      <p className="text-gray-600 text-sm mt-1">
                        For single products, leave Deep crawl unchecked. For category pages, enable it to follow product links.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start">
                    <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
                      3
                    </div>
                    <div className="ml-4">
                      <h3 className="font-medium text-gray-900">Start Scraping</h3>
                      <p className="text-gray-600 text-sm mt-1">
                        Click the scrape button and wait. Scraped products will appear below and be saved to your database.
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
                      <strong className="text-gray-900">Laptop Category:</strong>
                      <button 
                        onClick={() => setUrl('https://webscraper.io/test-sites/e-commerce/allinone/computers/laptops')}
                        className="ml-2 text-blue-600 hover:text-blue-800 underline cursor-pointer flex"
                      >
                        webscraper.io/test-sites/e-commerce/allinone/computers/laptops
                        <svg className="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                      </button>
                    </div>
                    <div>
                      <strong className="text-gray-900">Single Product:</strong>
                      <button 
                        onClick={() => setUrl('https://webscraper.io/test-sites/e-commerce/allinone/product/60')}
                        className="ml-2 text-blue-600 hover:text-blue-800 underline cursor-pointer flex"
                      >
                        https://webscraper.io/test-sites/e-commerce/allinone/product/60
                        <svg className="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 7l5 5m0 0l-5 5m5-5H6" />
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
