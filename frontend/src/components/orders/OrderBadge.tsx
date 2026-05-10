import React from 'react';
import { Badge } from '@/components/common';
import {
  OrderStatus,
  OrderSource,
  ORDER_STATUS_LABELS,
  ORDER_SOURCE_LABELS,
} from '@/types/order';

interface OrderStatusBadgeProps {
  status: OrderStatus;
  className?: string;
}

const STATUS_CONFIG: Record<OrderStatus, { variant: 'default' | 'success' | 'warning' | 'danger' | 'info' | 'secondary'; className?: string }> = {
  pending: { variant: 'warning' },
  confirmed: { variant: 'info' },
  processing: { variant: 'info' },
  awaiting_print: { variant: 'warning' },
  ready_to_ship: { variant: 'info' },
  picking_up: { variant: 'info' },
  shipped: { variant: 'info' },
  in_transit: { variant: 'info' },
  delivered: { variant: 'success' },
  cancelled: { variant: 'danger' },
  on_hold: { variant: 'secondary' },
  partially_shipped: { variant: 'info' },
  failed_delivery: { variant: 'danger' },
};

export const OrderStatusBadge: React.FC<OrderStatusBadgeProps> = ({ status, className = '' }) => {
  const config = STATUS_CONFIG[status] || { variant: 'default' as const };
  const label = ORDER_STATUS_LABELS[status] || status;

  return (
    <Badge variant={config.variant} size="sm" className={className}>
      {label}
    </Badge>
  );
};

interface PaymentBadgeProps {
  isCod?: boolean;
  className?: string;
}

export const PaymentBadge: React.FC<PaymentBadgeProps> = ({ isCod, className = '' }) => {
  return (
    <Badge
      variant={isCod ? 'warning' : 'success'}
      size="sm"
      className={className}
    >
      {isCod ? 'COD' : 'Đã thanh toán'}
    </Badge>
  );
};

interface SourceBadgeProps {
  source: OrderSource;
  className?: string;
}

const SOURCE_COLORS: Record<OrderSource, { bg: string; text: string }> = {
  tiktok: { bg: 'bg-pink-100', text: 'text-pink-700' },
  shopee: { bg: 'bg-orange-100', text: 'text-orange-700' },
  lazada: { bg: 'bg-blue-100', text: 'text-blue-700' },
  manual: { bg: 'bg-gray-100', text: 'text-gray-700' },
};

export const SourceBadge: React.FC<SourceBadgeProps> = ({ source, className = '' }) => {
  const colors = SOURCE_COLORS[source] || SOURCE_COLORS.manual;
  const label = ORDER_SOURCE_LABELS[source] || source;

  return (
    <span
      className={`inline-flex items-center px-2 py-0.5 rounded text-xs font-medium ${colors.bg} ${colors.text} ${className}`}
    >
      {label}
    </span>
  );
};

interface TikTokStatusBadgeProps {
  status: string;
  className?: string;
}

const TIKTOK_STATUS_CONFIG: Record<string, { variant: 'default' | 'success' | 'warning' | 'danger' | 'info' | 'secondary' }> = {
  UNPAID: { variant: 'warning' },
  ON_HOLD: { variant: 'secondary' },
  AWAITING_SHIPMENT: { variant: 'info' },
  PARTIALLY_SHIPPING: { variant: 'info' },
  AWAITING_COLLECTION: { variant: 'info' },
  IN_TRANSIT: { variant: 'info' },
  DELIVERED: { variant: 'success' },
  COMPLETED: { variant: 'success' },
  CANCELLED: { variant: 'danger' },
};

const TIKTOK_STATUS_LABELS: Record<string, string> = {
  UNPAID: 'Chưa thanh toán',
  ON_HOLD: 'Đang chờ xử lý',
  AWAITING_SHIPMENT: 'Chờ giao hàng',
  PARTIALLY_SHIPPING: 'Giao một phần',
  AWAITING_COLLECTION: 'Chờ lấy hàng',
  IN_TRANSIT: 'Đang vận chuyển',
  DELIVERED: 'Đã giao hàng',
  COMPLETED: 'Hoàn thành',
  CANCELLED: 'Đã hủy',
};

export const TikTokStatusBadge: React.FC<TikTokStatusBadgeProps> = ({ status, className = '' }) => {
  const config = TIKTOK_STATUS_CONFIG[status] || { variant: 'default' as const };
  const label = TIKTOK_STATUS_LABELS[status] || status;

  return (
    <Badge variant={config.variant} size="sm" className={className}>
      {label}
    </Badge>
  );
};
