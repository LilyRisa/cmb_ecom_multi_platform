import React, { useState, useEffect, useCallback } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  Search,
  RefreshCw,
  Download,
  Printer,
  MoreHorizontal,
  Eye,
  Package,
  CheckCircle,
  XCircle,
  Truck,
  Clock,
  X,
  ShoppingBag,
  PackageCheck,
  AlertTriangle,
} from 'lucide-react';
import { PageContainer, Card } from '@/components/layout';
import { Button, Badge, Modal } from '@/components/common';
import { OrderStatusBadge, PaymentBadge, SourceBadge } from '@/components/orders/OrderBadge';
import { OrderStatusModal } from '@/components/orders/OrderStatusModal';
import { OrderCancelModal } from '@/components/orders/OrderCancelModal';
import { OrderDetailDrawer } from '@/components/orders/OrderDetailDrawer';
import { BulkActionsBar } from '@/components/orders/BulkActionsBar';
import { orderApi } from '@/api/endpoints/order';
import { storeApi, Store } from '@/api/endpoints/store';
import {
  Order,
  OrderStatus,
  OrderStats,
  ORDER_STATUS_LABELS,
} from '@/types/order';

interface OrderFiltersState {
  source: string;
  date_from: string;
  date_to: string;
  store_id: string;
  store_ids: number[];
  min_amount: string;
  max_amount: string;
  is_cod: string;
  print_status: 'all' | 'printed' | 'unprinted';
  sku: string;
  sku_match_type: 'exact' | 'similar';
  product_name: string;
  product_match_type: 'exact' | 'similar';
  carrier: string;
  carriers: string[];
}

const STATUS_TABS: { value: OrderStatus | 'all'; label: string; icon: React.ReactNode }[] = [
  { value: 'all', label: 'Tất cả', icon: <ShoppingBag size={16} /> },
  { value: 'pending', label: 'Chờ xử lý', icon: <Clock size={16} /> },
  { value: 'confirmed', label: 'Đã xác nhận', icon: <CheckCircle size={16} /> },
  { value: 'processing', label: 'Đang chuẩn bị', icon: <Package size={16} /> },
  { value: 'awaiting_print', label: 'Chờ in', icon: <Printer size={16} /> },
  { value: 'ready_to_ship', label: 'Sẵn sàng giao', icon: <PackageCheck size={16} /> },
  { value: 'picking_up', label: 'Chờ lấy hàng', icon: <Truck size={16} /> },
  { value: 'shipped', label: 'Đã giao ĐVVC', icon: <Truck size={16} /> },
  { value: 'in_transit', label: 'Đang vận chuyển', icon: <Truck size={16} /> },
  { value: 'delivered', label: 'Đã giao', icon: <CheckCircle size={16} /> },
  { value: 'cancelled', label: 'Đã hủy', icon: <XCircle size={16} /> },
];

