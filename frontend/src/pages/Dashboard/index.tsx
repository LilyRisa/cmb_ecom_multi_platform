import React, { useState, useEffect, useCallback } from 'react';
import {
  ShoppingCart,
  DollarSign,
  Package,
  AlertTriangle,
  TrendingUp,
  TrendingDown,
  ArrowRight,
  RefreshCw,
  Store,
  Clock,
} from 'lucide-react';
import { PageContainer, Card, CardHeader } from '@/components/layout';
import { Button, Badge } from '@/components/common';
import { dashboardApi, DashboardData } from '@/api/endpoints/dashboard';

const formatPrice = (amount: number) => {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount);
};

const formatDate = (dateStr: string) => {
  const date = new Date(dateStr);
  const now = new Date();
  const diff = Math.floor((now.getTime() - date.getTime()) / 1000);

  if (diff < 60) return `${diff} giây trước`;
  if (diff < 3600) return `${Math.floor(diff / 60)} phút trước`;
  if (diff < 86400) return `${Math.floor(diff / 3600)} giờ trước`;
  return `${Math.floor(diff / 86400)} ngày trước`;
};

const formatStatus = (status: string) => {
  const labels: Record<string, string> = {
    pending: 'Chờ xử lý',
    confirmed: 'Đã xác nhận',
    processing: 'Đang chuẩn bị',
    awaiting_print: 'Chờ in',
    ready_to_ship: 'Sẵn sàng giao',
    picking_up: 'Chờ lấy hàng',
    shipped: 'Đã giao ĐVVC',
    in_transit: 'Đang vận chuyển',
    delivered: 'Đã giao hàng',
    cancelled: 'Đã hủy',
  };
  return labels[status] || status;
};

const getStatusVariant = (status: string): 'default' | 'success' | 'warning' | 'danger' | 'info' | 'secondary' => {
  switch (status) {
    case 'pending': return 'warning';
    case 'delivered': return 'success';
    case 'cancelled': return 'danger';
    case 'processing':
    case 'shipped':
    case 'in_transit':
    case 'confirmed': return 'info';
    default: return 'default';
  }
};

const getSourceLabel = (source: string) => {
  const labels: Record<string, string> = {
    tiktok: 'TikTok Shop',
    shopee: 'Shopee',
    lazada: 'Lazada',
    manual: 'Thủ công',
  };
  return labels[source] || source;
};

interface StatCardProps {
  title: string;
  value: string;
  trend?: { value: number; isPositive: boolean };
  icon: React.ReactNode;
  variant?: 'default' | 'warning';
}

const StatCard: React.FC<StatCardProps> = ({ title, value, trend, icon, variant = 'default' }) => (
  <Card>
    <div className="flex items-start justify-between">
      <div>
        <p className="text-sm font-medium text-gray-500">{title}</p>
        <p className={`text-2xl font-bold mt-2 ${variant === 'warning' ? 'text-yellow-600' : 'text-gray-900'}`}>
          {value}
        </p>
        {trend && (
          <div className={`flex items-center gap-1 mt-2 text-sm ${trend.isPositive ? 'text-green-600' : 'text-red-600'}`}>
            {trend.isPositive ? <TrendingUp size={16} /> : <TrendingDown size={16} />}
            <span>{trend.value}% so với tháng trước</span>
          </div>
        )}
      </div>
      <div className={`p-3 rounded-xl ${variant === 'warning' ? 'bg-yellow-100 text-yellow-600' : 'bg-blue-100 text-blue-600'}`}>
        {icon}
      </div>
    </div>
  </Card>
);

