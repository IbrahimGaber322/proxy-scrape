import { Suspense } from 'react';
import { Metadata } from 'next';
import ProductsClient from '@/components/ProductsClient';
import { fetchProducts } from '@/lib/api';
import { PaginationParams } from '@/types/product';

// Generate metadata for better SEO
export async function generateMetadata(): Promise<Metadata> {
  // Fetch initial data for meta tags
  const result = await fetchProducts({ per_page: 1 });
  const totalProducts = result.pagination?.total || 0;

  return {
    title: `Products - ${totalProducts} Scraped Products | ProxyScrape`,
    description: `Browse ${totalProducts} products scraped from various eCommerce sites. Find laptops, electronics, and more with real-time pricing and ratings.`,
    openGraph: {
      title: `${totalProducts} Scraped Products | ProxyScrape`,
      description: 'Browse products scraped from various eCommerce sites with real-time pricing and ratings.',
      type: 'website',
    },
  };
}

// Loading component for Suspense
function ProductsLoading() {
  return (
    <div className="min-h-screen bg-gray-50 flex items-center justify-center">
      <div className="text-center">
        <div className="animate-spin rounded-full h-16 w-16 border-b-2 border-blue-600 mx-auto mb-4"></div>
        <p className="text-gray-600">Loading products...</p>
      </div>
    </div>
  );
}

// Server component that handles SSR
async function ProductsServer({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  // Await search params first (Next.js 15 requirement)
  const searchParamsValue = await searchParams;
  
  // Parse search params into our PaginationParams type
  const params: PaginationParams = {
    page: searchParamsValue.page ? parseInt(searchParamsValue.page as string, 10) : 1,
    per_page: searchParamsValue.per_page ? parseInt(searchParamsValue.per_page as string, 10) : 20,
    sort_by: (searchParamsValue.sort_by as PaginationParams['sort_by']) || 'created_at',
    sort_order: (searchParamsValue.sort_order as PaginationParams['sort_order']) || 'desc',
    search: searchParamsValue.search as string || '',
  };

  // Fetch initial data server-side
  const result = await fetchProducts(params);

  return (
    <div className="min-h-screen bg-gray-50">
      <ProductsClient
        initialProducts={result.data}
        initialPagination={result.pagination || null}
        initialParams={params}
      />
    </div>
  );
}

// Main page component
export default async function ProductsPage({ 
  searchParams 
}: { 
  searchParams: Promise<Record<string, string | string[] | undefined>>
}) {
  return (
    <Suspense fallback={<ProductsLoading />}>
      <ProductsServer searchParams={searchParams} />
    </Suspense>
  );
}
