import React, { useState, useEffect, useCallback } from 'react';
import {
  Store,
  Plus,
  RefreshCw,
  Settings,
  ExternalLink,
  CheckCircle,
  XCircle,
  AlertCircle,
  Package,
  ShoppingBag,
  DollarSign,
  Link2,
  Unlink,
  Loader2,
} from 'lucide-react';
import { PageContainer, Card } from '@/components/layout';
import { Button, Badge } from '@/components/common';
import { storeApi, Store as StoreType } from '@/api/endpoints/store';
import { tiktokApi } from '@/api/endpoints/tiktok';

const formatPrice = (price: number) => {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(price);
};

const StoreListPage: React.FC = () => {
  const [stores, setStores] = useState<StoreType[]>([]);
  const [loading, setLoading] = useState(true);
  const [syncing, setSyncing] = useState<number | null>(null);
  const [connecting, setConnecting] = useState<number | null>(null);
  const [showAddModal, setShowAddModal] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const fetchStores = useCallback(async () => {
    try {
      setError(null);
      const data = await storeApi.list();
      setStores(data);
    } catch (err: any) {
      setError('Không thể tải danh sách cửa hàng. Vui lòng kiểm tra kết nối.');
      console.error('Store fetch error:', err);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchStores();
  }, [fetchStores]);

  const handleConnect = async (store: StoreType) => {
    if (store.platform !== 'tiktok') {
      alert('Chỉ hỗ trợ kết nối TikTok qua OAuth');
      return;
    }

    setConnecting(store.id);
    try {
      const result = await storeApi.connect(store.id);
      if (result.success && result.data?.auth_url) {
        window.location.href = result.data.auth_url;
      } else {
        alert(result.message || 'Không thể lấy URL xác thực TikTok');
      }
    } catch (err: any) {
      const msg = err.response?.data?.message || 'Kết nối TikTok thất bại. Vui lòng kiểm tra cấu hình TikTok API.';
      alert(msg);
    } finally {
      setConnecting(null);
    }
  };

  const handleDisconnect = async (store: StoreType) => {
    if (!confirm(`Bạn có chắc muốn ngắt kết nối ${store.name}?`)) return;
    try {
      await storeApi.disconnect(store.id);
      await fetchStores();
    } catch (err) {
      alert('Ngắt kết nối thất bại');
    }
  };

  const handleSync = async (store: StoreType, type: 'orders' | 'products' | 'inventory' | 'all' = 'all') => {
    setSyncing(store.id);
    try {
      await storeApi.sync(store.id, type);
      alert(`Đã gửi yêu cầu đồng bộ ${type} cho ${store.name}. Vui lòng chờ trong giây lát.`);
    } catch (err) {
      alert('Đồng bộ thất bại');
    } finally {
      setSyncing(null);
    }
  };

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'connected':
        return <Badge variant="success" size="sm">Đã kết nối</Badge>;
      case 'syncing':
        return <Badge variant="info" size="sm">Đang đồng bộ</Badge>;
      case 'error':
        return <Badge variant="danger" size="sm">Lỗi kết nối</Badge>;
      default:
        return <Badge variant="default" size="sm">Chưa kết nối</Badge>;
    }
  };

  const getStoreIcon = (type: string) => {
    const configs: Record<string, { bg: string; content: React.ReactNode }> = {
      tiktok: { bg: 'bg-black', content: <svg viewBox="0 0 24 24" className="w-7 h-7 text-white" fill="currentColor"><path d="M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-5.2 1.74 2.89 2.89 0 012.31-4.64 2.93 2.93 0 01.88.13V9.4a6.84 6.84 0 00-1-.05A6.33 6.33 0 005 20.1a6.34 6.34 0 0010.86-4.43v-7a8.16 8.16 0 004.77 1.52v-3.4a4.85 4.85 0 01-1-.1z" /></svg> },
      shopee: { bg: 'bg-orange-500', content: <ShoppingBag size={24} className="text-white" /> },
      lazada: { bg: 'bg-blue-500', content: <Store size={24} className="text-white" /> },
    };
    const config = configs[type] || { bg: 'bg-gray-500', content: <Store size={24} className="text-white" /> };
    return (
      <div className={`w-12 h-12 ${config.bg} rounded-xl flex items-center justify-center`}>
        {config.content}
      </div>
    );
  };

  const connectedCount = stores.filter((s) => s.is_connected).length;
  const syncingCount = stores.filter((s) => s.status === 'syncing').length;
  const errorCount = stores.filter((s) => s.status === 'error').length;

  return (
    <PageContainer
      title="Cửa hàng"
      subtitle="Quản lý kết nối các sàn thương mại điện tử"
      actions={
        <>
          <Button
            variant="outline"
            icon={<RefreshCw size={16} className={loading ? 'animate-spin' : ''} />}
            onClick={fetchStores}
            disabled={loading}
          >
            Đồng bộ tất cả
          </Button>
          <Button icon={<Plus size={16} />} onClick={() => setShowAddModal(true)}>
            Kết nối cửa hàng
          </Button>
        </>
      }
    >
      <div className="p-6 space-y-6">
        {error && (
          <div className="p-4 bg-red-50 border border-red-200 rounded-xl flex items-center gap-3">
            <XCircle size={20} className="text-red-500" />
            <p className="text-red-700 text-sm flex-1">{error}</p>
            <Button variant="ghost" size="sm" onClick={fetchStores}>Thử lại</Button>
          </div>
        )}

        {/* Summary Stats */}
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <Card>
            <div className="flex items-center gap-4">
              <div className="p-3 bg-blue-100 rounded-xl"><Store size={24} className="text-blue-600" /></div>
              <div>
                <p className="text-sm text-gray-500">Tổng cửa hàng</p>
                <p className="text-2xl font-bold text-gray-900">{stores.length}</p>
              </div>
            </div>
          </Card>
          <Card>
            <div className="flex items-center gap-4">
              <div className="p-3 bg-green-100 rounded-xl"><CheckCircle size={24} className="text-green-600" /></div>
              <div>
                <p className="text-sm text-gray-500">Đã kết nối</p>
                <p className="text-2xl font-bold text-gray-900">{connectedCount}</p>
              </div>
            </div>
          </Card>
          <Card>
            <div className="flex items-center gap-4">
              <div className="p-3 bg-yellow-100 rounded-xl"><AlertCircle size={24} className="text-yellow-600" /></div>
              <div>
                <p className="text-sm text-gray-500">Đang đồng bộ</p>
                <p className="text-2xl font-bold text-gray-900">{syncingCount}</p>
              </div>
            </div>
          </Card>
          <Card>
            <div className="flex items-center gap-4">
              <div className="p-3 bg-red-100 rounded-xl"><XCircle size={24} className="text-red-600" /></div>
              <div>
                <p className="text-sm text-gray-500">Lỗi kết nối</p>
                <p className="text-2xl font-bold text-gray-900">{errorCount}</p>
              </div>
            </div>
          </Card>
        </div>

        {/* Loading State */}
        {loading && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            {[1, 2].map((i) => (
              <Card key={i} className="animate-pulse">
                <div className="h-48 bg-gray-200 rounded-lg"></div>
              </Card>
            ))}
          </div>
        )}

        {/* Stores Grid */}
        {!loading && stores.length > 0 && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            {stores.map((store) => (
              <Card key={store.id} className="relative">
                <div className="absolute top-4 right-4">{getStatusBadge(store.status)}</div>
                <div className="flex items-start gap-4 mb-4">
                  {getStoreIcon(store.platform)}
                  <div className="flex-1">
                    <h3 className="text-lg font-semibold text-gray-900">{store.name}</h3>
                    <p className="text-sm text-gray-500">
                      {store.last_sync_at
                        ? `Đồng bộ: ${new Date(store.last_sync_at).toLocaleString('vi-VN')}`
                        : 'Chưa đồng bộ'}
                    </p>
                  </div>
                </div>
                <div className="grid grid-cols-3 gap-4 mb-4">
                  <div className="text-center p-3 bg-gray-50 rounded-lg">
                    <Package size={20} className="mx-auto text-gray-500 mb-1" />
                    <p className="text-lg font-bold text-gray-900">{store.orders_count}</p>
                    <p className="text-xs text-gray-500">Đơn hàng</p>
                  </div>
                  <div className="text-center p-3 bg-gray-50 rounded-lg">
                    <ShoppingBag size={20} className="mx-auto text-gray-500 mb-1" />
                    <p className="text-lg font-bold text-gray-900">{store.orders_count}</p>
                    <p className="text-xs text-gray-500">Đơn hàng</p>
                  </div>
                  <div className="text-center p-3 bg-gray-50 rounded-lg">
                    <DollarSign size={20} className="mx-auto text-gray-500 mb-1" />
                    <p className="text-lg font-bold text-gray-900">{(store.revenue / 1000000).toFixed(1)}M</p>
                    <p className="text-xs text-gray-500">Doanh thu</p>
                  </div>
                </div>
                <div className="flex items-center gap-2 pt-4 border-t border-gray-100">
                  {store.is_connected ? (
                    <>
                      <Button
                        variant="outline"
                        size="sm"
                        icon={syncing === store.id ? <Loader2 size={16} className="animate-spin" /> : <RefreshCw size={16} />}
                        className="flex-1"
                        onClick={() => handleSync(store, 'all')}
                        disabled={syncing === store.id}
                      >
                        {syncing === store.id ? 'Đang đồng bộ...' : 'Đồng bộ'}
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        icon={<Unlink size={16} />}
                        onClick={() => handleDisconnect(store)}
                      >
                        Ngắt
                      </Button>
                    </>
                  ) : (
                    <>
                      <Button
                        variant="outline"
                        size="sm"
                        icon={connecting === store.id ? <Loader2 size={16} className="animate-spin" /> : <Link2 size={16} />}
                        className="flex-1"
                        onClick={() => handleConnect(store)}
                        disabled={connecting === store.id || store.platform !== 'tiktok'}
                      >
                        {connecting === store.id ? 'Đang kết nối...' : store.platform === 'tiktok' ? 'Kết nối TikTok' : 'Chưa hỗ trợ'}
                      </Button>
                    </>
                  )}
                  <Button variant="ghost" size="sm" icon={<Settings size={16} />}>
                    <span className="sr-only">Cài đặt</span>
                  </Button>
                </div>
              </Card>
            ))}
          </div>
        )}

        {/* Empty State */}
        {!loading && stores.length === 0 && (
          <Card className="border-dashed border-2 border-gray-300 bg-gray-50">
            <div className="flex flex-col items-center justify-center py-12">
              <div className="w-16 h-16 bg-white rounded-full flex items-center justify-center mb-4 shadow-sm">
                <Store size={32} className="text-gray-400" />
              </div>
              <h3 className="text-lg font-medium text-gray-700">Chưa có cửa hàng nào</h3>
              <p className="text-sm text-gray-500 mt-1 mb-4">Kết nối TikTok Shop, Shopee, Lazada để bắt đầu bán hàng</p>
              <Button icon={<Plus size={16} />} onClick={() => setShowAddModal(true)}>
                Kết nối cửa hàng
              </Button>
            </div>
          </Card>
        )}

        {/* Add Store Modal */}
        {showAddModal && (
          <AddStoreModal
            onClose={() => setShowAddModal(false)}
            onCreated={(store) => {
              setStores((prev) => [store, ...prev]);
              setShowAddModal(false);
            }}
          />
        )}
      </div>
    </PageContainer>
  );
};

