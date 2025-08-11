"use client";

import { useState } from "react";
import { Product } from "@/types/product";
import { ScrapeResult, ProgressState, ScrapeFormData } from "@/types/scrape";
import ScrapeHeader from "@/components/scrape/ScrapeHeader";
import ScrapeForm from "@/components/scrape/ScrapeForm";
import ProgressIndicator from "@/components/scrape/ProgressIndicator";
import StatusMessage from "@/components/scrape/StatusMessage";
import ScrapedResults from "@/components/scrape/ScrapedResults";
import ScrapeInstructions from "@/components/scrape/ScrapeInstructions";

export default function ScrapePage() {
  const [loading, setLoading] = useState(false);
  const [progress, setProgress] = useState<ProgressState | null>(null);
  const [result, setResult] = useState<ScrapeResult | null>(null);
  const [scrapedProducts, setScrapedProducts] = useState<Product[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [selectedUrl, setSelectedUrl] = useState<string>("");

  const handleSubmit = async (formData: ScrapeFormData) => {
    setLoading(true);
    setResult(null);
    setScrapedProducts([]);
    setError(null);
    setProgress(null);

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
          message: formData.deep
            ? `Crawling pages and extracting products... (${Math.min(
                elapsed - 2,
                formData.maxPages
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
      const controller = new AbortController();
      const timeoutId = setTimeout(
        () => controller.abort(),
        formData.deep ? 300000 : 60000
      );

      const response = await fetch("http://localhost:8000/api/scrape", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          url: formData.url,
          deep: formData.deep,
          maxPages: formData.deep ? formData.maxPages : undefined,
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

        await fetchLatestProducts();
      }
    } catch (err) {
      if (err instanceof Error) {
        if (err.name === "AbortError") {
          setError(
            "Request timed out. Please try again with fewer pages or a simpler URL."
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
          const recentCutoff = Date.now() - 5 * 60 * 1000;
          const recentProducts = data.data.filter((product: Product) => {
            return new Date(product.created_at).getTime() > recentCutoff;
          });
          setScrapedProducts(recentProducts.slice(0, 12));
        }
      }
    } catch (err) {
      console.error("Failed to fetch latest products:", err);
    }
  };

  const handleUrlSelect = (url: string) => {
    setSelectedUrl(url);
  };

  return (
    <div className="min-h-screen bg-gray-50">
      <ScrapeHeader />

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="grid lg:grid-cols-3 gap-8">
          {/* Scrape Form */}
          <div className="lg:col-span-1">
            <ScrapeForm onSubmit={handleSubmit} loading={loading} initialUrl={selectedUrl} />
            
            {/* Progress Indicator */}
            {loading && progress && <ProgressIndicator progress={progress} />}
            
            {/* Status Messages */}
            <StatusMessage result={result} error={error} />
          </div>

          {/* Results */}
          <div className="lg:col-span-2">
            <ScrapedResults products={scrapedProducts} />

            {/* Instructions */}
            {!result && !loading && (
              <ScrapeInstructions onUrlSelect={handleUrlSelect} />
            )}
          </div>
        </div>
      </div>
    </div>
  );
}