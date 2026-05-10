import { useState, useCallback } from 'react';
import { orderApi } from '@/api/endpoints/order';
import {
  Order,
  OrderFilters,
  OrderListResponse,
  OrderStats,
  OrderStatus,
} from '@/types/order';

export function useOrders() {
  const [orders, setOrders] = useState<Order[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [pagination, setPagination] = useState({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  });

  const fetchOrders = useCallback(async (filters?: OrderFilters) => {
    setLoading(true);
    setError(null);
    try {
      const response = await orderApi.list({
        ...filters,
        page: filters?.page || pagination.current_page,
        per_page: filters?.per_page || pagination.per_page,
      });
      setOrders(response.data);
      setPagination(response.meta);
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to fetch orders');
    } finally {
      setLoading(false);
    }
  }, [pagination.current_page, pagination.per_page]);

  const fetchByStatus = useCallback(async (status: OrderStatus | 'all') => {
    return fetchOrders({ status });
  }, [fetchOrders]);

  const refreshOrders = useCallback(() => {
    return fetchOrders();
  }, [fetchOrders]);

  const updateOrderStatus = useCallback(async (id: number, status: string, notes?: string) => {
    setLoading(true);
    try {
      await orderApi.updateStatus(id, status, notes);
      await refreshOrders();
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to update order status');
      return false;
    } finally {
      setLoading(false);
    }
  }, [refreshOrders]);

  const cancelOrder = useCallback(async (id: number, reason: string) => {
    setLoading(true);
    try {
      await orderApi.cancel(id, reason);
      await refreshOrders();
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to cancel order');
      return false;
    } finally {
      setLoading(false);
    }
  }, [refreshOrders]);

  const setPage = useCallback((page: number) => {
    setPagination(prev => ({ ...prev, current_page: page }));
  }, []);

  return {
    orders,
    loading,
    error,
    pagination,
    fetchOrders,
    fetchByStatus,
    refreshOrders,
    updateOrderStatus,
    cancelOrder,
    setPage,
  };
}

export function useOrderDetail(orderId: number) {
  const [order, setOrder] = useState<Order | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const fetchOrder = useCallback(async () => {
    if (!orderId) return;
    setLoading(true);
    setError(null);
    try {
      const response = await orderApi.detail(orderId);
      setOrder(response.data);
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to fetch order');
    } finally {
      setLoading(false);
    }
  }, [orderId]);

  const updateStatus = useCallback(async (status: string, notes?: string) => {
    setLoading(true);
    try {
      const result = await orderApi.updateStatus(orderId, status, notes);
      setOrder(result);
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to update status');
      return false;
    } finally {
      setLoading(false);
    }
  }, [orderId]);

  const cancel = useCallback(async (reason: string) => {
    setLoading(true);
    try {
      await orderApi.cancel(orderId, reason);
      await fetchOrder();
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to cancel order');
      return false;
    } finally {
      setLoading(false);
    }
  }, [orderId, fetchOrder]);

  const addFulfillment = useCallback(async (trackingNumber: string, carrier?: string) => {
    setLoading(true);
    try {
      await orderApi.addFulfillment(orderId, { tracking_number: trackingNumber, carrier });
      await fetchOrder();
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to add fulfillment');
      return false;
    } finally {
      setLoading(false);
    }
  }, [orderId, fetchOrder]);

  return {
    order,
    loading,
    error,
    fetchOrder,
    updateStatus,
    cancel,
    addFulfillment,
  };
}

export function useOrderStats() {
  const [stats, setStats] = useState<OrderStats | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const fetchStats = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const response = await orderApi.getStats();
      setStats(response);
    } catch (err: any) {
      setError(err.response?.data?.message || 'Failed to fetch stats');
    } finally {
      setLoading(false);
    }
  }, []);

  return {
    stats,
    loading,
    error,
    fetchStats,
  };
}

export function useBulkActions() {
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const toggleSelect = useCallback((id: number) => {
    setSelectedIds(prev =>
      prev.includes(id) ? prev.filter(i => i !== id) : [...prev, id]
    );
  }, []);

  const toggleSelectAll = useCallback((allIds: number[]) => {
    setSelectedIds(prev =>
      prev.length === allIds.length ? [] : allIds
    );
  }, []);

  const clearSelection = useCallback(() => {
    setSelectedIds([]);
  }, []);

  const bulkUpdateStatus = useCallback(async (status: string) => {
    if (selectedIds.length === 0) return false;
    setLoading(true);
    setError(null);
    try {
      await orderApi.bulkUpdateStatus(selectedIds, status);
      clearSelection();
      return true;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to update orders');
      return false;
    } finally {
      setLoading(false);
    }
  }, [selectedIds, clearSelection]);

  const bulkPrintWaybill = useCallback(async () => {
    if (selectedIds.length === 0) return null;
    setLoading(true);
    setError(null);
    try {
      const blob = await orderApi.bulkPrintWaybill(selectedIds);
      return blob;
    } catch (err: any) {
      setError(err.response?.data?.error?.message || 'Failed to print waybills');
      return null;
    } finally {
      setLoading(false);
    }
  }, [selectedIds]);

  return {
    selectedIds,
    loading,
    error,
    toggleSelect,
    toggleSelectAll,
    clearSelection,
    bulkUpdateStatus,
    bulkPrintWaybill,
    isSelected: (id: number) => selectedIds.includes(id),
    hasSelection: selectedIds.length > 0,
    selectionCount: selectedIds.length,
  };
}
