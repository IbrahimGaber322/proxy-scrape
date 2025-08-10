export interface Product {
  id: number;
  title: string;
  price: number;
  image_url?: string;
  url?: string;
  description?: string;
  stars?: number;
  reviews?: Review[];
  created_at: string;
  updated_at: string;
}

export interface Review {
  author: string;
  rating: number;
  text: string;
}

export interface ApiResponse<T> {
  success: boolean;
  data: T;
  message: string;
  pagination?: PaginationInfo;
}

export interface PaginationInfo {
  current_page: number;
  total: number;
  per_page: number;
  last_page: number;
  from: number | null;
  to: number | null;
}

export interface PaginationParams {
  page?: number;
  per_page?: number;
  sort_by?: 'title' | 'price' | 'stars' | 'created_at';
  sort_order?: 'asc' | 'desc';
  search?: string;
}
