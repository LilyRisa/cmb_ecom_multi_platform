import React, { useState } from 'react';
import {
  Warehouse,
  Search,
  Filter,
  Plus,
  Download,
  RefreshCw,
  Package,
  MapPin,
  AlertTriangle,
  TrendingUp,
  Edit,
  ArrowUpDown,
} from 'lucide-react';
import { PageContainer, Card } from '@/components/layout';
import { Button, Badge, Input } from '@/components/common';

const inventoryData = [
  { id: 1, sku: 'ATS-BASIC-001', name: 'Áo Thun Nam Basic', warehouse: 'Kho HCM', stock: 150, reserved: 10, available: 140, minStock: 20, value: 44850000 },
  { id: 2, sku: 'QJN-SKIN-002', name: 'Quần Jean Nữ Skinny', warehouse: 'Kho HCM', stock: 85, reserved: 5, available: 80, minStock: 15, value: 42415000 },
  { id: 3, sku: 'GTT-NIKE-003', name: 'Giày Thể Thao Nam', warehouse: 'Kho HN', stock: 12, reserved: 3, available: 9, minStock: 10, value: 10788000 },
  { id: 4, sku: 'TXD-MINI-004', name: 'Túi Xách Da Nữ', warehouse: 'Kho HCM', stock: 0, reserved: 0, available: 0, minStock: 25, value: 0 },
  { id: 5, sku: 'AK-NYLON-005', name: 'Áo Khoác Nam', warehouse: 'Kho DN', stock: 45, reserved: 8, available: 37, minStock: 20, value: 26955000 },
  { id: 6, sku: 'VTN-SPR-006', name: 'Váy Thun Nữ', warehouse: 'Kho HCM', stock: 28, reserved: 2, available: 26, minStock: 30, value: 13972000 },
];

const warehouses = [
  { id: 1, name: 'Tất cả kho', count: 320 },
  { id: 2, name: 'Kho HCM', count: 180 },
  { id: 3, name: 'Kho HN', count: 85 },
  { id: 4, name: 'Kho ĐN', count: 55 },
];