const DashboardPage: React.FC = () => {
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const fetchDashboard = useCallback(async () => {
    try {
      setError(null);
      const result = await dashboardApi.index();
      setData(result);
    } catch (err: any) {
      setError('Không thể tải dữ liệu dashboard. Vui lòng kiểm tra kết nối server.');
      console.error('Dashboard fetch error:', err);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    fetchDashboard();
  }, [fetchDashboard]);

  const handleRefresh = () => {
    setRefreshing(true);
    fetchDashboard();
  };

  if (loading) {
    return (
      <PageContainer title="Dashboard" subtitle="Tổng quan về hoạt động kinh doanh">
        <div className="p-6 space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            {[1, 2, 3, 4].map((i) => (
              <Card key={i} className="animate-pulse">
                <div className="h-24 bg-gray-200 rounded-lg"></div>
              </Card>
            ))}
          </div>
        </div>
      </PageContainer>
    );
  }

  if (error || !data) {
    return (
      <PageContainer title="Dashboard" subtitle="Tổng quan về hoạt động kinh doanh">
        <div className="p-6">
          <div className="bg-red-50 border border-red-200 rounded-xl p-6 text-center">
            <AlertTriangle className="w-12 h-12 text-red-400 mx-auto mb-3" />
            <p className="text-red-700 font-medium mb-4">{error || 'Đã xảy ra lỗi'}</p>
            <Button onClick={handleRefresh} icon={<RefreshCw size={16} />}>
              Thử lại
            </Button>
          </div>
        </div>
      </PageContainer>
    );
  }

  const totalRevenue = data.revenue.this_month;

  return (
    <PageContainer
      title="Dashboard"
      subtitle="Tổng quan về hoạt động kinh doanh"
      actions={
        <Button
          variant="outline"
          size="sm"
          icon={<RefreshCw size={16} className={refreshing ? 'animate-spin' : ''} />}
          onClick={handleRefresh}
          disabled={refreshing}
        >
          {refreshing ? 'Đang tải...' : 'Làm mới'}
        </Button>
      }
    >
      <div className="p-6 space-y-6">
        {/* Stats Grid */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
          <StatCard
            title="Đơn hàng tháng này"
            value={data.orders.this_month.toLocaleString()}
            trend={{ value: data.orders.growth_percent, isPositive: data.orders.growth_percent >= 0 }}
            icon={<ShoppingCart size={24} />}
          />
          <StatCard
            title="Doanh thu tháng này"
            value={formatPrice(totalRevenue)}
            trend={{ value: data.revenue.growth_percent, isPositive: data.revenue.growth_percent >= 0 }}
            icon={<DollarSign size={24} />}
          />
          <StatCard
            title="Sản phẩm"
            value={data.products.total.toLocaleString()}
            icon={<Package size={24} />}
          />
          <StatCard
            title="Cảnh báo kho"
            value={data.inventory_alerts.count.toString()}
            variant="warning"
            icon={<AlertTriangle size={24} />}
          />
        </div>

        {/* Charts Row */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card>
            <CardHeader
              title="Doanh thu 7 ngày gần đây"
              action={
                <Button variant="ghost" size="sm" icon={<RefreshCw size={16} />} onClick={handleRefresh}>
                  Làm mới
                </Button>
              }
            />
            <div className="space-y-3">
              {data.revenue_trend.length > 0 ? (
                <div className="flex items-end gap-2 h-40">
                  {data.revenue_trend.map((item, idx) => {
                    const maxRevenue = Math.max(...data.revenue_trend.map((d) => d.revenue), 1);
                    const height = (item.revenue / maxRevenue) * 100;
                    return (
                      <div key={item.date} className="flex-1 flex flex-col items-center gap-1">
                        <div className="w-full bg-blue-100 rounded-t-md relative" style={{ height: `${height}%`, minHeight: height > 0 ? '4px' : '0' }}>
                          {height > 0 && (
                            <div className="absolute inset-0 bg-blue-500 rounded-t-md opacity-80 hover:opacity-100 transition-opacity cursor-pointer" title={formatPrice(item.revenue)}></div>
                          )}
                        </div>
                        <span className="text-xs text-gray-400">{item.label}</span>
                      </div>
                    );
                  })}
                </div>
              ) : (
                <div className="h-40 flex items-center justify-center text-gray-400">
                  <p>Chưa có dữ liệu doanh thu</p>
                </div>
              )}
            </div>
          </Card>

          <Card>
            <CardHeader
              title="Đơn hàng theo kênh"
              action={
                <Button variant="ghost" size="sm" icon={<ArrowRight size={16} />}>
                  Chi tiết
                </Button>
              }
            />
            <div className="space-y-4">
              {data.orders_by_channel.length > 0 ? (
                data.orders_by_channel.map((channel) => (
                  <div key={channel.source} className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                        <Store size={20} className="text-blue-600" />
                      </div>
                      <div>
                        <p className="font-medium text-gray-900">{channel.label}</p>
                        <p className="text-sm text-gray-500">{channel.orders} đơn hàng</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-medium text-gray-900">{formatPrice(channel.revenue)}</p>
                    </div>
                  </div>
                ))
              ) : (
                <div className="py-8 text-center text-gray-400">
                  <p>Chưa có đơn hàng từ kênh nào</p>
                  <p className="text-sm mt-1">Kết nối cửa hàng để bắt đầu đồng bộ</p>
                </div>
              )}
            </div>
          </Card>
        </div>

        {/* Tables Row */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card padding="none">
            <div className="p-4 border-b border-gray-100 flex items-center justify-between">
              <h3 className="font-semibold text-gray-900">Đơn hàng gần đây</h3>
              <Button variant="ghost" size="sm" icon={<ArrowRight size={16} />}>
                Xem tất cả
              </Button>
            </div>
            <div className="divide-y divide-gray-100">
              {data.recent_orders.length > 0 ? (
                data.recent_orders.map((order) => (
                  <div key={order.id} className="p-4 hover:bg-gray-50 cursor-pointer transition-colors flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                        <ShoppingCart size={20} className="text-gray-500" />
                      </div>
                      <div>
                        <p className="font-medium text-gray-900">#{order.order_number}</p>
                        <p className="text-sm text-gray-500">
                          {order.customer_name || 'Khách hàng'} · {getSourceLabel(order.source)}
                        </p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-medium text-gray-900">{formatPrice(order.total_amount)}</p>
                      <Badge variant={getStatusVariant(order.status)} size="sm">
                        {formatStatus(order.status)}
                      </Badge>
                      <span className="text-xs text-gray-400 flex items-center gap-1 mt-1 justify-end">
                        <Clock size={12} />
                        {formatDate(order.created_at)}
                      </span>
                    </div>
                  </div>
                ))
              ) : (
                <div className="p-8 text-center text-gray-400">
                  <ShoppingCart className="w-10 h-10 mx-auto mb-2 opacity-40" />
                  <p>Chưa có đơn hàng nào</p>
                </div>
              )}
            </div>
          </Card>

          <Card padding="none">
            <div className="p-4 border-b border-gray-100 flex items-center justify-between">
              <h3 className="font-semibold text-gray-900">Cảnh báo sắp hết hàng</h3>
              <Button variant="ghost" size="sm" icon={<ArrowRight size={16} />}>
                Nhập kho
              </Button>
            </div>
            <div className="divide-y divide-gray-100">
              {data.inventory_alerts.items.length > 0 ? (
                data.inventory_alerts.items.map((item) => (
                  <div key={item.id} className="p-4 hover:bg-gray-50 cursor-pointer transition-colors flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                        <AlertTriangle size={20} className="text-yellow-600" />
                      </div>
                      <div>
                        <p className="font-medium text-gray-900">{item.product_name}</p>
                        <p className="text-sm text-gray-500">SKU: {item.sku || 'N/A'}</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-medium text-yellow-600">{item.quantity} / {item.min_stock_level}</p>
                      <p className="text-sm text-gray-500">Còn lại / Tối thiểu</p>
                    </div>
                  </div>
                ))
              ) : (
                <div className="p-8 text-center text-gray-400">
                  <Package className="w-10 h-10 mx-auto mb-2 opacity-40" />
                  <p>Không có cảnh báo nào</p>
                </div>
              )}
            </div>
          </Card>
        </div>

        {/* Cửa hàng đã kết nối */}
        {data.stores.length > 0 && (
          <Card padding="none">
            <div className="p-4 border-b border-gray-100 flex items-center justify-between">
              <h3 className="font-semibold text-gray-900">Cửa hàng đã kết nối</h3>
              <Button variant="ghost" size="sm" icon={<ArrowRight size={16} />}>
                Quản lý
              </Button>
            </div>
            <div className="divide-y divide-gray-100">
              {data.stores.map((store) => (
                <div key={store.id} className="p-4 hover:bg-gray-50 cursor-pointer transition-colors flex items-center justify-between">
                  <div className="flex items-center gap-3">
                    <div className={`w-10 h-10 rounded-lg flex items-center justify-center ${
                      store.platform === 'tiktok' ? 'bg-black' : store.platform === 'shopee' ? 'bg-orange-500' : 'bg-blue-500'
                    }`}>
                      <Store size={20} className="text-white" />
                    </div>
                    <div>
                      <p className="font-medium text-gray-900">{store.name}</p>
                      <p className="text-sm text-gray-500">{store.orders_count} đơn hàng</p>
                    </div>
                  </div>
                  <div className="flex items-center gap-4">
                    <div className="text-right">
                      <p className="font-medium text-gray-900">{formatPrice(store.revenue)}</p>
                    </div>
                    <Badge
                      variant={store.is_connected ? 'success' : 'default'}
                      size="sm"
                    >
                      {store.is_connected ? 'Đã kết nối' : 'Chưa kết nối'}
                    </Badge>
                  </div>
                </div>
              ))}
            </div>
          </Card>
        )}
      </div>
    </PageContainer>
  );
};

export default DashboardPage;
