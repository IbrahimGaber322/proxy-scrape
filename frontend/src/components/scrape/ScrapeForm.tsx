"use client";

import { useState, useEffect } from "react";
import { ScrapeFormData } from "@/types/scrape";

interface ScrapeFormProps {
  onSubmit: (data: ScrapeFormData) => Promise<void>;
  loading: boolean;
  initialUrl?: string;
}

export default function ScrapeForm({ onSubmit, loading, initialUrl }: ScrapeFormProps) {
  const [url, setUrl] = useState("");
  const [deep, setDeep] = useState(false);
  const [maxPages, setMaxPages] = useState(100);
  const [urlSuggestion, setUrlSuggestion] = useState<string>("");

  useEffect(() => {
    if (initialUrl) {
      handleUrlChange(initialUrl);
    }
  }, [initialUrl]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    await onSubmit({ url, deep, maxPages });
  };

  const handleUrlChange = (newUrl: string) => {
    setUrl(newUrl);

    if (!newUrl.trim()) {
      setUrlSuggestion("");
      return;
    }

    const lowerUrl = newUrl.toLowerCase();

    // Check for category/listing patterns
    const categoryPatterns = [
      "category", "categories", "shop", "products", "collection",
      "collections", "browse", "search", "laptop", "computer", "phone"
    ];

    // Check for product patterns
    const productPatterns = [
      "product", "item", "/p/", "details", "-p-", "/dp/", "/pid/", "model"
    ];

    const hasCategory = categoryPatterns.some(pattern => lowerUrl.includes(pattern));
    const hasProduct = productPatterns.some(pattern => lowerUrl.includes(pattern));
    const hasNumericId = /\/\d+(?:\/|$)/.test(lowerUrl);

    if (hasCategory && !hasProduct) {
      setUrlSuggestion("🔍 This looks like a category page - Deep crawl recommended");
      setDeep(true);
    } else if (hasProduct || hasNumericId) {
      setUrlSuggestion("📦 This looks like a single product page - Deep crawl not needed");
      setDeep(false);
    } else {
      setUrlSuggestion("❓ URL type unclear - Deep crawl will be auto-detected");
    }
  };

  return (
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
              className="w-full text-black border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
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
      </form>
    </div>
  );
}