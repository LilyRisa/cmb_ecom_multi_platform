import React, { useState } from 'react';
import { X, RefreshCw } from 'lucide-react';
import { Button } from '@/components/common';
import { OrderStatus, ORDER_STATUS_LABELS } from '@/types/order';
import { orderApi } from '@/api/endpoints/order';

interface OrderStatusModalProps {
  orderIds: number[];
  onSuccess: () => void;
  onClose: () => void;
}

const AVAILABLE_STATUSES: { value: OrderStatus; label: string; description: string }[] = [
  { value: 'confirmed', label: 'Đã xác nhận', description: 'Xác nhận đơn hàng để bắt đầu xử lý' },
  { value: 'processing', label: 'Đang xử lý', description: 'Đơn hàng đang được chuẩn bị' },
  { value: 'shipped', label: 'Đã giao cho ĐVVC', description: 'Đã bàn giao cho đơn vị vận chuyển' },
  { value: 'delivered', label: 'Đã giao hàng', description: 'Đơn hàng đã được giao thành công' },
  { value: 'cancelled', label: 'Hủy đơn hàng', description: 'Hủy đơn hàng (không thể hoàn tác)' },
];

export const OrderStatusModal: React.FC<OrderStatusModalProps> = ({
  orderIds,
  onSuccess,
  onClose,
}) => {
  const [selectedStatus, setSelectedStatus] = useState<OrderStatus | ''>('');
  const [notes, setNotes] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async () => {
    if (!selectedStatus) {
      setError('Vui lòng chọn trạng thái');
      return;
    }

    if (orderIds.length === 0) {
      setError('Không có đơn hàng nào được chọn');
      return;
    }

    setLoading(true);
    setError(null);

    try {
      if (orderIds.length === 1) {
        await orderApi.updateStatus(orderIds[0], selectedStatus, notes || undefined);
      } else {
        await orderApi.bulkUpdateStatus(orderIds, selectedStatus);
      }
      onSuccess();
    } catch (err: any) {
      setError(err.response?.data?.message || 'Có lỗi xảy ra');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center">
      <div className="absolute inset-0 bg-black/50" onClick={onClose}></div>
      <div className="relative bg-white rounded-lg shadow-xl w-full max-w-md mx-4">
        {/* Header */}
        <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-semibold text-gray-900">
            Cập nhật trạng thái ({orderIds.length} đơn)
          </h3>
          <button
            onClick={onClose}
            className="text-gray-400 hover:text-gray-600"
          >
            <X size={20} />
          </button>
        </div>

        {/* Content */}
        <div className="px-6 py-4 space-y-4">
          {error && (
            <div className="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
              {error}
            </div>
          )}

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Chọn trạng thái mới
            </label>
            <div className="space-y-2">
              {AVAILABLE_STATUSES.map((status) => (
                <label
                  key={status.value}
                  className={`flex items-start p-3 border rounded-lg cursor-pointer transition-colors ${
                    selectedStatus === status.value
                      ? 'border-blue-500 bg-blue-50'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <input
                    type="radio"
                    name="status"
                    value={status.value}
                    checked={selectedStatus === status.value}
                    onChange={(e) => setSelectedStatus(e.target.value as OrderStatus)}
                    className="mt-1 mr-3"
                  />
                  <div>
                    <div className="font-medium text-gray-900">{status.label}</div>
                    <div className="text-xs text-gray-500">{status.description}</div>
                  </div>
                </label>
              ))}
            </div>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Ghi chú (tùy chọn)
            </label>
            <textarea
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="Nhập ghi chú cho việc cập nhật trạng thái..."
              rows={3}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 resize-none"
            />
          </div>
        </div>

        {/* Footer */}
        <div className="flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-200">
          <Button variant="outline" onClick={onClose} disabled={loading}>
            Hủy
          </Button>
          <Button onClick={handleSubmit} disabled={loading || !selectedStatus}>
            {loading ? (
              <>
                <RefreshCw size={16} className="animate-spin mr-2" />
                Đang xử lý...
              </>
            ) : (
              'Cập nhật'
            )}
          </Button>
        </div>
      </div>
    </div>
  );
};
