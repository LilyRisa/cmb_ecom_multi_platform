import api from '@/api/client';
import { ApiResponse } from '@/types/order';

export interface StoreConnection {
  id: number;
  status: string;
  shop_name?: string;
  connected_at?: string;
}

export interface Store {
  id: number;
  name: string;
  platform: 'tiktok' | 'shopee' | 'lazada' | 'manual';
  status: 'connected' | 'disconnected' | 'syncing' | 'error';
  is_active: boolean;
  is_connected: boolean;
  last_sync_at?: string;
  orders_count: number;
  revenue: number;
  connection?: StoreConnection | null;
  created_at: string;
  updated_at: string;
}

export interface ConnectResponse {
  success: boolean;
  data?: {
    auth_url: string;
    state: string;
  };
  message?: string;
}

export const storeApi = {
  list: async (): Promise<Store[]> => {
    const response = await api.get<{ success: boolean; data: Store[] }>('/stores');
    return response.data.data;
  },

  create: async (data: { name: string; platform: string }): Promise<Store> => {
    const response = await api.post<{ success: boolean; data: Store }>('/stores', data);
    return response.data.data;
  },

  show: async (id: number): Promise<Store> => {
    const response = await api.get<{ success: boolean; data: Store }>(`/stores/${id}`);
    return response.data.data;
  },

  update: async (id: number, data: { name?: string; is_active?: boolean }): Promise<Store> => {
    const response = await api.put<{ success: boolean; data: Store }>(`/stores/${id}`, data);
    return response.data.data;
  },

  delete: async (id: number): Promise<void> => {
    await api.delete(`/stores/${id}`);
  },

  connect: async (id: number): Promise<ConnectResponse> => {
    const response = await api.post<ConnectResponse>(`/stores/${id}/connect`);
    return response.data;
  },

  disconnect: async (id: number): Promise<void> => {
    await api.post(`/stores/${id}/disconnect`);
  },

  sync: async (id: number, type: 'orders' | 'products' | 'inventory' | 'all'): Promise<ApiResponse<any>> => {
    const response = await api.post<ApiResponse<any>>(`/stores/${id}/sync`, { type });
    return response.data;
  },
};

export default storeApi;
