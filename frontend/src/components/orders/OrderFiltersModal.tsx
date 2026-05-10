import React, { useState, useEffect, useCallback } from 'react';
import { X, Save, Bookmark, Trash2, Printer, AlertTriangle } from 'lucide-react';
import { Button } from '@/components/common';
import { storeApi, Store } from '@/api/endpoints/store';

interface SavedFilter {
  id: string;
  name: string;
  filters: OrderFiltersState;
  created_at: string;
}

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

interface OrderFiltersModalProps {
  filters: OrderFiltersState;
  onApply: (filters: OrderFiltersState) => void;
  onClose: () => void;
}

const SHIPPING_CARRIERS = [
  { id: 'ghn', name: 'Giao hàng nhanh (GHN)' },
  { id: 'ghn_express', name: 'GHN Express' },
  { id: 'ghtk', name: 'Giao hàng tiết kiệm (GHTK)' },
  { id: 'viettel_post', name: 'Viettel Post' },
  { id: 'vnpost', name: 'Bưu điện (VNPost)' },
  { id: 'ninja_van', name: 'Ninja Van' },
  { id: 'jnt', name: 'J&T Express' },
  { id: 'best_express', name: 'Best Express' },
  { id: 'shopee_xpress', name: 'Shopee Xpress' },
  { id: 'grab_express', name: 'Grab Express' },
  { id: 'ahamove', name: 'AhaMove' },
];

const STORAGE_KEY = 'order_filter_presets';

