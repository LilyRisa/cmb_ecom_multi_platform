export type Platform = 'tiktok' | 'shopee' | 'lazada' | 'amazon' | 'tiki';

export type MappingStatus = 'active' | 'inactive' | 'syncing' | 'error';

export type MatchType = 'exact_sku' | 'similar_name' | 'manual' | 'barcode';

export interface ProductPlatformMapping {
  id: number;
  tenant_id: number;
  product_variant_id: number;
  platform: Platform;
  platform_product_id?: string;
  platform_variant_id?: string;
  platform_sku?: string;
  platform_product_name?: string;
  platform_image_url?: string;
  platform_price?: number;
  platform_stock?: number;
  status: MappingStatus;
  error_message?: string;
  last_synced_at?: string;
  match_type?: MatchType;
  match_confidence?: number;
  platform_data?: Record<string, any>;
  settings?: Record<string, any>;
  product_variant?: ProductVariant;
  created_at: string;
  updated_at: string;
}

export interface ProductVariant {
  id: number;
  sku: string;
  name: string;
  product_name?: string;
  product?: {
    id: number;
    name: string;
  };
}

export interface MappingStats {
  total: number;
  active: number;
  errors: number;
  by_platform: Record<Platform, number>;
}

export interface ProductPlatformMappingListResponse {
  data: ProductPlatformMapping[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface AutoMatchRequest {
  platform: Platform;
  products: {
    variant_id: string;
    sku?: string;
    name?: string;
  }[];
  match_type?: 'sku' | 'name' | 'barcode';
  min_confidence?: number;
}

export interface AutoMatchResponse {
  total: number;
  matched: number;
  unmatched: number;
  errors: { product: string; error: string }[];
}

export const PLATFORM_LABELS: Record<Platform, string> = {
  tiktok: 'TikTok Shop',
  shopee: 'Shopee',
  lazada: 'Lazada',
  amazon: 'Amazon',
  tiki: 'Tiki',
};

export const MAPPING_STATUS_LABELS: Record<MappingStatus, string> = {
  active: 'Đang hoạt động',
  inactive: 'Không hoạt động',
  syncing: 'Đang đồng bộ',
  error: 'Lỗi',
};

export const MATCH_TYPE_LABELS: Record<MatchType, string> = {
  exact_sku: 'Ghép theo SKU trùng khớp',
  similar_name: 'Ghép theo tên tương tự',
  manual: 'Ghép thủ công',
  barcode: 'Ghép theo mã vạch',
};
