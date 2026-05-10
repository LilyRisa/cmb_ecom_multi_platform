import React from 'react';
import { Button } from '@/components/common';

interface BulkActionsBarProps {
  selectedCount: number;
  onClearSelection: () => void;
  onPrintWaybill: () => void;
  onUpdateStatus: () => void;
  onCancelOrders?: () => void;
}

export const BulkActionsBar: React.FC<BulkActionsBarProps> = ({
  selectedCount,
  onClearSelection,
  onPrintWaybill,
  onUpdateStatus,
  onCancelOrders,
}) => {
  return (
    <div className="bg-blue-50 border border-blue-200 rounded-lg px-4 py-3 flex items-center justify-between">
      <div className="flex items-center gap-4">
        <span className="text-sm font-medium text-blue-700">
          Đã chọn {selectedCount} đơn hàng
        </span>
        <button
          onClick={onClearSelection}
          className="text-sm text-gray-500 hover:text-gray-700"
        >
          Hủy chọn
        </button>
      </div>
      <div className="flex items-center gap-2">
        <Button
          variant="outline"
          size="sm"
          onClick={onPrintWaybill}
        >
          In vận đơn
        </Button>
        <Button
          variant="outline"
          size="sm"
          onClick={onUpdateStatus}
        >
          Cập nhật trạng thái
        </Button>
        {onCancelOrders && (
          <Button
            variant="outline"
            size="sm"
            onClick={onCancelOrders}
          >
            Hủy đơn
          </Button>
        )}
      </div>
    </div>
  );
};