export const OrderFiltersModal: React.FC<OrderFiltersModalProps> = ({
  filters: initialFilters,
  onApply,
  onClose,
}) => {
  // Local state for form inputs
  const [filters, setFilters] = useState<OrderFiltersState>(() => {
    // Deep clone initial filters to avoid mutation
    return JSON.parse(JSON.stringify(initialFilters));
  });
  const [savedFilters, setSavedFilters] = useState<SavedFilter[]>([]);
  const [showSaveDialog, setShowSaveDialog] = useState(false);
  const [filterName, setFilterName] = useState('');
  const [activeTab, setActiveTab] = useState<'basic' | 'print' | 'product' | 'carrier'>('basic');
  const [stores, setStores] = useState<Store[]>([]);
  const [storesLoading, setStoresLoading] = useState(false);

  // Sync with initialFilters when modal opens
  useEffect(() => {
    setFilters(JSON.parse(JSON.stringify(initialFilters)));
  }, [initialFilters]);

  useEffect(() => {
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored) {
      try {
        setSavedFilters(JSON.parse(stored));
      } catch (e) {
        console.error('Failed to parse saved filters:', e);
      }
    }
  }, []);

  useEffect(() => {
    const loadStores = async () => {
      setStoresLoading(true);
      try {
        const storeList = await storeApi.list();
        setStores(storeList);
      } catch (e) {
        console.error('Failed to load stores:', e);
      } finally {
        setStoresLoading(false);
      }
    };
    loadStores();
  }, []);

  const handleApply = () => {
    onApply(filters);
  };

  const handleReset = () => {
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

  const handleSaveFilter = () => {
    if (!filterName.trim()) return;

    const newFilter: SavedFilter = {
      id: Date.now().toString(),
      name: filterName.trim(),
      filters: { ...filters },
      created_at: new Date().toISOString(),
    };

    const updated = [newFilter, ...savedFilters];
    setSavedFilters(updated);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(updated));
    setShowSaveDialog(false);
    setFilterName('');
  };

  const handleLoadFilter = (saved: SavedFilter) => {
    setFilters(saved.filters);
  };

  const handleDeleteFilter = (id: string) => {
    const updated = savedFilters.filter(f => f.id !== id);
    setSavedFilters(updated);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(updated));
  };

  const toggleCarrier = (carrierId: string) => {
    const current = filters.carriers;
    if (current.includes(carrierId)) {
      setFilters({ ...filters, carriers: current.filter(c => c !== carrierId) });
    } else {
      setFilters({ ...filters, carriers: [...current, carrierId] });
    }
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

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center">
      <div className="absolute inset-0 bg-black/50" onClick={onClose}></div>
      <div className="relative bg-white rounded-lg shadow-xl w-full max-w-2xl mx-4 max-h-[90vh] flex flex-col">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
          <div className="flex items-center gap-4">
            <h3 className="text-lg font-semibold text-gray-900">Bộ lọc nâng cao</h3>
            {activeFiltersCount > 0 && (
              <span className="px-2 py-0.5 bg-blue-100 text-blue-700 text-xs rounded-full">
                {activeFiltersCount} đang áp dụng
              </span>
            )}
          </div>
          <button
            onClick={onClose}
            className="text-gray-400 hover:text-gray-600"
          >
            <X size={20} />
          </button>
        </div>

        {/* Tabs */}
        <div className="flex border-b border-gray-200 px-6">
          <button
            onClick={() => setActiveTab('basic')}
            className={`px-4 py-3 text-sm font-medium border-b-2 -mb-px transition-colors ${
              activeTab === 'basic'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700'
            }`}
          >
            Cơ bản
          </button>
          <button
            onClick={() => setActiveTab('print')}
            className={`px-4 py-3 text-sm font-medium border-b-2 -mb-px transition-colors flex items-center gap-1 ${
              activeTab === 'print'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700'
            }`}
          >
            <Printer size={14} />
            In ấn
          </button>
          <button
            onClick={() => setActiveTab('product')}
            className={`px-4 py-3 text-sm font-medium border-b-2 -mb-px transition-colors ${
              activeTab === 'product'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700'
            }`}
          >
            Sản phẩm
          </button>
          <button
            onClick={() => setActiveTab('carrier')}
            className={`px-4 py-3 text-sm font-medium border-b-2 -mb-px transition-colors ${
              activeTab === 'carrier'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700'
            }`}
          >
            ĐVVC
          </button>
        </div>

        {/* Content */}
        <div className="flex-1 overflow-y-auto px-6 py-4">
          {/* Saved Filters Section */}
          {savedFilters.length > 0 && (
            <div className="mb-4 p-3 bg-gray-50 rounded-lg">
              <div className="flex items-center gap-2 mb-2">
                <Bookmark size={14} className="text-gray-500" />
                <span className="text-sm font-medium text-gray-700">Bộ lọc đã lưu</span>
              </div>
              <div className="flex flex-wrap gap-2">
                {savedFilters.map((saved) => (
                  <div
                    key={saved.id}
                    className="group flex items-center gap-1 px-2 py-1 bg-white border border-gray-200 rounded-md hover:border-blue-300"
                  >
                    <button
                      onClick={() => handleLoadFilter(saved)}
                      className="text-xs text-gray-700 hover:text-blue-600"
                    >
                      {saved.name}
                    </button>
                    <button
                      onClick={() => handleDeleteFilter(saved.id)}
                      className="opacity-0 group-hover:opacity-100 text-gray-400 hover:text-red-500 transition-opacity"
                    >
                      <Trash2 size={12} />
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* Basic Filters */}
          {activeTab === 'basic' && (
            <div className="space-y-4">
              {/* Date Range */}
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Từ ngày
                  </label>
                  <input
                    type="date"
                    value={filters.date_from}
                    onChange={(e) => setFilters({ ...filters, date_from: e.target.value })}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Đến ngày
                  </label>
                  <input
                    type="date"
                    value={filters.date_to}
                    onChange={(e) => setFilters({ ...filters, date_to: e.target.value })}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>
              </div>

              {/* Amount Range */}
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Tổng tiền tối thiểu
                  </label>
                  <input
                    type="number"
                    value={filters.min_amount}
                    onChange={(e) => setFilters({ ...filters, min_amount: e.target.value })}
                    placeholder="0"
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Tổng tiền tối đa
                  </label>
                  <input
                    type="number"
                    value={filters.max_amount}
                    onChange={(e) => setFilters({ ...filters, max_amount: e.target.value })}
                    placeholder="999999999"
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                </div>
              </div>

              {/* Payment Method */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Hình thức thanh toán
                </label>
                <select
                  value={filters.is_cod}
                  onChange={(e) => setFilters({ ...filters, is_cod: e.target.value })}
                  className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                >
                  <option value="">Tất cả</option>
                  <option value="true">COD</option>
                  <option value="false">Đã thanh toán online</option>
                </select>
              </div>

              {/* Source */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Kênh bán hàng
                </label>
                <select
                  value={filters.source}
                  onChange={(e) => setFilters({ ...filters, source: e.target.value })}
                  className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                >
                  <option value="all">Tất cả kênh</option>
                  <option value="tiktok">TikTok Shop</option>
                  <option value="shopee">Shopee</option>
                  <option value="lazada">Lazada</option>
                  <option value="manual">Thủ công</option>
                </select>
              </div>

              {/* Store */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Cửa hàng
                </label>
                <select
                  value={filters.store_id}
                  onChange={(e) => setFilters({ ...filters, store_id: e.target.value })}
                  disabled={storesLoading}
                  className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 disabled:bg-gray-100"
                >
                  <option value="all">Tất cả cửa hàng</option>
                  {stores.map((store) => (
                    <option key={store.id} value={String(store.id)}>
                      {store.name} ({store.platform})
                    </option>
                  ))}
                </select>
              </div>
            </div>
          )}

          {/* Print Status Filters */}
          {activeTab === 'print' && (
            <div className="space-y-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                  Trạng thái in ấn
                </label>
                <div className="space-y-2">
                  <label className="flex items-center gap-3 p-3 border border-gray-200 rounded-lg hover:bg-gray-50 cursor-pointer">
                    <input
                      type="radio"
                      name="print_status"
                      value="all"
                      checked={filters.print_status === 'all'}
                      onChange={() => setFilters({ ...filters, print_status: 'all' })}
                      className="w-4 h-4 text-blue-500 focus:ring-blue-500"
                    />
                    <div>
                      <span className="text-sm font-medium text-gray-700">Tất cả</span>
                      <p className="text-xs text-gray-500">Hiển thị tất cả đơn hàng</p>
                    </div>
                  </label>

                  <label className="flex items-center gap-3 p-3 border border-gray-200 rounded-lg hover:bg-gray-50 cursor-pointer">
                    <input
                      type="radio"
                      name="print_status"
                      value="unprinted"
                      checked={filters.print_status === 'unprinted'}
                      onChange={() => setFilters({ ...filters, print_status: 'unprinted' })}
                      className="w-4 h-4 text-blue-500 focus:ring-blue-500"
                    />
                    <div className="flex-1">
                      <span className="text-sm font-medium text-gray-700">Chưa in</span>
                      <p className="text-xs text-gray-500">Chỉ hiển thị đơn chưa được in</p>
                    </div>
                    <span className="px-2 py-0.5 bg-gray-100 text-gray-600 text-xs rounded">
                      Mới
                    </span>
                  </label>

                  <label className="flex items-center gap-3 p-3 border border-gray-200 rounded-lg hover:bg-gray-50 cursor-pointer">
                    <input
                      type="radio"
                      name="print_status"
                      value="printed"
                      checked={filters.print_status === 'printed'}
                      onChange={() => setFilters({ ...filters, print_status: 'printed' })}
                      className="w-4 h-4 text-blue-500 focus:ring-blue-500"
                    />
                    <div className="flex-1">
                      <span className="text-sm font-medium text-gray-700">Đã in</span>
                      <p className="text-xs text-gray-500">Hiển thị đơn đã được in</p>
                    </div>
                    <span className="flex items-center gap-1 px-2 py-0.5 bg-orange-100 text-orange-700 text-xs rounded">
                      <AlertTriangle size={12} />
                      Cảnh báo nếu in lại
                    </span>
                  </label>
                </div>
              </div>

              <div className="p-3 bg-amber-50 border border-amber-200 rounded-lg">
                <div className="flex items-start gap-2">
                  <AlertTriangle size={16} className="text-amber-600 mt-0.5" />
                  <div>
                    <p className="text-sm font-medium text-amber-800">Lưu ý khi in đơn</p>
                    <ul className="mt-1 text-xs text-amber-700 space-y-0.5">
                      <li>• Đơn đã in sẽ hiển thị số lần in</li>
                      <li>• Nếu in lần 2, hệ thống sẽ hiện cảnh báo</li>
                      <li>• Kiểm tra kỹ thông tin trước khi in lại</li>
                    </ul>
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* Product Filters */}
          {activeTab === 'product' && (
            <div className="space-y-4">
              {/* SKU Filter */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Mã SKU
                </label>
                <div className="flex gap-2">
                  <input
                    type="text"
                    value={filters.sku}
                    onChange={(e) => setFilters({ ...filters, sku: e.target.value })}
                    placeholder="Nhập mã SKU..."
                    className="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                  <select
                    value={filters.sku_match_type}
                    onChange={(e) => setFilters({ ...filters, sku_match_type: e.target.value as 'exact' | 'similar' })}
                    className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  >
                    <option value="exact">Chính xác</option>
                    <option value="similar">Tương tự</option>
                  </select>
                </div>
                <p className="mt-1 text-xs text-gray-500">
                  {filters.sku_match_type === 'exact'
                    ? 'Tìm đơn có SKU khớp chính xác với mã nhập'
                    : 'Tìm đơn có SKU chứa từ khóa đã nhập'}
                </p>
              </div>

              {/* Product Name Filter */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Tên sản phẩm
                </label>
                <div className="flex gap-2">
                  <input
                    type="text"
                    value={filters.product_name}
                    onChange={(e) => setFilters({ ...filters, product_name: e.target.value })}
                    placeholder="Nhập tên sản phẩm..."
                    className="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  />
                  <select
                    value={filters.product_match_type}
                    onChange={(e) => setFilters({ ...filters, product_match_type: e.target.value as 'exact' | 'similar' })}
                    className="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                  >
                    <option value="exact">Chính xác</option>
                    <option value="similar">Tương tự</option>
                  </select>
                </div>
                <p className="mt-1 text-xs text-gray-500">
                  {filters.product_match_type === 'exact'
                    ? 'Tìm đơn có tên sản phẩm khớp chính xác'
                    : 'Tìm đơn có tên sản phẩm chứa từ khóa'}
                </p>
              </div>
            </div>
          )}

          {/* Carrier Filters */}
          {activeTab === 'carrier' && (
            <div className="space-y-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                  Đơn vị vận chuyển
                </label>
                <div className="grid grid-cols-2 gap-2">
                  {SHIPPING_CARRIERS.map((carrier) => (
                    <label
                      key={carrier.id}
                      className={`flex items-center gap-2 p-2 border rounded-lg cursor-pointer transition-colors ${
                        filters.carriers.includes(carrier.id)
                          ? 'border-blue-500 bg-blue-50'
                          : 'border-gray-200 hover:bg-gray-50'
                      }`}
                    >
                      <input
                        type="checkbox"
                        checked={filters.carriers.includes(carrier.id)}
                        onChange={() => toggleCarrier(carrier.id)}
                        className="w-4 h-4 text-blue-500 rounded focus:ring-blue-500"
                      />
                      <span className="text-sm text-gray-700">{carrier.name}</span>
                    </label>
                  ))}
                </div>
                {filters.carriers.length > 0 && (
                  <button
                    onClick={() => setFilters({ ...filters, carriers: [] })}
                    className="mt-2 text-xs text-gray-500 hover:text-gray-700"
                  >
                    Xóa tất cả
                  </button>
                )}
              </div>
            </div>
          )}
        </div>

        {/* Save Filter Dialog */}
        {showSaveDialog && (
          <div className="px-6 py-3 border-t border-gray-200 bg-gray-50">
            <div className="flex items-center gap-2">
              <input
                type="text"
                value={filterName}
                onChange={(e) => setFilterName(e.target.value)}
                placeholder="Tên bộ lọc..."
                className="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
                autoFocus
              />
              <Button size="sm" onClick={handleSaveFilter}>
                Lưu
              </Button>
              <Button size="sm" variant="outline" onClick={() => setShowSaveDialog(false)}>
                Hủy
              </Button>
            </div>
          </div>
        )}

        {/* Footer */}
        <div className="flex items-center justify-between px-6 py-4 border-t border-gray-200">
          <div>
            {!showSaveDialog && (
              <Button
                variant="outline"
                size="sm"
                icon={<Save size={14} />}
                onClick={() => setShowSaveDialog(true)}
              >
                Lưu bộ lọc
              </Button>
            )}
          </div>
          <div className="flex items-center gap-3">
            <Button variant="outline" onClick={handleReset}>
              Đặt lại
            </Button>
            <Button onClick={handleApply}>
              Áp dụng
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};
