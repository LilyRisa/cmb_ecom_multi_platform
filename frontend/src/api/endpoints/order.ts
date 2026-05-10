import api from '@/api/client';
import {
  Order,
  OrderFilters,
  OrderListResponse,
  OrderDetailResponse,
  OrderStats,
  OrderWorkflowDetail,
  ApiResponse,
} from '@/types/order';

export const orderApi = {
  list: async (params?: Record<string, any>): Promise<{ data: Order[]; meta: { current_page: number; last_page: number; per_page: number; total: number } }> => {
    const queryParams = new URLSearchParams();
    if (params) {
      Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== 'all' && value !== '') {
          queryParams.append(key, String(value));
        }
      });
    }
    const response = await api.get<any>(`/orders?${queryParams.toString()}`);
    const result = response.data;
    return {
      data: result.data || [],
      meta: {
        current_page: result.meta?.current_page ?? 1,
        last_page: result.meta?.last_page ?? 1,
        per_page: result.meta?.per_page ?? 20,
        total: result.meta?.total ?? 0,
      },
    };
  },

  detail: async (id: number): Promise<OrderDetailResponse> => {
    const response = await api.get<OrderDetailResponse>(`/orders/${id}`);
    return response.data;
  },

  create: async (data: Partial<Order>): Promise<ApiResponse<Order>> => {
    const response = await api.post<ApiResponse<Order>>('/orders', data);
    return response.data;
  },

  update: async (id: number, data: Partial<Order>): Promise<ApiResponse<Order>> => {
    const response = await api.put<ApiResponse<Order>>(`/orders/${id}`, data);
    return response.data;
  },

  updateStatus: async (id: number, status: string, notes?: string): Promise<Order> => {
    const response = await api.post<Order>(`/orders/${id}/status`, { status, notes });
    return response.data;
  },

  cancel: async (id: number, reason: string): Promise<boolean> => {
    const response = await api.post<{ success: boolean }>(`/orders/${id}/cancel`, { reason });
    return response.data.success;
  },

  addFulfillment: async (
    id: number,
    data: { tracking_number: string; carrier?: string }
  ): Promise<{ id: number; order_id: number; tracking_number: string; carrier: string; shipping_method: string; label_url: string; tracking_url: string }> => {
    const response = await api.post<{ success: boolean; data: { id: number; order_id: number; tracking_number: string; carrier: string; shipping_method: string; label_url: string; tracking_url: string } }>(`/orders/${id}/fulfillment`, data);
    return response.data.data;
  },

  getTimeline: async (id: number): Promise<ApiResponse<Order['status_history']>> => {
    const response = await api.get<ApiResponse<Order['status_history']>>(`/orders/${id}/timeline`);
    return response.data;
  },

  getStats: async (): Promise<OrderStats> => {
    const response = await api.get<{ success: boolean; data: OrderStats }>('/orders/stats');
    return response.data.data;
  },

  export: async (filters?: OrderFilters): Promise<Blob> => {
    const params = new URLSearchParams();
    if (filters) {
      Object.entries(filters).forEach(([key, value]) => {
        if (value !== undefined && value !== 'all') {
          params.append(key, String(value));
        }
      });
    }
    const response = await api.get(`/orders/export?${params.toString()}`, {
      responseType: 'blob',
    });
    return response.data;
  },

  bulkUpdateStatus: async (ids: number[], status: string): Promise<ApiResponse<{ updated: number }>> => {
    const response = await api.post<ApiResponse<{ updated: number }>>('/orders/bulk/status', {
      order_ids: ids,
      status,
    });
    return response.data;
  },

  bulkPrintWaybill: async (ids: number[]): Promise<Blob> => {
    const response = await api.post('/orders/bulk/print-waybill', { order_ids: ids }, {
      responseType: 'blob',
    });
    return response.data;
  },

  splitOrder: async (id: number, splitData: { items: { item_id: number; quantity: number }[] }): Promise<ApiResponse<Order[]>> => {
    const response = await api.post<ApiResponse<Order[]>>(`/orders/${id}/split`, splitData);
    return response.data;
  },

  syncFromStore: async (storeId: number, type: 'orders' | 'products' | 'inventory' | 'all' = 'orders'): Promise<ApiResponse<{ dispatched: boolean; type: string }>> => {
    const response = await api.post<ApiResponse<{ dispatched: boolean; type: string }>>(`/stores/${storeId}/sync`, { type });
    return response.data;
  },

  // ==================== ORDER WORKFLOW APIs ====================

  /**
   * Lấy chi tiết workflow của đơn hàng
   */
  getWorkflow: async (id: number): Promise<ApiResponse<OrderWorkflowDetail>> => {
    const response = await api.get<ApiResponse<OrderWorkflowDetail>>(`/orders/${id}/workflow`);
    return response.data;
  },

  /**
   * Bước 1: Xác nhận đơn hàng
   */
  workflowConfirm: async (id: number): Promise<ApiResponse<{ id: number; status: string; workflow_status: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string }>>(`/orders/${id}/workflow/confirm`);
    return response.data;
  },

  /**
   * Bước 2: Bắt đầu chuẩn bị hàng
   */
  workflowPrepare: async (id: number): Promise<ApiResponse<{ id: number; status: string; workflow_status: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string }>>(`/orders/${id}/workflow/prepare`);
    return response.data;
  },

  /**
   * Bước 3: Đánh dấu sẵn sàng in (bấm chuẩn bị hàng)
   */
  workflowReadyToPrint: async (id: number): Promise<ApiResponse<{ id: number; status: string; workflow_status: string; print_status: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string; print_status: string }>>(`/orders/${id}/workflow/ready-to-print`);
    return response.data;
  },

  /**
   * Bước 4: In đơn hàng
   */
  workflowPrint: async (id: number, data: { print_type: 'waybill' | 'invoice' | 'label' | 'picking_list'; printer_name?: string }): Promise<ApiResponse<{ print_log_id: number; status: string }>> => {
    const response = await api.post<ApiResponse<{ print_log_id: number; status: string }>>(`/orders/${id}/workflow/print`, data);
    return response.data;
  },

  /**
   * Bước 5: Giao hàng cho ĐVVC (quét đơn)
   */
  workflowHandOver: async (id: number, data: { tracking_number?: string; carrier?: string; carrier_id?: string; shipping_method?: string; notes?: string }): Promise<ApiResponse<{ id: number; status: string; workflow_status: string; handed_over_at: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string; handed_over_at: string }>>(`/orders/${id}/workflow/handover`, data);
    return response.data;
  },

  /**
   * Bước 6: Xác nhận ĐVVC đã lấy hàng
   */
  workflowConfirmPickup: async (id: number, trackingNumber?: string): Promise<ApiResponse<{ id: number; status: string; workflow_status: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string }>>(`/orders/${id}/workflow/confirm-pickup`, { tracking_number: trackingNumber });
    return response.data;
  },

  /**
   * Bước 7: Đang vận chuyển
   */
  workflowInTransit: async (id: number): Promise<ApiResponse<{ id: number; status: string; workflow_status: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string }>>(`/orders/${id}/workflow/in-transit`);
    return response.data;
  },

  /**
   * Bước 8: Xác nhận đã giao hàng
   */
  workflowDelivered: async (id: number): Promise<ApiResponse<{ id: number; status: string; workflow_status: string; delivered_at: string }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string; delivered_at: string }>>(`/orders/${id}/workflow/delivered`);
    return response.data;
  },

  /**
   * Bước 9: Giao hàng thất bại
   */
  workflowDeliveryFailed: async (id: number, reason: string): Promise<ApiResponse<{ id: number; status: string; workflow_status: string; delivery_attempts: number }>> => {
    const response = await api.post<ApiResponse<{ id: number; status: string; workflow_status: string; delivery_attempts: number }>>(`/orders/${id}/workflow/delivery-failed`, { reason });
    return response.data;
  },

  /**
   * Bulk: Đánh dấu nhiều đơn sẵn sàng in
   */
  bulkReadyToPrint: async (ids: number[]): Promise<ApiResponse<{ success: number; failed: number; errors: any[] }>> => {
    const response = await api.post<ApiResponse<{ success: number; failed: number; errors: any[] }>>('/orders/workflow/bulk-ready-to-print', { order_ids: ids });
    return response.data;
  },

  /**
   * Bulk: In nhiều đơn
   */
  bulkPrint: async (ids: number[], printType: 'waybill' | 'invoice' | 'label' | 'picking_list', printerName?: string): Promise<ApiResponse<{ success: number; failed: number; errors: any[] }>> => {
    const response = await api.post<ApiResponse<{ success: number; failed: number; errors: any[] }>>('/orders/workflow/bulk-print', {
      order_ids: ids,
      print_type: printType,
      printer_name: printerName,
    });
    return response.data;
  },
};

export default orderApi;
