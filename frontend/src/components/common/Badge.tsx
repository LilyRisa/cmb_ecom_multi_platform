import React from 'react';

interface BadgeProps {
  variant?: 'default' | 'success' | 'warning' | 'danger' | 'info' | 'secondary';
  size?: 'sm' | 'md';
  children: React.ReactNode;
  className?: string;
}

export const Badge: React.FC<BadgeProps> = ({
  variant = 'default',
  size = 'md',
  children,
  className = '',
}) => {
  const variantClasses = {
    default: 'bg-gray-100 text-gray-700',
    success: 'bg-green-100 text-green-700',
    warning: 'bg-yellow-100 text-yellow-700',
    danger: 'bg-red-100 text-red-700',
    info: 'bg-blue-100 text-blue-700',
    secondary: 'bg-purple-100 text-purple-700',
  };

  const sizeClasses = {
    sm: 'px-2 py-0.5 text-xs',
    md: 'px-2.5 py-1 text-sm',
  };

  return (
    <span className={`inline-flex items-center font-medium rounded-full ${variantClasses[variant]} ${sizeClasses[size]} ${className}`}>
      {children}
    </span>
  );
};

interface StatusBadgeProps {
  status: string;
  className?: string;
}

const statusConfig: Record<string, { variant: BadgeProps['variant']; label: string }> = {
  pending: { variant: 'warning', label: 'Chờ xử lý' },
  confirmed: { variant: 'info', label: 'Đã xác nhận' },
  processing: { variant: 'info', label: 'Đang xử lý' },
  shipped: { variant: 'info', label: 'Đã gửi' },
  delivered: { variant: 'success', label: 'Đã giao' },
  cancelled: { variant: 'danger', label: 'Đã hủy' },
  active: { variant: 'success', label: 'Hoạt động' },
  inactive: { variant: 'default', label: 'Không hoạt động' },
  low_stock: { variant: 'warning', label: 'Sắp hết' },
  out_of_stock: { variant: 'danger', label: 'Hết hàng' },
  in_stock: { variant: 'success', label: 'Còn hàng' },
};

export const StatusBadge: React.FC<StatusBadgeProps> = ({ status, className = '' }) => {
  const config = statusConfig[status.toLowerCase()] || { variant: 'default' as const, label: status };

  return (
    <Badge variant={config.variant} size="sm" className={className}>
      {config.label}
    </Badge>
  );
};
