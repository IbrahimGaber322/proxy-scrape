export interface Product {
  id: number;
  title: string;
  price: number;
  image_url?: string;
  created_at: string;
  updated_at: string;
}

export interface ApiResponse<T> {
  success: boolean;
  data: T;
  message: string;
}
