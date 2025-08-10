"use client";

import { useState, useEffect, useCallback } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import ProductCard from "@/components/ProductCard";
import ProductFilters from "@/components/ProductFilters";
import Pagination from "@/components/Pagination";
import { Product, ApiResponse, PaginationParams, PaginationInfo } from "@/types/product";
import { fetchProductsClient } from "@/lib/api";

interface ProductsClientProps {
  initialProducts: Product[];
  initialPagination: PaginationInfo | null;
  initialParams: PaginationParams;
}

export default function ProductsClient({ 
  initialProducts, 
  initialPagination, 
  initialParams 
}: ProductsClientProps) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const [products, setProducts] = useState<Product[]>(initialProducts);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [lastUpdated, setLastUpdated] = useState<Date | null>(null);
  const [pagination, setPagination] = useState<PaginationInfo | null>(initialPagination);
  const [params, setParams] = useState<PaginationParams>(initialParams);

  // Set initial timestamp only on client side to avoid hydration mismatch
  useEffect(() => {
    setLastUpdated(new Date());
  }, []);

  const fetchProducts = useCallback(async (fetchParams = params, showLoading = false) => {
    try {
      setError(null);
      if (showLoading) {
        setLoading(true);
      }
      
      const result: ApiResponse<Product[]> = await fetchProductsClient(fetchParams);
      
      setProducts(result.data);
      setPagination(result.pagination || null);
      setLastUpdated(new Date());
    } catch (err) {
      setError("Failed to fetch products. Please try again later.");
      console.error("Error fetching products:", err);
    } finally {
      setLoading(false);
    }
  }, [params]);

  // Fetch when params change (but not on initial mount since we have SSR data)
  useEffect(() => {
    // Only fetch if params have changed from initial
    if (JSON.stringify(params) !== JSON.stringify(initialParams)) {
      fetchProducts(params, true);
    }
  }, [params, initialParams, fetchProducts]);

  // Auto-refresh every 30 seconds (but don't change page/filters)
  useEffect(() => {
    const interval = setInterval(() => {
      fetchProducts(params, false);
    }, 30000);

    return () => clearInterval(interval);
  }, [fetchProducts, params]);

  // Update URL when params change for better SEO and bookmarking
  const updateURL = useCallback((newParams: PaginationParams) => {
    const url = new URL(window.location.href);
    
    // Clear existing search params
    url.search = '';
    
    // Add new params
    Object.entries(newParams).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') {
        url.searchParams.set(key, value.toString());
      }
    });
    
    // Update URL without causing a page refresh
    router.push(url.pathname + url.search, { scroll: false });
  }, [router]);

  const handleParamsChange = (newParams: PaginationParams) => {
    setParams(newParams);
    updateURL(newParams);
  };

  const handlePageChange = (page: number) => {
    const newParams = { ...params, page };
    setParams(newParams);
    updateURL(newParams);
  };

  const handleRefresh = () => {
    fetchProducts(params, true);
  };

  return (
    <>
      {/* Header */}
      <div className="bg-white shadow-sm">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div className="flex items-center justify-between">
            <div>
              <div className="flex items-center space-x-4 mb-2">
                <h1 className="text-3xl font-bold text-gray-900">Products</h1>
                <Link
                  href="/scrape"
                  className="inline-flex items-center px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors"
                >
                  <svg className="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                  </svg>
                  Scrape New Products
                </Link>
              </div>
              <p className="text-gray-600">
                Scraped products from various eCommerce sites
              </p>
            </div>

            <div className="flex items-center space-x-4">
              <div className="flex items-center space-x-2 text-sm text-gray-500">
                <div className="w-2 h-2 bg-green-500 rounded-full animate-pulse"></div>
                <span>Auto-refresh: {lastUpdated ? lastUpdated.toLocaleTimeString() : 'Ready'}</span>
              </div>
              <button
                onClick={handleRefresh}
                disabled={loading}
                className="bg-blue-600 cursor-pointer text-white px-4 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors duration-200"
              >
                {loading ? (
                  <div className="flex items-center">
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-white mr-2"></div>
                    Refreshing...
                  </div>
                ) : (
                  "Refresh"
                )}
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* Content */}
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {error && (
          <div className="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
            <div className="flex items-center">
              <svg
                className="w-5 h-5 text-red-600 mr-2"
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
              <span className="text-red-800">{error}</span>
            </div>
          </div>
        )}

        {/* Filters */}
        <ProductFilters
          params={params}
          onParamsChange={handleParamsChange}
          totalResults={pagination?.total}
        />

        {products?.length === 0 && !loading ? (
          <div className="text-center py-16">
            <svg
              className="w-16 h-16 text-gray-400 mx-auto mb-4"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeWidth={2}
                d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
              />
            </svg>
            <h3 className="text-xl font-semibold text-gray-600 mb-2">
              {params.search ? 'No products match your search' : 'No products found'}
            </h3>
            <p className="text-gray-500 mb-4">
              {params.search 
                ? 'Try adjusting your search terms or filters'
                : 'Products will appear here once they are scraped from eCommerce sites.'
              }
            </p>
            <Link
              href="/scrape"
              className="inline-flex items-center px-4 py-2 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors"
            >
              <svg className="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
              </svg>
              Scrape Your First Products
            </Link>
          </div>
        ) : (
          <>
            {/* Products Grid */}
            <div className="bg-white rounded-lg shadow-sm border border-gray-200">
              <div className="p-6">
                {loading && (
                  <div className="mb-4 text-center">
                    <div className="inline-flex items-center text-sm text-gray-600">
                      <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600 mr-2"></div>
                      Loading products...
                    </div>
                  </div>
                )}
                
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                  {products?.map((product) => (
                    <ProductCard key={product.id} product={product} />
                  ))}
                </div>
              </div>

              {/* Pagination */}
              {pagination && (
                <Pagination
                  pagination={pagination}
                  onPageChange={handlePageChange}
                />
              )}
            </div>
          </>
        )}
      </div>
    </>
  );
}