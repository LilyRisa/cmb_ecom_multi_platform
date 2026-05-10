import api from '@/api/client';

export interface OrderStats {
  total: number;
  today: number;
  this_week: number;
  this_month: number;
  last_month: number;
  growth_percent: number;
  pending: number;
  processing: number;
  shipped: number;
  delivered: number;
  cancelled: number;
}

export interface RevenueStats {
  total: number;
  today: number;
  this_week: number;
  this_month: number;
  last_month: number;
  growth_percent: number;
}

export interface ProductStats {
  total: number;
  active: number;
}

export interface InventoryAlert {
  id: number;
  variant_id: number;
  sku?: string;
  product_name: string;
  quantity: number;
  min_stock_level: number;
}

export interface InventoryAlerts {
  count: number;
  items: InventoryAlert[];
}

export interface RecentOrder {
  id: number;
  order_number: string;
  customer_name?: string;
  total_amount: number;
  status: string;
  source: string;
  store?: {
    id: number;
    name: string;
    type: string;
  } | null;
  created_at: string;
}

export interface ChannelStats {
  source: string;
  label: string;
  orders: number;
  revenue: number;
}

export interface RevenueTrend {
  date: string;
  label: string;
  revenue: number;
}

export interface StoreSummary {
  id: number;
  name: string;
  platform: string;
  is_connected: boolean;
  orders_count: number;
  revenue: number;
}

export interface DashboardData {
  orders: OrderStats;
  revenue: RevenueStats;
  products: ProductStats;
  inventory_alerts: InventoryAlerts;
  recent_orders: RecentOrder[];
  orders_by_channel: ChannelStats[];
  revenue_trend: RevenueTrend[];
  stores: StoreSummary[];
}

export const dashboardApi = {
  index: async (): Promise<DashboardData> => {
    const response = await api.get<{ success: boolean; data: DashboardData }>('/dashboard');
    return response.data.data;
  },
};

export default dashboardApi;
