import api from '@/api/client';

type TikTokStatus = {
  connected: boolean;
  last_sync?: string;
  order_sync?: {
    last_sync: string;
    orders_synced: number;
    status: string;
  };
  product_sync?: {
    last_sync: string;
    products_synced: number;
    status: string;
  };
  inventory_sync?: {
    last_sync: string;
    status: string;
  };
};

export interface TikTokSyncStatus {
  connected: boolean;
  last_sync?: string;
  order_sync?: {
    last_sync: string;
    orders_synced: number;
    status: string;
  };
  product_sync?: {
    last_sync: string;
    products_synced: number;
    status: string;
  };
  inventory_sync?: {
    last_sync: string;
    status: string;
  };
}

export interface TikTokShop {
  id: string;
  name: string;
  region: string;
  is_active: boolean;
}

export interface TikTokConnectResponse {
  success: boolean;
  data?: {
    auth_url: string;
    state: string;
  };
  message?: string;
}

export const tiktokApi = {
  auth: async (storeId?: number): Promise<TikTokConnectResponse> => {
    const params: Record<string, string | number> = {};
    if (storeId) params.store_id = storeId;
    const response = await api.get<{ success: boolean; data: { auth_url: string; state: string } }>('/tiktok/auth', { params });
    return { success: true, data: response.data.data };
  },

  getShops: async (storeId: number): Promise<TikTokShop[]> => {
    const response = await api.get<{ success: boolean; data: TikTokShop[] }>(`/tiktok/shops/${storeId}`);
    return response.data.data;
  },

  syncStatus: async (storeId: number): Promise<TikTokSyncStatus> => {
    const response = await api.get<{ success: boolean; data: TikTokStatus }>(`/tiktok/status/${storeId}`);
    return response.data.data;
  },

  sync: async (storeId: number, type: 'orders' | 'products' | 'inventory' | 'all'): Promise<void> => {
    await api.post(`/tiktok/sync/${storeId}`, { type });
  },

  testConnection: async (storeId: number): Promise<{ connected: boolean; connection_test?: any }> => {
    const response = await api.get<{ success: boolean; data: { connected: boolean; connection_test?: any } }>(`/tiktok/test/${storeId}`);
    return response.data.data;
  },

  refreshToken: async (storeId: number): Promise<boolean> => {
    const response = await api.post<{ success: boolean }>(`/tiktok/refresh/${storeId}`);
    return response.data.success;
  },

  disconnect: async (storeId: number): Promise<void> => {
    await api.post(`/tiktok/disconnect/${storeId}`);
  },
};

export default tiktokApi;
