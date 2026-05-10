import React, { useState } from 'react';
import { X, AlertTriangle, RefreshCw } from 'lucide-react';
import { Button } from '@/components/common';
import { orderApi } from '@/api/endpoints/order';

interface OrderCancelModalProps {
  orderId: number;
  onSuccess: () => void;
  onClose: () => void;
}

const CANCEL_REASONS = [
  { value: 'customer_request', label: 'Khách hàng yêu cầu hủy' },
  { value: 'out_of_stock', label: 'Hết hàng' },
  { value: 'cannot_contact', label: 'Không liên lạc được khách' },
  { value: 'wrong_address', label: 'Địa chỉ giao hàng không chính xác' },
  { value: 'duplicate_order', label: 'Đơn hàng trùng lặp' },
  { value: 'fraud_suspicion', label: 'Nghi ngờ gian lận' },
  { value: 'other', label: 'Lý do khác' },
];

export const OrderCancelModal: React.FC<OrderCancelModalProps> = ({
  orderId,
  onSuccess,
  onClose,
}) => {
  const [reason, setReason] = useState('');
  const [notes, setNotes] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async () => {
    if (!reason) {
      setError('Vui lòng chọn lý do hủy');
      return;
    }

    if (reason === 'other' && !notes.trim()) {
      setError('Vui lòng nhập lý do hủy');
      return;
    }

    setLoading(true);
    setError(null);

    try {
      const cancelReason = reason === 'other' ? notes : notes ? `${reason}: ${notes}` : reason;
      await orderApi.cancel(orderId, cancelReason);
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
          <div className="flex items-center gap-2">
            <AlertTriangle className="text-red-500" size={20} />
            <h3 className="text-lg font-semibold text-gray-900">Hủy đơn hàng</h3>
          </div>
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

          <div className="p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
            <p className="text-sm text-yellow-700">
              <strong>Lưu ý:</strong> Việc hủy đơn hàng không thể hoàn tác. Hàng tồn kho sẽ được hoàn trả.
            </p>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Lý do hủy <span className="text-red-500">*</span>
            </label>
            <select
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500"
            >
              <option value="">-- Chọn lý do --</option>
              {CANCEL_REASONS.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Ghi chú bổ sung
            </label>
            <textarea
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="Nhập thêm thông tin nếu cần..."
              rows={3}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 resize-none"
            />
          </div>
        </div>

        {/* Footer */}
        <div className="flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-200">
          <Button variant="outline" onClick={onClose} disabled={loading}>
            Quay lại
          </Button>
          <Button variant="danger" onClick={handleSubmit} disabled={loading || !reason}>
            {loading ? (
              <>
                <RefreshCw size={16} className="animate-spin mr-2" />
                Đang hủy...
              </>
            ) : (
              'Xác nhận hủy'
            )}
          </Button>
        </div>
      </div>
    </div>
  );
};