const InventoryPage: React.FC = () => {
  const [selectedWarehouse, setSelectedWarehouse] = useState(1);

  const formatPrice = (price: number) => {
    return new Intl.NumberFormat('vi-VN', {
      style: 'currency',
      currency: 'VND',
    }).format(price);
  };

  const formatNumber = (num: number) => {
    return new Intl.NumberFormat('vi-VN').format(num);
  };

  return (
    <PageContainer
      title="Kho hàng"
      subtitle="Quản lý tồn kho và theo dõi hàng hóa"
      breadcrumbs={[
        { label: 'Trang chủ', path: '/dashboard' },
        { label: 'Kho hàng' },
      ]}
      actions={
        <>
          <Button variant="outline" icon={<Download size={16} />}>
            Xuất Excel
          </Button>
          <Button variant="outline" icon={<RefreshCw size={16} />}>
            Đồng bộ
          </Button>
          <Button icon={<Plus size={16} />}>
            Điều chỉnh kho
          </Button>
        </>
      }
    >
      <div className="p-6 space-y-6">
        {/* Summary Stats */}
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <Card className="bg-gradient-to-br from-blue-500 to-blue-600 text-white">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-blue-100 text-sm">Tổng sản phẩm</p>
                <p className="text-3xl font-bold mt-1">3,456</p>
                <p className="text-blue-100 text-sm mt-2 flex items-center gap-1">
                  <TrendingUp size={14} />
                  +125 tuần này
                </p>
              </div>
              <div className="p-3 bg-blue-400/50 rounded-xl">
                <Package size={24} />
              </div>
            </div>
          </Card>

          <Card className="bg-gradient-to-br from-green-500 to-green-600 text-white">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-green-100 text-sm">Tổng giá trị kho</p>
                <p className="text-2xl font-bold mt-1">₫ 892.5M</p>
                <p className="text-green-100 text-sm mt-2 flex items-center gap-1">
                  <TrendingUp size={14} />
                  +₫45M tuần này
                </p>
              </div>
              <div className="p-3 bg-green-400/50 rounded-xl">
                <Warehouse size={24} />
              </div>
            </div>
          </Card>

          <Card className="bg-gradient-to-br from-yellow-500 to-yellow-600 text-white">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-yellow-100 text-sm">Sắp hết hàng</p>
                <p className="text-3xl font-bold mt-1">12</p>
                <p className="text-yellow-100 text-sm mt-2 flex items-center gap-1">
                  <AlertTriangle size={14} />
                  Cần nhập kho
                </p>
              </div>
              <div className="p-3 bg-yellow-400/50 rounded-xl">
                <AlertTriangle size={24} />
              </div>
            </div>
          </Card>

          <Card className="bg-gradient-to-br from-red-500 to-red-600 text-white">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-red-100 text-sm">Hết hàng</p>
                <p className="text-3xl font-bold mt-1">5</p>
                <p className="text-red-100 text-sm mt-2 flex items-center gap-1">
                  <AlertTriangle size={14} />
                  Cần nhập gấp
                </p>
              </div>
              <div className="p-3 bg-red-400/50 rounded-xl">
                <Package size={24} />
              </div>
            </div>
          </Card>
        </div>

        {/* Warehouse Tabs */}
        <div className="flex gap-2 overflow-x-auto pb-2">
          {warehouses.map((warehouse) => (
            <button
              key={warehouse.id}
              onClick={() => setSelectedWarehouse(warehouse.id)}
              className={`px-4 py-2 rounded-lg whitespace-nowrap transition-colors ${
                selectedWarehouse === warehouse.id
                  ? 'bg-blue-500 text-white'
                  : 'bg-white hover:bg-gray-50'
              }`}
            >
              <div className="text-left">
                <p className={`font-medium ${selectedWarehouse === warehouse.id ? 'text-white' : 'text-gray-900'}`}>
                  {warehouse.name}
                </p>
                <p className={`text-sm ${selectedWarehouse === warehouse.id ? 'text-blue-100' : 'text-gray-500'}`}>
                  {formatNumber(warehouse.count)} sản phẩm
                </p>
              </div>
            </button>
          ))}
        </div>

        {/* Filters Bar */}
        <div className="flex flex-wrap items-center gap-4">
          <div className="flex-1 min-w-[200px] max-w-md">
            <Input
              placeholder="Tìm kiếm sản phẩm..."
              leftIcon={<Search size={18} />}
            />
          </div>
          <Button variant="outline" icon={<Filter size={16} />}>
            Bộ lọc nâng cao
          </Button>
        </div>

        {/* Inventory Table */}
        <Card padding="none">
          <table className="w-full">
            <thead>
              <tr className="border-b border-gray-200">
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Sản phẩm</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">SKU</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Kho</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Tồn kho</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Đặt trước</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Còn lại</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Giá trị</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Trạng thái</th>
                <th className="px-4 py-3 text-right text-sm font-medium text-gray-600">Thao tác</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {inventoryData.map((item) => (
                <tr key={item.id} className="hover:bg-gray-50">
                  <td className="px-4 py-3">
                    <p className="font-medium text-gray-900">{item.name}</p>
                  </td>
                  <td className="px-4 py-3 text-sm text-gray-600">{item.sku}</td>
                  <td className="px-4 py-3">
                    <Badge variant="default" size="sm">
                      <MapPin size={12} className="mr-1" />
                      {item.warehouse}
                    </Badge>
                  </td>
                  <td className="px-4 py-3 font-medium text-gray-900">
                    {formatNumber(item.stock)}
                  </td>
                  <td className="px-4 py-3 text-gray-600">
                    {formatNumber(item.reserved)}
                  </td>
                  <td className="px-4 py-3">
                    <span className={
                      item.available === 0 ? 'text-red-600 font-medium' :
                      item.available < item.minStock ? 'text-yellow-600 font-medium' :
                      'text-gray-900'
                    }>
                      {formatNumber(item.available)}
                    </span>
                  </td>
                  <td className="px-4 py-3 font-medium text-gray-900">
                    {formatPrice(item.value)}
                  </td>
                  <td className="px-4 py-3">
                    <Badge
                      variant={
                        item.available === 0 ? 'danger' :
                        item.available < item.minStock ? 'warning' :
                        'success'
                      }
                      size="sm"
                    >
                      {item.available === 0 ? 'Hết hàng' :
                       item.available < item.minStock ? 'Sắp hết' :
                       'Còn hàng'}
                    </Badge>
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center justify-end gap-2">
                      <button className="p-2 hover:bg-gray-100 rounded-lg transition-colors">
                        <Edit size={16} className="text-gray-500" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          {/* Pagination */}
          <div className="px-4 py-3 border-t border-gray-200 flex items-center justify-between">
            <p className="text-sm text-gray-500">
              Hiển thị 1-{inventoryData.length} của {inventoryData.length} sản phẩm
            </p>
            <div className="flex items-center gap-2">
              <Button variant="outline" size="sm" disabled>
                Trước
              </Button>
              <Button variant="outline" size="sm">
                1
              </Button>
              <Button variant="outline" size="sm" disabled>
                Sau
              </Button>
            </div>
          </div>
        </Card>
      </div>
    </PageContainer>
  );
};

export default InventoryPage;
