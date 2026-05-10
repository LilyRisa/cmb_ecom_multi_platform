import React, { useState } from 'react';
import {
  Package,
  Search,
  Plus,
  Filter,
  Grid,
  List,
  MoreVertical,
  Edit,
  Copy,
  Trash2,
  Upload,
  Download,
  RefreshCw,
  Image as ImageIcon,
} from 'lucide-react';
import { PageContainer, Card, CardHeader } from '@/components/layout';
import { Button, Badge, Input } from '@/components/common';

const products = [
  { id: 1, name: 'Áo Thun Nam Basic', sku: 'ATS-BASIC-001', price: 299000, stock: 150, status: 'active', image: null, category: 'Thời trang' },
  { id: 2, name: 'Quần Jean Nữ Skinny', sku: 'QJN-SKIN-002', price: 499000, stock: 85, status: 'active', image: null, category: 'Thời trang' },
  { id: 3, name: 'Giày Thể Thao Nam', sku: 'GTT-NIKE-003', price: 899000, stock: 12, status: 'low_stock', image: null, category: 'Giày dép' },
  { id: 4, name: 'Túi Xách Da Nữ', sku: 'TXD-MINI-004', price: 699000, stock: 0, status: 'out_of_stock', image: null, category: 'Túi xách' },
  { id: 5, name: 'Áo Khoác Nam', sku: 'AK-NYLON-005', price: 599000, stock: 45, status: 'active', image: null, category: 'Thời trang' },
];

const ProductListPage: React.FC = () => {
  const [viewMode, setViewMode] = useState<'grid' | 'list'>('list');
  const [selectedProducts, setSelectedProducts] = useState<number[]>([]);

  const toggleSelectAll = () => {
    if (selectedProducts.length === products.length) {
      setSelectedProducts([]);
    } else {
      setSelectedProducts(products.map((p) => p.id));
    }
  };

  const toggleSelect = (id: number) => {
    setSelectedProducts((prev) =>
      prev.includes(id) ? prev.filter((p) => p !== id) : [...prev, id]
    );
  };

  const formatPrice = (price: number) => {
    return new Intl.NumberFormat('vi-VN', {
      style: 'currency',
      currency: 'VND',
    }).format(price);
  };

  return (
    <PageContainer
      title="Sản phẩm"
      subtitle="Quản lý danh sách sản phẩm và biến thể"
      breadcrumbs={[
        { label: 'Trang chủ', path: '/dashboard' },
        { label: 'Sản phẩm' },
      ]}
      actions={
        <>
          <Button variant="outline" icon={<Upload size={16} />}>
            Nhập Excel
          </Button>
          <Button variant="outline" icon={<Download size={16} />}>
            Xuất Excel
          </Button>
          <Button icon={<Plus size={16} />}>
            Thêm sản phẩm
          </Button>
        </>
      }
    >
      <div className="p-6 space-y-6">
        {/* Filters Bar */}
        <div className="flex flex-wrap items-center gap-4">
          <div className="flex-1 min-w-[200px] max-w-md">
            <Input
              placeholder="Tìm kiếm sản phẩm..."
              leftIcon={<Search size={18} />}
            />
          </div>
          <Button variant="outline" icon={<Filter size={16} />}>
            Bộ lọc
          </Button>
          <Button variant="outline" icon={<RefreshCw size={16} />}>
            Đồng bộ
          </Button>
          <div className="flex items-center gap-1 bg-gray-100 rounded-lg p-1">
            <button
              onClick={() => setViewMode('list')}
              className={`p-2 rounded-md transition-colors ${viewMode === 'list' ? 'bg-white shadow-sm' : 'hover:bg-gray-200'}`}
            >
              <List size={18} />
            </button>
            <button
              onClick={() => setViewMode('grid')}
              className={`p-2 rounded-md transition-colors ${viewMode === 'grid' ? 'bg-white shadow-sm' : 'hover:bg-gray-200'}`}
            >
              <Grid size={18} />
            </button>
          </div>
        </div>

        {/* Bulk Actions */}
        {selectedProducts.length > 0 && (
          <div className="flex items-center gap-4 p-4 bg-blue-50 rounded-lg">
            <span className="text-sm text-blue-700">
              Đã chọn {selectedProducts.length} sản phẩm
            </span>
            <Button variant="ghost" size="sm">
              Xóa
            </Button>
            <Button variant="ghost" size="sm">
              Chỉnh sửa
            </Button>
            <Button variant="ghost" size="sm">
              Đồng bộ
            </Button>
          </div>
        )}

        {/* Products Table */}
        <Card padding="none">
          <table className="w-full">
            <thead>
              <tr className="border-b border-gray-200">
                <th className="px-4 py-3 text-left">
                  <input
                    type="checkbox"
                    checked={selectedProducts.length === products.length}
                    onChange={toggleSelectAll}
                    className="w-4 h-4 rounded border-gray-300"
                  />
                </th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Sản phẩm</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">SKU</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Giá</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Kho</th>
                <th className="px-4 py-3 text-left text-sm font-medium text-gray-600">Trạng thái</th>
                <th className="px-4 py-3 text-right text-sm font-medium text-gray-600">Thao tác</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {products.map((product) => (
                <tr key={product.id} className="hover:bg-gray-50">
                  <td className="px-4 py-3">
                    <input
                      type="checkbox"
                      checked={selectedProducts.includes(product.id)}
                      onChange={() => toggleSelect(product.id)}
                      className="w-4 h-4 rounded border-gray-300"
                    />
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-3">
                      <div className="w-12 h-12 bg-gray-100 rounded-lg flex items-center justify-center">
                        {product.image ? (
                          <img src={product.image} alt={product.name} className="w-full h-full object-cover rounded-lg" />
                        ) : (
                          <ImageIcon size={24} className="text-gray-400" />
                        )}
                      </div>
                      <div>
                        <p className="font-medium text-gray-900">{product.name}</p>
                        <p className="text-sm text-gray-500">{product.category}</p>
                      </div>
                    </div>
                  </td>
                  <td className="px-4 py-3 text-sm text-gray-600">{product.sku}</td>
                  <td className="px-4 py-3 font-medium text-gray-900">{formatPrice(product.price)}</td>
                  <td className="px-4 py-3">
                    <span className={
                      product.stock === 0 ? 'text-red-600 font-medium' :
                      product.stock < 20 ? 'text-yellow-600 font-medium' :
                      'text-gray-900'
                    }>
                      {product.stock}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <Badge
                      variant={
                        product.status === 'active' ? 'success' :
                        product.status === 'low_stock' ? 'warning' :
                        product.status === 'out_of_stock' ? 'danger' : 'default'
                      }
                      size="sm"
                    >
                      {product.status === 'active' ? 'Đang bán' :
                       product.status === 'low_stock' ? 'Sắp hết' :
                       product.status === 'out_of_stock' ? 'Hết hàng' : product.status}
                    </Badge>
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center justify-end gap-2">
                      <button className="p-2 hover:bg-gray-100 rounded-lg transition-colors">
                        <Edit size={16} className="text-gray-500" />
                      </button>
                      <button className="p-2 hover:bg-gray-100 rounded-lg transition-colors">
                        <Copy size={16} className="text-gray-500" />
                      </button>
                      <button className="p-2 hover:bg-red-50 rounded-lg transition-colors">
                        <Trash2 size={16} className="text-red-500" />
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
              Hiển thị 1-{products.length} của {products.length} sản phẩm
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

export default ProductListPage;