const OrderListPage: React.FC = () => {
  const navigate = useNavigate();

  // State
  const [orders, setOrders] = useState<Order[]>([]);
  const [stats, setStats] = useState<OrderStats | null>(null);
  const [stores, setStores] = useState<Store[]>([]);
  const [loading, setLoading] = useState(true);
  const [syncing, setSyncing] = useState(false);
  const [syncStoreId, setSyncStoreId] = useState<number | null>(null);
  const [selectedTab, setSelectedTab] = useState<OrderStatus | 'all'>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedOrders, setSelectedOrders] = useState<number[]>([]);
  const [pagination, setPagination] = useState({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
  });

  // Modal states
  const [showStatusModal, setShowStatusModal] = useState(false);
  const [showCancelModal, setShowCancelModal] = useState(false);
  const [showDetailDrawer, setShowDetailDrawer] = useState(false);
  const [selectedOrderId, setSelectedOrderId] = useState<number | null>(null);
  const [storesLoading, setStoresLoading] = useState(false);

  // Print warning modal
  const [showPrintWarning, setShowPrintWarning] = useState(false);
  const [printWarningOrder, setPrintWarningOrder] = useState<Order | null>(null);

  // Filters state
  const [filters, setFilters] = useState<OrderFiltersState>({
    source: 'all',
    date_from: '',
    date_to: '',
    store_id: 'all',
    store_ids: [],
    min_amount: '',
    max_amount: '',
    is_cod: '',
    print_status: 'all',
    sku: '',
    sku_match_type: 'exact',
    product_name: '',
    product_match_type: 'exact',
    carrier: 'all',
    carriers: [],
  });

  // Show/hide additional filters
  const [showMoreFilters, setShowMoreFilters] = useState(false);

  const fetchOrders = useCallback(async () => {
    setLoading(true);
    try {
      const params: Record<string, any> = {
        page: pagination.current_page,
        per_page: pagination.per_page,
      };

      if (selectedTab !== 'all') {
        params.status = selectedTab;
      }
      if (searchQuery) {
        params.search = searchQuery;
      }
      if (filters.source !== 'all') {
        params.source = filters.source;
      }
      if (filters.date_from) {
        params.date_from = filters.date_from;
      }
      if (filters.date_to) {
        params.date_to = filters.date_to;
      }
      if (filters.store_id !== 'all') {
        params.store_id = filters.store_id;
      }
      if (filters.min_amount) {
        params.min_amount = filters.min_amount;
      }
      if (filters.max_amount) {
        params.max_amount = filters.max_amount;
      }
      if (filters.is_cod) {
        params.is_cod = filters.is_cod === 'true';
      }
      if (filters.print_status !== 'all') {
        params.print_status = filters.print_status;
      }
      if (filters.sku) {
        params.sku = filters.sku;
        params.sku_match_type = filters.sku_match_type;
      }
      if (filters.product_name) {
        params.product_name = filters.product_name;
        params.product_match_type = filters.product_match_type;
      }
      if (filters.carriers.length > 0) {
        params.carriers = filters.carriers.join(',');
      }

      const response = await orderApi.list(params);
      setOrders(response.data);
      setPagination(response.meta);
    } catch (error) {
      console.error('Failed to fetch orders:', error);
    } finally {
      setLoading(false);
    }
  }, [pagination.current_page, pagination.per_page, selectedTab, searchQuery, filters]);

  const fetchStats = useCallback(async () => {
    try {
      const statsData = await orderApi.getStats();
      setStats(statsData);
    } catch (error) {
      console.error('Failed to fetch stats:', error);
    }
  }, []);

  const fetchStores = useCallback(async () => {
    setStoresLoading(true);
    try {
      const storeList = await storeApi.list();
      setStores(storeList);
    } catch (error) {
      console.error('Failed to fetch stores:', error);
    } finally {
      setStoresLoading(false);
    }
  }, []);

  const handleSync = async () => {
    if (stores.length === 0) {
      await fetchStores();
    }
    const storeToSync = stores.find(s => s.platform === 'tiktok') || stores[0];
    if (!storeToSync) {
      console.error('No store available for sync');
      return;
    }
    setSyncStoreId(storeToSync.id);
    setSyncing(true);
    try {
      await storeApi.sync(storeToSync.id, 'orders');
      await fetchOrders();
      await fetchStats();
    } catch (error) {
      console.error('Failed to sync orders:', error);
    } finally {
      setSyncing(false);
      setSyncStoreId(null);
    }
  };

  const handleExport = async () => {
    try {
      const blob = await orderApi.export({ status: selectedTab === 'all' ? undefined : selectedTab });
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `orders-${selectedTab}-${new Date().toISOString().split('T')[0]}.xlsx`;
      a.click();
      window.URL.revokeObjectURL(url);
    } catch (error) {
      console.error('Failed to export orders:', error);
    }
  };

  useEffect(() => {
    fetchOrders();
    fetchStores();
  }, [fetchOrders, fetchStores]);

  useEffect(() => {
    fetchStats();
  }, [fetchStats]);

  // Selection handlers
  const toggleSelectAll = () => {
    if (selectedOrders.length === orders.length) {
      setSelectedOrders([]);
    } else {
      setSelectedOrders(orders.map((o) => o.id));
    }
  };

  const toggleSelect = (id: number) => {
    setSelectedOrders((prev) =>
      prev.includes(id) ? prev.filter((o) => o !== id) : [...prev, id]
    );
  };

  const openOrderDetail = (orderId: number) => {
    setSelectedOrderId(orderId);
    setShowDetailDrawer(true);
  };

  const handlePrintOrder = (order: Order) => {
    const printCount = order.print_logs?.filter(log => log.status === 'success').length || 0;

    if (printCount > 0) {
      setPrintWarningOrder(order);
      setShowPrintWarning(true);
    } else {
      executePrintOrder(order.id);
    }
  };

  const executePrintOrder = (orderId: number) => {
    console.log('Printing order:', orderId);
  };

  const formatPrice = (price: number, currency: string = 'VND') => {
    return new Intl.NumberFormat('vi-VN', {
      style: 'currency',
      currency: currency,
      minimumFractionDigits: 0,
    }).format(price);
  };

  const formatDate = (dateStr: string) => {
    return new Date(dateStr).toLocaleDateString('vi-VN', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  const getStatusCount = (status: OrderStatus | 'all') => {
    if (!stats) return 0;
    if (status === 'all') {
      return (
        stats.pending +
        stats.confirmed +
        stats.processing +
        stats.shipped +
        stats.delivered +
        stats.cancelled
      );
    }
    return stats[status] || 0;
  };

  const activeFiltersCount = [
    filters.source !== 'all',
    filters.date_from !== '',
    filters.date_to !== '',
    filters.store_id !== 'all',
    filters.min_amount !== '',
    filters.max_amount !== '',
    filters.is_cod !== '',
    filters.print_status !== 'all',
    filters.sku !== '',
    filters.product_name !== '',
    filters.carriers.length > 0,
  ].filter(Boolean).length;

  const getPrintCount = (order: Order) => {
    return order.print_logs?.filter(log => log.status === 'success').length || 0;
  };

  // Quick date filter handlers
  const setTodayFilter = () => {
    const today = new Date().toISOString().split('T')[0];
    setFilters(f => ({ ...f, date_from: today, date_to: today }));
  };

  const setYesterdayFilter = () => {
    const yesterday = new Date(Date.now() - 86400000).toISOString().split('T')[0];
    setFilters(f => ({ ...f, date_from: yesterday, date_to: yesterday }));
  };

  const resetFilters = () => {
    setFilters({
      source: 'all',
      date_from: '',
      date_to: '',
      store_id: 'all',
      store_ids: [],
      min_amount: '',
      max_amount: '',
      is_cod: '',
      print_status: 'all',
      sku: '',
      sku_match_type: 'exact',
      product_name: '',
      product_match_type: 'exact',
      carrier: 'all',
      carriers: [],
    });
  };

  return (
    <PageContainer
      title="Quản lý đơn hàng"
      subtitle="Theo dõi và xử lý đơn hàng từ các kênh bán hàng"
      breadcrumbs={[
        { label: 'Trang chủ', path: '/dashboard' },
        { label: 'Đơn hàng' },
      ]}
      actions={
        <>
          <Button
            variant="outline"
            size="sm"
            icon={<Download size={16} />}
            onClick={handleExport}
          >
            Xuất Excel
          </Button>
          <Button
            variant="outline"
            size="sm"
            icon={<RefreshCw size={16} className={syncing ? 'animate-spin' : ''} />}
            onClick={handleSync}
            disabled={syncing}
          >
            Đồng bộ
          </Button>
        </>
      }
    >
      <div className="p-4 space-y-4">
        {/* Stats Cards */}
        <div className="grid grid-cols-7 gap-2">
          {STATUS_TABS.map((tab) => (
            <button
              key={tab.value}
              onClick={() => setSelectedTab(tab.value)}
              className={`p-3 rounded-lg border transition-all text-center ${
                selectedTab === tab.value
                  ? 'bg-blue-500 text-white border-blue-500 shadow-md'
                  : 'bg-white border-gray-200 hover:border-blue-300 hover:bg-blue-50'
              }`}
            >
              <div className="flex items-center justify-center gap-1.5 mb-1">
                <span className={selectedTab === tab.value ? 'text-white' : 'text-gray-400'}>
                  {tab.icon}
                </span>
                <span className={`text-lg font-bold ${
                  selectedTab === tab.value ? 'text-white' : 'text-gray-900'
                }`}>
                  {getStatusCount(tab.value)}
                </span>
              </div>
              <span className={`text-xs ${
                selectedTab === tab.value ? 'text-blue-100' : 'text-gray-500'
              }`}>
                {tab.label}
              </span>
            </button>
          ))}
        </div>

        {/* Search and Filters Bar - Inline Design */}
        <Card padding="md">
          <div className="space-y-3">
            {/* Row 1: Main filters */}
            <div className="flex items-center gap-3 flex-wrap">
              {/* Search */}
              <div className="flex-1 min-w-[280px] relative">
                <Search
                  size={18}
                  className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                />
                <input
                  type="text"
                  placeholder="Tìm kiếm theo mã đơn, tên khách hàng, số điện thoại..."
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                />
                {searchQuery && (
                  <button
                    onClick={() => setSearchQuery('')}
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                  >
                    <X size={16} />
                  </button>
                )}
              </div>

              {/* Quick Date Buttons */}
              <div className="flex items-center gap-1 flex-shrink-0">
                <button
                  onClick={setTodayFilter}
                  className={`px-3 py-2 text-xs font-medium rounded-lg transition-colors ${
                    filters.date_from === new Date().toISOString().split('T')[0]
                      ? 'bg-blue-500 text-white'
                      : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                  }`}
                >
                  Hôm nay
                </button>
                <button
                  onClick={setYesterdayFilter}
                  className={`px-3 py-2 text-xs font-medium rounded-lg transition-colors ${
                    filters.date_from !== '' && 
                    filters.date_from === new Date(Date.now() - 86400000).toISOString().split('T')[0]
                      ? 'bg-blue-500 text-white'
                      : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                  }`}
                >
                  Hôm qua
                </button>
              </div>

              {/* Source Filter */}
              <select
                value={filters.source}
                onChange={(e) => setFilters({ ...filters, source: e.target.value })}
                className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white min-w-[140px]"
              >
                <option value="all">Tất cả kênh</option>
                <option value="tiktok">TikTok Shop</option>
                <option value="shopee">Shopee</option>
                <option value="lazada">Lazada</option>
                <option value="manual">Thủ công</option>
              </select>

              {/* Status Filter */}
              <select
                value={filters.print_status}
                onChange={(e) => setFilters({ ...filters, print_status: e.target.value as 'all' | 'printed' | 'unprinted' })}
                className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white min-w-[120px]"
              >
                <option value="all">Tất cả in</option>
                <option value="unprinted">Chưa in</option>
                <option value="printed">Đã in</option>
              </select>

              {/* Store Filter */}
              <select
                value={filters.store_id}
                onChange={(e) => setFilters({ ...filters, store_id: e.target.value })}
                disabled={storesLoading}
                className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white disabled:bg-gray-100 min-w-[140px]"
              >
                <option value="all">Tất cả cửa hàng</option>
                {stores.map((store) => (
                  <option key={store.id} value={String(store.id)}>
                    {store.name}
                  </option>
                ))}
              </select>

              {/* Payment Filter */}
              <select
                value={filters.is_cod}
                onChange={(e) => setFilters({ ...filters, is_cod: e.target.value })}
                className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white min-w-[120px]"
              >
                <option value="">Tất cả TT</option>
                <option value="true">COD</option>
                <option value="false">Đã thanh toán</option>
              </select>

              {/* Date Range */}
              <div className="flex items-center gap-1 bg-white border border-gray-300 rounded-lg px-2 flex-shrink-0">
                <input
                  type="date"
                  value={filters.date_from}
                  onChange={(e) => setFilters({ ...filters, date_from: e.target.value })}
                  className="px-2 py-2 text-sm focus:outline-none bg-transparent"
                  title="Từ ngày"
                />
                <span className="text-gray-400 text-sm">-</span>
                <input
                  type="date"
                  value={filters.date_to}
                  onChange={(e) => setFilters({ ...filters, date_to: e.target.value })}
                  className="px-2 py-2 text-sm focus:outline-none bg-transparent"
                  title="Đến ngày"
                />
              </div>

              {/* More Filters Toggle */}
              <Button
                variant={showMoreFilters ? 'primary' : 'outline'}
                size="sm"
                onClick={() => setShowMoreFilters(!showMoreFilters)}
              >
                {showMoreFilters ? 'Thu gọn' : 'Lọc thêm'}
                {activeFiltersCount > 0 && (
                  <span className="ml-1 px-1.5 py-0.5 bg-blue-500 text-white text-xs rounded-full">
                    {activeFiltersCount}
                  </span>
                )}
              </Button>
            </div>

            {/* Row 2: Additional filters (collapsible) */}
            {showMoreFilters && (
              <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 pt-3 border-t border-gray-200">
                {/* Min Amount */}
                <div>
                  <label className="block text-xs font-medium text-gray-500 mb-1">Tổng tiền từ</label>
                  <input
                    type="number"
                    value={filters.min_amount}
                    onChange={(e) => setFilters({ ...filters, min_amount: e.target.value })}
                    placeholder="Tối thiểu"
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>

                {/* Max Amount */}
                <div>
                  <label className="block text-xs font-medium text-gray-500 mb-1">Tổng tiền đến</label>
                  <input
                    type="number"
                    value={filters.max_amount}
                    onChange={(e) => setFilters({ ...filters, max_amount: e.target.value })}
                    placeholder="Tối đa"
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>

                {/* SKU */}
                <div>
                  <label className="block text-xs font-medium text-gray-500 mb-1">SKU</label>
                  <input
                    type="text"
                    value={filters.sku}
                    onChange={(e) => setFilters({ ...filters, sku: e.target.value })}
                    placeholder="Mã SKU..."
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>

                {/* Product Name */}
                <div>
                  <label className="block text-xs font-medium text-gray-500 mb-1">Tên sản phẩm</label>
                  <input
                    type="text"
                    value={filters.product_name}
                    onChange={(e) => setFilters({ ...filters, product_name: e.target.value })}
                    placeholder="Tên sản phẩm..."
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>

                {/* Carrier */}
                <div>
                  <label className="block text-xs font-medium text-gray-500 mb-1">ĐVVC</label>
                  <select
                    value={filters.carriers.length === 1 ? filters.carriers[0] : 'all'}
                    onChange={(e) => setFilters({
                      ...filters,
                      carriers: e.target.value === 'all' ? [] : [e.target.value]
                    })}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 bg-white"
                  >
                    <option value="all">Tất cả ĐVVC</option>
                    <option value="ghn">GHN</option>
                    <option value="ghtk">GHTK</option>
                    <option value="viettel_post">Viettel Post</option>
                    <option value="vnpost">VNPost</option>
                    <option value="ninja_van">Ninja Van</option>
                    <option value="jnt">J&T Express</option>
                    <option value="best_express">Best Express</option>
                  </select>
                </div>

                {/* Reset Button */}
                <div className="flex items-end">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={resetFilters}
                    className="w-full"
                  >
                    Đặt lại
                  </Button>
                </div>
              </div>
            )}

            {/* Active Filters Tags */}
            {activeFiltersCount > 0 && (
              <div className="flex flex-wrap gap-2 pt-2 border-t border-gray-100">
                {filters.source !== 'all' && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Kênh: {filters.source === 'tiktok' ? 'TikTok Shop' : filters.source}
                    <button onClick={() => setFilters({ ...filters, source: 'all' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.date_from && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Từ: {filters.date_from}
                    <button onClick={() => setFilters({ ...filters, date_from: '' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.date_to && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Đến: {filters.date_to}
                    <button onClick={() => setFilters({ ...filters, date_to: '' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.min_amount && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Từ tiền: {filters.min_amount}
                    <button onClick={() => setFilters({ ...filters, min_amount: '' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.max_amount && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Đến tiền: {filters.max_amount}
                    <button onClick={() => setFilters({ ...filters, max_amount: '' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.is_cod && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-md">
                    Thanh toán: {filters.is_cod === 'true' ? 'COD' : 'Online'}
                    <button onClick={() => setFilters({ ...filters, is_cod: '' })} className="hover:text-blue-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.print_status !== 'all' && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-purple-100 text-purple-700 text-xs rounded-md">
                    <Printer size={10} />
                    {filters.print_status === 'printed' ? 'Đã in' : 'Chưa in'}
                    <button onClick={() => setFilters({ ...filters, print_status: 'all' })} className="hover:text-purple-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.sku && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-green-100 text-green-700 text-xs rounded-md">
                    SKU: {filters.sku}
                    <button onClick={() => setFilters({ ...filters, sku: '' })} className="hover:text-green-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.product_name && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-green-100 text-green-700 text-xs rounded-md">
                    SP: {filters.product_name}
                    <button onClick={() => setFilters({ ...filters, product_name: '' })} className="hover:text-green-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                {filters.carriers.length > 0 && (
                  <span className="inline-flex items-center gap-1 px-2 py-1 bg-orange-100 text-orange-700 text-xs rounded-md">
                    <Truck size={10} />
                    {filters.carriers.length} ĐVVC
                    <button onClick={() => setFilters({ ...filters, carriers: [] })} className="hover:text-orange-900">
                      <X size={12} />
                    </button>
                  </span>
                )}
                <button
                  onClick={resetFilters}
                  className="text-xs text-red-500 hover:text-red-700 font-medium"
                >
                  Xóa tất cả
                </button>
              </div>
            )}
          </div>
        </Card>

        {/* Bulk Actions Bar */}
        {selectedOrders.length > 0 && (
          <BulkActionsBar
            selectedCount={selectedOrders.length}
            onClearSelection={() => setSelectedOrders([])}
            onPrintWaybill={async () => {
              try {
                const blob = await orderApi.bulkPrintWaybill(selectedOrders);
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'waybills.pdf';
                a.click();
                window.URL.revokeObjectURL(url);
              } catch (error) {
                console.error('Failed to print waybills:', error);
              }
            }}
            onUpdateStatus={() => setShowStatusModal(true)}
          />
        )}

        {/* Orders Table */}
        <Card padding="none">
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead className="bg-gray-50 border-b border-gray-200">
                <tr>
                  <th className="px-3 py-3 text-left">
                    <input
                      type="checkbox"
                      checked={selectedOrders.length === orders.length && orders.length > 0}
                      onChange={toggleSelectAll}
                      className="w-4 h-4 rounded border-gray-300 text-blue-500 focus:ring-blue-500"
                    />
                  </th>
                  <th className="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Mã đơn hàng
                  </th>
                  <th className="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Khách hàng
                  </th>
                  <th className="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Sản phẩm
                  </th>
                  <th className="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Tổng tiền
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Thanh toán
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Trạng thái
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Kênh
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    In
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Ngày đặt
                  </th>
                  <th className="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Thao tác
                  </th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-100">
                {loading ? (
                  <tr>
                    <td colSpan={11} className="px-3 py-8 text-center text-gray-500">
                      <RefreshCw size={24} className="animate-spin mx-auto mb-2" />
                      Đang tải...
                    </td>
                  </tr>
                ) : orders.length === 0 ? (
                  <tr>
                    <td colSpan={11} className="px-3 py-8 text-center text-gray-500">
                      Không có đơn hàng nào
                    </td>
                  </tr>
                ) : (
                  orders.map((order) => {
                    const printCount = getPrintCount(order);
                    return (
                      <tr
                        key={order.id}
                        className={`hover:bg-gray-50 transition-colors ${
                          selectedOrders.includes(order.id) ? 'bg-blue-50' : ''
                        }`}
                      >
                        <td className="px-3 py-3">
                          <input
                            type="checkbox"
                            checked={selectedOrders.includes(order.id)}
                            onChange={() => toggleSelect(order.id)}
                            className="w-4 h-4 rounded border-gray-300 text-blue-500 focus:ring-blue-500"
                          />
                        </td>
                        <td className="px-3 py-3">
                          <div>
                            <span className="font-medium text-blue-600 text-sm">
                              #{order.order_number}
                            </span>
                            {order.tiktok_data?.is_cod && (
                              <span className="ml-1 px-1.5 py-0.5 bg-orange-100 text-orange-700 text-xs rounded">
                                COD
                              </span>
                            )}
                          </div>
                          {order.external_order_id && (
                            <span className="text-xs text-gray-400">
                              {order.external_platform?.toUpperCase()}: {order.external_order_id}
                            </span>
                          )}
                        </td>
                        <td className="px-3 py-3">
                          <div className="text-sm font-medium text-gray-900">
                            {order.customer_name || 'N/A'}
                          </div>
                          <div className="text-xs text-gray-500">
                            {order.customer_phone || ''}
                          </div>
                        </td>
                        <td className="px-3 py-3">
                          <div className="text-sm text-gray-900">
                            {order.items?.length || 0} sản phẩm
                          </div>
                          {order.items && order.items[0] && (
                            <div className="text-xs text-gray-500 truncate max-w-[150px]">
                              {order.items[0].product_name}
                            </div>
                          )}
                        </td>
                        <td className="px-3 py-3 text-right">
                          <span className="font-medium text-gray-900">
                            {formatPrice(order.total_amount, order.currency)}
                          </span>
                        </td>
                        <td className="px-3 py-3 text-center">
                          <PaymentBadge isCod={order.tiktok_data?.is_cod || order.source === 'manual' && order.total_amount > 0} />
                        </td>
                        <td className="px-3 py-3 text-center">
                          <OrderStatusBadge status={order.status} />
                        </td>
                        <td className="px-3 py-3 text-center">
                          <SourceBadge source={order.source} />
                        </td>
                        <td className="px-3 py-3 text-center">
                          <button
                            onClick={() => handlePrintOrder(order)}
                            className={`inline-flex items-center gap-1 px-2 py-1 text-xs rounded transition-colors ${
                              printCount > 0
                                ? 'bg-amber-100 text-amber-700 hover:bg-amber-200'
                                : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                            }`}
                            title={printCount > 0 ? `Đã in ${printCount} lần` : 'Chưa in'}
                          >
                            <Printer size={12} />
                            {printCount > 0 ? (
                              <span className="font-medium">{printCount}x</span>
                            ) : (
                              <span>-</span>
                            )}
                          </button>
                        </td>
                        <td className="px-3 py-3 text-center">
                          <span className="text-sm text-gray-500">
                            {formatDate(order.order_date)}
                          </span>
                        </td>
                        <td className="px-3 py-3 text-center">
                          <div className="flex items-center justify-center gap-1">
                            <button
                              onClick={() => openOrderDetail(order.id)}
                              className="p-1.5 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded transition-colors"
                              title="Xem chi tiết"
                            >
                              <Eye size={16} />
                            </button>
                            <button
                              className="p-1.5 text-gray-500 hover:text-gray-700 hover:bg-gray-100 rounded transition-colors"
                              title="Thêm"
                            >
                              <MoreHorizontal size={16} />
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>

          {/* Pagination */}
          <div className="px-4 py-3 border-t border-gray-200 flex items-center justify-between">
            <div className="text-sm text-gray-500">
              Hiển thị {(pagination.current_page - 1) * pagination.per_page + 1} -{' '}
              {Math.min(pagination.current_page * pagination.per_page, pagination.total)} của{' '}
              {pagination.total} đơn hàng
            </div>
            <div className="flex items-center gap-2">
              <Button
                variant="outline"
                size="sm"
                disabled={pagination.current_page === 1}
                onClick={() => setPagination({ ...pagination, current_page: pagination.current_page - 1 })}
              >
                Trước
              </Button>
              <span className="px-3 py-1 text-sm text-gray-700">
                Trang {pagination.current_page} / {pagination.last_page}
              </span>
              <Button
                variant="outline"
                size="sm"
                disabled={pagination.current_page === pagination.last_page}
                onClick={() => setPagination({ ...pagination, current_page: pagination.current_page + 1 })}
              >
                Sau
              </Button>
            </div>
          </div>
        </Card>
      </div>

      {/* Modals */}
      {showStatusModal && (
        <OrderStatusModal
          orderIds={selectedOrders}
          onSuccess={() => {
            setShowStatusModal(false);
            setSelectedOrders([]);
            fetchOrders();
          }}
          onClose={() => setShowStatusModal(false)}
        />
      )}

      {showCancelModal && selectedOrderId && (
        <OrderCancelModal
          orderId={selectedOrderId}
          onSuccess={() => {
            setShowCancelModal(false);
            setSelectedOrderId(null);
            fetchOrders();
          }}
          onClose={() => {
            setShowCancelModal(false);
            setSelectedOrderId(null);
          }}
        />
      )}

      {showDetailDrawer && selectedOrderId && (
        <OrderDetailDrawer
          orderId={selectedOrderId}
          onClose={() => {
            setShowDetailDrawer(false);
            setSelectedOrderId(null);
          }}
          onStatusUpdate={() => {
            fetchOrders();
            fetchStats();
          }}
        />
      )}

      {/* Print Warning Modal */}
      {showPrintWarning && printWarningOrder && (
        <Modal
          isOpen={showPrintWarning}
          onClose={() => {
            setShowPrintWarning(false);
            setPrintWarningOrder(null);
          }}
          title="Cảnh báo in đơn"
          type="warning"
        >
          <div className="space-y-4">
            <div className="flex items-start gap-3 p-4 bg-amber-50 border border-amber-200 rounded-lg">
              <AlertTriangle size={24} className="text-amber-600 flex-shrink-0" />
              <div>
                <p className="font-medium text-amber-800">
                  Đơn hàng #{printWarningOrder.order_number} đã được in trước đó
                </p>
                <p className="mt-1 text-sm text-amber-700">
                  Đơn hàng này đã được in <strong>{getPrintCount(printWarningOrder)} lần</strong>.
                  Bạn có chắc chắn muốn in lại không?
                </p>
              </div>
            </div>

            {printWarningOrder.print_logs && printWarningOrder.print_logs.length > 0 && (
              <div className="p-3 bg-gray-50 rounded-lg">
                <p className="text-sm font-medium text-gray-700 mb-2">Lịch sử in:</p>
                <ul className="space-y-1">
                  {printWarningOrder.print_logs
                    .filter(log => log.status === 'success')
                    .map((log) => (
                      <li key={log.id} className="text-xs text-gray-600 flex items-center gap-2">
                        <Printer size={12} />
                        <span>{new Date(log.created_at).toLocaleString('vi-VN')}</span>
                        <span className="text-gray-400">|</span>
                        <span>{log.print_type}</span>
                        {log.printer_name && (
                          <>
                            <span className="text-gray-400">|</span>
                            <span>{log.printer_name}</span>
                          </>
                        )}
                      </li>
                    ))}
                </ul>
              </div>
            )}

            <div className="flex items-center justify-end gap-3 pt-2">
              <Button
                variant="outline"
                onClick={() => {
                  setShowPrintWarning(false);
                  setPrintWarningOrder(null);
                }}
              >
                Hủy
              </Button>
              <Button
                onClick={() => {
                  if (printWarningOrder) {
                    executePrintOrder(printWarningOrder.id);
                  }
                  setShowPrintWarning(false);
                  setPrintWarningOrder(null);
                }}
              >
                <Printer size={16} className="mr-1" />
                In lại đơn
              </Button>
            </div>
          </div>
        </Modal>
      )}
    </PageContainer>
  );
};

export default OrderListPage;