// Modal component for adding new store
interface AddStoreModalProps {
  onClose: () => void;
  onCreated: (store: StoreType) => void;
}

const AddStoreModal: React.FC<AddStoreModalProps> = ({ onClose, onCreated }) => {
  const [name, setName] = useState('');
  const [platform, setPlatform] = useState('tiktok');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name.trim()) return;
    setLoading(true);
    setError('');

    try {
      const store = await storeApi.create({ name: name.trim(), platform });
      onCreated(store);
    } catch (err: any) {
      setError(err.response?.data?.message || 'Tạo cửa hàng thất bại');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
      <div className="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 m-4">
        <h2 className="text-xl font-bold text-gray-900 mb-4">Kết nối cửa hàng mới</h2>
        {error && (
          <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
            <p className="text-sm text-red-600">{error}</p>
          </div>
        )}
        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Tên cửa hàng</label>
            <input
              type="text"
              value={name}
              onChange={(e) => setName(e.target.value)}
              required
              placeholder="Ví dụ: CMB TikTok Shop"
              className="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Nền tảng</label>
            <select
              value={platform}
              onChange={(e) => setPlatform(e.target.value)}
              className="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
              <option value="tiktok">TikTok Shop</option>
              <option value="shopee" disabled>Shopee (sắp ra mắt)</option>
              <option value="lazada" disabled>Lazada (sắp ra mắt)</option>
            </select>
          </div>
          <div className="flex gap-3 pt-2">
            <Button type="button" variant="outline" className="flex-1" onClick={onClose}>
              Hủy
            </Button>
            <Button type="submit" className="flex-1" loading={loading}>
              Tạo cửa hàng
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
};

export default StoreListPage;
