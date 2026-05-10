import api from '@/api/client';
import {
  ProductPlatformMapping,
  MappingStats,
  ProductPlatformMappingListResponse,
  AutoMatchRequest,
  AutoMatchResponse,
  Platform,
  MappingStatus,
} from '@/types/product-mapping';
import { ApiResponse } from '@/types/order';

export const productMappingApi = {
  /**
   * Lấy danh sách mappings
   */
  list: async (params?: {
    platform?: Platform;
    status?: MappingStatus;
    search?: string;
    per_page?: number;
    page?: number;
  }): Promise<ProductPlatformMappingListResponse> => {
    const queryParams = new URLSearchParams();
    if (params?.platform) queryParams.append('platform', params.platform);
    if (params?.status) queryParams.append('status', params.status);
    if (params?.search) queryParams.append('search', params.search);
    if (params?.per_page) queryParams.append('per_page', String(params.per_page));
    if (params?.page) queryParams.append('page', String(params.page));

    const response = await api.get<ProductPlatformMappingListResponse>(`/product-mappings?${queryParams.toString()}`);
    return response.data;
  },

  /**
   * Lấy chi tiết một mapping
   */
  detail: async (id: number): Promise<ApiResponse<ProductPlatformMapping>> => {
    const response = await api.get<ApiResponse<ProductPlatformMapping>>(`/product-mappings/${id}`);
    return response.data;
  },

  /**
   * Tạo mapping mới
   */
  create: async (data: {
    product_variant_id: number;
    platform: Platform;
    platform_product_id?: string;
    platform_variant_id: string;
    platform_sku?: string;
    platform_product_name?: string;
    platform_price?: number;
    platform_stock?: number;
    settings?: Record<string, any>;
  }): Promise<ApiResponse<{ id: number }>> => {
    const response = await api.post<ApiResponse<{ id: number }>>('/product-mappings', data);
    return response.data;
  },

  /**
   * Cập nhật mapping
   */
  update: async (id: number, data: Partial<ProductPlatformMapping>): Promise<ApiResponse<{ id: number }>> => {
    const response = await api.put<ApiResponse<{ id: number }>>(`/product-mappings/${id}`, data);
    return response.data;
  },

  /**
   * Xóa mapping
   */
  delete: async (id: number): Promise<ApiResponse<void>> => {
    const response = await api.delete<ApiResponse<void>>(`/product-mappings/${id}`);
    return response.data;
  },

  /**
   * Tự động ghép nối sản phẩm
   */
  autoMatch: async (data: AutoMatchRequest): Promise<ApiResponse<AutoMatchResponse>> => {
    const response = await api.post<ApiResponse<AutoMatchResponse>>('/product-mappings/auto-match', data);
    return response.data;
  },

  /**
   * Lấy sản phẩm chưa được map
   */
  unmappedProducts: async (params?: {
    platform: Platform;
    per_page?: number;
    page?: number;
  }): Promise<{ data: any[]; meta: { current_page: number; last_page: number; per_page: number; total: number } }> => {
    const queryParams = new URLSearchParams();
    if (params?.platform) queryParams.append('platform', params.platform);
    if (params?.per_page) queryParams.append('per_page', String(params.per_page));
    if (params?.page) queryParams.append('page', String(params.page));

    const response = await api.get<{ data: any[]; meta: any }>(`/product-mappings/unmapped?${queryParams.toString()}`);
    return response.data;
  },

  /**
   * Lấy thống kê mapping
   */
  stats: async (): Promise<ApiResponse<MappingStats>> => {
    const response = await api.get<ApiResponse<MappingStats>>('/product-mappings/stats');
    return response.data;
  },

  /**
   * Đồng bộ stock lên platform
   */
  syncStock: async (id: number, stock: number): Promise<ApiResponse<{ success: boolean; platform_stock: number }>> => {
    const response = await api.post<ApiResponse<{ success: boolean; platform_stock: number }>>(`/product-mappings/${id}/sync-stock`, { stock });
    return response.data;
  },

  /**
   * Đồng bộ giá lên platform
   */
  syncPrice: async (id: number, price: number): Promise<ApiResponse<{ success: boolean; platform_price: number }>> => {
    const response = await api.post<ApiResponse<{ success: boolean; platform_price: number }>>(`/product-mappings/${id}/sync-price`, { price });
    return response.data;
  },

  /**
   * Lấy mappings theo variant ID
   */
  getByVariant: async (variantId: number): Promise<ApiResponse<{ id: number; platform: Platform; platform_label: string; platform_variant_id: string; platform_sku?: string; status: MappingStatus }[]>> => {
    const response = await api.get<ApiResponse<any[]>>(`/product-mappings/variant/${variantId}`);
    return response.data;
  },
};

export default productMappingApi;
