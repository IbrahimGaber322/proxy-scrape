import { Product, ApiResponse, PaginationParams } from '@/types/product';

// Server-side API URL (should be configurable via environment variables)
const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000/api';

export async function fetchProducts(params: PaginationParams = {}): Promise<ApiResponse<Product[]>> {
  const searchParams = new URLSearchParams();
  
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      searchParams.append(key, value.toString());
    }
  });
  
  const url = `${API_BASE_URL}/products?${searchParams.toString()}`;
  
  try {
    const response = await fetch(url, {
      // Add cache configuration for better performance
      next: {
        revalidate: 30, // Revalidate every 30 seconds
      },
    });
    
    if (!response.ok) {
      throw new Error(`HTTP ${response.status}: ${response.statusText}`);
    }
    
    const data: ApiResponse<Product[]> = await response.json();
    return data;
  } catch (error) {
    console.error('Failed to fetch products:', error);
    // Return empty result on error
    return {
      success: false,
      data: [],
      message: 'Failed to fetch products',
      pagination: {
        current_page: 1,
        total: 0,
        per_page: 20,
        last_page: 1,
        from: null,
        to: null,
      }
    };
  }
}

// Client-side only function (same as server but without Next.js caching)
export async function fetchProductsClient(params: PaginationParams = {}): Promise<ApiResponse<Product[]>> {
  const searchParams = new URLSearchParams();
  
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      searchParams.append(key, value.toString());
    }
  });
  
  const url = `${API_BASE_URL}/products?${searchParams.toString()}`;
  
  const response = await fetch(url);
  
  if (!response.ok) {
    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
  }
  
  return response.json();
}