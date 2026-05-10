import React, { useEffect, useState } from 'react';
import {
  X,
  Clock,
  Package,
  Truck,
  CheckCircle,
  MapPin,
  Phone,
  Mail,
  User,
  CreditCard,
  ShoppingBag,
  AlertTriangle,
  FileText,
  History,
  RefreshCw,
  Printer,
} from 'lucide-react';
import { Button } from '@/components/common';
import { OrderStatusBadge, PaymentBadge, SourceBadge, TikTokStatusBadge } from './OrderBadge';
import { OrderStatusModal } from './OrderStatusModal';
import { OrderCancelModal } from './OrderCancelModal';
import { orderApi } from '@/api/endpoints/order';
import { Order, OrderItem, ORDER_STATUS_LABELS } from '@/types/order';

interface OrderDetailDrawerProps {
  orderId: number;
  onClose: () => void;
  onStatusUpdate: () => void;
}

export const OrderDetailDrawer: React.FC<OrderDetailDrawerProps> = ({
  orderId,
  onClose,
  onStatusUpdate,
}) => {
  const [order, setOrder] = useState<Order | null>(null);
  const [loading, setLoading] = useState(true);
  const [activeTab, setActiveTab] = useState<'info' | 'items' | 'history'>('info');
  const [showStatusModal, setShowStatusModal] = useState(false);
  const [showCancelModal, setShowCancelModal] = useState(false);

  useEffect(() => {
    fetchOrder();
  }, [orderId]);

  const fetchOrder = async () => {
    setLoading(true);
    try {
      const response = await orderApi.detail(orderId);
      setOrder(response.data);
    } catch (error) {
      console.error('Failed to fetch order:', error);
    } finally {
      setLoading(false);
    }
  };

  const formatPrice = (price: number, currency: string = 'VND') => {
    return new Intl.NumberFormat('vi-VN', {
      style: 'currency',
      currency: currency,
      minimumFractionDigits: 0,
    }).format(price);
  };

  const formatDate = (dateStr: string) => {
    return new Date(dateStr).toLocaleDateString('vi-VN', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  const getTikTokPlatformStatus = () => {
    if (!order?.tiktok_data) return null;
    const platformStatus = order.tiktok_data.platform_order_id ? 'AWAITING_SHIPMENT' : 'PENDING';
    return platformStatus;
  };

  if (loading) {
    return (
      <div className="fixed inset-0 z-50 flex justify-end">
        <div className="absolute inset-0 bg-black/50" onClick={onClose}></div>
        <div className="relative w-full max-w-2xl bg-white shadow-xl flex items-center justify-center">
          <RefreshCw size={32} className="animate-spin text-blue-500" />
        </div>
      </div>
    );
  }

  if (!order) {
    return null;
  }

  const shippingAddress = order.shipping_address;

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <div className="absolute inset-0 bg-black/50" onClick={onClose}></div>
      <div className="relative w-full max-w-2xl bg-white shadow-xl flex flex-col">
        {/* Header */}
        <div className="flex-shrink-0 flex items-center justify-between px-6 py-4 border-b border-gray-200 bg-gray-50">
          <div>
            <div className="flex items-center gap-3">
              <h2 className="text-xl font-bold text-gray-900">
                Chi tiết đơn hàng #{order.order_number}
              </h2>
              <SourceBadge source={order.source} />
            </div>
            <div className="flex items-center gap-2 mt-1">
              <span className="text-sm text-gray-500">
                Ngày đặt: {formatDate(order.order_date)}
              </span>
              {order.external_order_id && (
                <>
                  <span className="text-gray-300">|</span>
                  <span className="text-sm text-gray-500">
                    {order.external_platform?.toUpperCase()}: {order.external_order_id}
                  </span>
                </>
              )}
            </div>
          </div>
          <button
            onClick={onClose}
            className="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg"
          >
            <X size={20} />
          </button>
        </div>

        {/* Tabs */}
        <div className="flex-shrink-0 border-b border-gray-200 px-6 bg-white">
          <div className="flex gap-6">
            {['info', 'items', 'history'].map((tab) => (
              <button
                key={tab}
                onClick={() => setActiveTab(tab as typeof activeTab)}
                className={`py-3 text-sm font-medium border-b-2 transition-colors ${
                  activeTab === tab
                    ? 'border-blue-500 text-blue-600'
                    : 'border-transparent text-gray-500 hover:text-gray-700'
                }`}
              >
                {tab === 'info' ? 'Thông tin' : tab === 'items' ? 'Sản phẩm' : 'Lịch sử'}
              </button>
            ))}
          </div>
        </div>

        {/* Content */}
        <div className="flex-1 overflow-y-auto">
          {activeTab === 'info' && (
            <div className="p-6 space-y-6">
              {/* Status & Actions */}
              <div className="bg-blue-50 border border-blue-200 rounded-lg p-4">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-4">
                    <div>
                      <div className="text-sm text-gray-500 mb-1">Trạng thái đơn hàng</div>
                      <div className="flex items-center gap-2">
                        <OrderStatusBadge status={order.status} />
                        {order.tiktok_data && (
                          <TikTokStatusBadge status={order.tiktok_data.platform_order_id ? 'AWAITING_SHIPMENT' : 'PENDING'} />
                        )}
                      </div>
                    </div>
                    <div className="h-10 w-px bg-blue-200"></div>
                    <div>
                      <div className="text-sm text-gray-500 mb-1">Thanh toán</div>
                      <div className="flex items-center gap-2">
                        <PaymentBadge isCod={order.tiktok_data?.is_cod} />
                        <span className="font-medium">{formatPrice(order.total_amount, order.currency)}</span>
                      </div>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => setShowStatusModal(true)}
                    >
                      Cập nhật trạng thái
                    </Button>
                    {order.status !== 'cancelled' && order.status !== 'delivered' && (
                      <Button
                        variant="outline"
                        size="sm"
                        className="text-red-600 border-red-200 hover:bg-red-50"
                        onClick={() => setShowCancelModal(true)}
                      >
                        Hủy đơn
                      </Button>
                    )}
                  </div>
                </div>

                {/* Buyer Request Cancel Warning */}
                {order.tiktok_data?.is_buyer_request_cancel && (
                  <div className="mt-4 flex items-center gap-2 p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <AlertTriangle className="text-yellow-600" size={18} />
                    <span className="text-sm text-yellow-700">
                      Khách hàng đã yêu cầu hủy đơn hàng này
                    </span>
                  </div>
                )}
              </div>

              {/* Customer Info */}
              <div className="bg-white border border-gray-200 rounded-lg">
                <div className="px-4 py-3 border-b border-gray-200 bg-gray-50 rounded-t-lg">
                  <div className="flex items-center gap-2 text-gray-700 font-medium">
                    <User size={18} />
                    Thông tin khách hàng
                  </div>
                </div>
                <div className="p-4">
                  <div className="grid grid-cols-2 gap-4">
                    <div>
                      <div className="text-sm text-gray-500">Tên khách hàng</div>
                      <div className="font-medium">{order.customer_name || 'N/A'}</div>
                    </div>
                    <div>
                      <div className="text-sm text-gray-500">Số điện thoại</div>
                      <div className="font-medium flex items-center gap-1">
                        <Phone size={14} />
                        {order.customer_phone || 'N/A'}
                      </div>
                    </div>
                    <div>
                      <div className="text-sm text-gray-500">Email</div>
                      <div className="font-medium flex items-center gap-1">
                        <Mail size={14} />
                        {order.customer_email || 'N/A'}
                      </div>
                    </div>
                    <div>
                      <div className="text-sm text-gray-500">Mã người dùng TikTok</div>
                      <div className="font-medium">{order.tiktok_data?.user_id || 'N/A'}</div>
                    </div>
                  </div>

                  {order.customer_notes && (
                    <div className="mt-4 p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                      <div className="text-sm text-yellow-700">
                        <strong>Lời nhắn từ khách:</strong> {order.customer_notes}
                      </div>
                    </div>
                  )}
                </div>
              </div>

              {/* Shipping Address */}
              <div className="bg-white border border-gray-200 rounded-lg">
                <div className="px-4 py-3 border-b border-gray-200 bg-gray-50 rounded-t-lg">
                  <div className="flex items-center gap-2 text-gray-700 font-medium">
                    <MapPin size={18} />
                    Địa chỉ giao hàng
                  </div>
                </div>
                <div className="p-4">
                  {shippingAddress ? (
                    <div>
                      <div className="font-medium">
                        {shippingAddress.recipient_name || order.customer_name}
                      </div>
                      <div className="text-sm text-gray-600 mt-1">
                        {shippingAddress.phone}
                      </div>
                      <div className="text-sm text-gray-600 mt-1">
                        {shippingAddress.full_address || [
                          shippingAddress.address1,
                          shippingAddress.address2,
                          shippingAddress.district,
                          shippingAddress.city,
                          shippingAddress.country,
                        ].filter(Boolean).join(', ')}
                      </div>
                      {order.tiktok_data?.has_updated_recipient_address && (
                        <div className="mt-2 flex items-center gap-1 text-sm text-orange-600">
                          <AlertTriangle size={14} />
                          Địa chỉ đã được cập nhật bởi khách hàng
                        </div>
                      )}
                    </div>
                  ) : (
                    <div className="text-gray-500">Không có thông tin địa chỉ</div>
                  )}
                </div>
              </div>

              {/* Shipping Info */}
              {order.tiktok_data && (
                <div className="bg-white border border-gray-200 rounded-lg">
                  <div className="px-4 py-3 border-b border-gray-200 bg-gray-50 rounded-t-lg">
                    <div className="flex items-center gap-2 text-gray-700 font-medium">
                      <Truck size={18} />
                      Thông tin vận chuyển
                    </div>
                  </div>
                  <div className="p-4">
                    <div className="grid grid-cols-2 gap-4">
                      <div>
                        <div className="text-sm text-gray-500">Phương thức giao hàng</div>
                        <div className="font-medium">
                          {order.tiktok_data.delivery_option_name || order.tiktok_data.shipping_type || 'N/A'}
                        </div>
                      </div>
                      <div>
                        <div className="text-sm text-gray-500">Loại vận chuyển</div>
                        <div className="font-medium">
                          {order.tiktok_data.fulfillment_type === 'FULFILLMENT_BY_SELLER' ? 'Tự giao' :
                           order.tiktok_data.fulfillment_type === 'FULFILLMENT_BY_TIKTOK' ? 'TikTok giao' : 'N/A'}
                        </div>
                      </div>
                      {order.fulfillment?.tracking_number && (
                        <>
                          <div>
                            <div className="text-sm text-gray-500">Mã vận đơn</div>
                            <div className="font-medium">{order.fulfillment.tracking_number}</div>
                          </div>
                          <div>
                            <div className="text-sm text-gray-500">Đơn vị vận chuyển</div>
                            <div className="font-medium">{order.fulfillment.carrier || 'N/A'}</div>
                          </div>
                        </>
                      )}
                    </div>
                  </div>
                </div>
              )}

              {/* Payment Summary */}
              <div className="bg-white border border-gray-200 rounded-lg">
                <div className="px-4 py-3 border-b border-gray-200 bg-gray-50 rounded-t-lg">
                  <div className="flex items-center gap-2 text-gray-700 font-medium">
                    <CreditCard size={18} />
                    Thông tin thanh toán
                  </div>
                </div>
                <div className="p-4">
                  <div className="space-y-2">
                    <div className="flex justify-between text-sm">
                      <span className="text-gray-500">Tổng tiền sản phẩm</span>
                      <span>{formatPrice(order.subtotal, order.currency)}</span>
                    </div>
                    <div className="flex justify-between text-sm">
                      <span className="text-gray-500">Phí vận chuyển</span>
                      <span>{formatPrice(order.shipping_amount, order.currency)}</span>
                    </div>
                    {order.discount_amount > 0 && (
                      <div className="flex justify-between text-sm text-green-600">
                        <span>Giảm giá</span>
                        <span>-{formatPrice(order.discount_amount, order.currency)}</span>
                      </div>
                    )}
                    {order.tax_amount > 0 && (
                      <div className="flex justify-between text-sm">
                        <span className="text-gray-500">Thuế</span>
                        <span>{formatPrice(order.tax_amount, order.currency)}</span>
                      </div>
                    )}
                    <div className="flex justify-between font-medium text-base pt-2 border-t border-gray-200">
                      <span>Tổng cộng</span>
                      <span className="text-blue-600">{formatPrice(order.total_amount, order.currency)}</span>
                    </div>
                  </div>
                </div>
              </div>

              {/* Seller Note */}
              {order.seller_note && (
                <div className="bg-gray-50 border border-gray-200 rounded-lg p-4">
                  <div className="flex items-center gap-2 text-gray-700 font-medium mb-2">
                    <FileText size={18} />
                    Ghi chú từ hệ thống
                  </div>
                  <div className="text-sm text-gray-600">{order.seller_note}</div>
                </div>
              )}
            </div>
          )}

          {activeTab === 'items' && (
            <div className="p-6">
              <div className="space-y-4">
                {order.items?.map((item) => (
                  <div
                    key={item.id}
                    className="flex gap-4 p-4 bg-white border border-gray-200 rounded-lg"
                  >
                    {item.image_url ? (
                      <img
                        src={item.image_url}
                        alt={item.product_name}
                        className="w-20 h-20 object-cover rounded-lg"
                      />
                    ) : (
                      <div className="w-20 h-20 bg-gray-100 rounded-lg flex items-center justify-center">
                        <Package size={24} className="text-gray-400" />
                      </div>
                    )}
                    <div className="flex-1">
                      <div className="font-medium text-gray-900">{item.product_name}</div>
                      {item.variant_name && (
                        <div className="text-sm text-gray-500">{item.variant_name}</div>
                      )}
                      {item.sku && (
                        <div className="text-xs text-gray-400">SKU: {item.sku}</div>
                      )}
                    </div>
                    <div className="text-right">
                      <div className="font-medium">{formatPrice(item.unit_price, order.currency)}</div>
                      <div className="text-sm text-gray-500">x{item.quantity}</div>
                      <div className="font-medium text-blue-600 mt-1">
                        {formatPrice(item.total_amount, order.currency)}
                      </div>
                    </div>
                  </div>
                ))}

                {(!order.items || order.items.length === 0) && (
                  <div className="text-center py-8 text-gray-500">
                    Không có sản phẩm nào
                  </div>
                )}
              </div>

              {/* Order Summary */}
              <div className="mt-6 p-4 bg-gray-50 border border-gray-200 rounded-lg">
                <div className="space-y-2">
                  <div className="flex justify-between text-sm">
                    <span className="text-gray-500">Tổng sản phẩm</span>
                    <span>{order.items?.length || 0}</span>
                  </div>
                  <div className="flex justify-between text-sm">
                    <span className="text-gray-500">Tổng số lượng</span>
                    <span>{order.items?.reduce((sum, item) => sum + item.quantity, 0) || 0}</span>
                  </div>
                </div>
              </div>
            </div>
          )}

          {activeTab === 'history' && (
            <div className="p-6">
              <div className="space-y-4">
                {order.status_history && order.status_history.length > 0 ? (
                  order.status_history.map((history, index) => (
                    <div key={history.id} className="flex gap-4">
                      <div className="flex flex-col items-center">
                        <div className="w-3 h-3 rounded-full bg-blue-500"></div>
                        {index < order.status_history.length - 1 && (
                          <div className="w-0.5 h-full bg-gray-200 mt-1"></div>
                        )}
                      </div>
                      <div className="flex-1 pb-6">
                        <div className="flex items-center gap-2">
                          <span className="font-medium">{ORDER_STATUS_LABELS[history.status as keyof typeof ORDER_STATUS_LABELS] || history.status}</span>
                        </div>
                        {history.notes && (
                          <div className="text-sm text-gray-500 mt-1">{history.notes}</div>
                        )}
                        <div className="text-xs text-gray-400 mt-1">
                          {formatDate(history.created_at)}
                        </div>
                      </div>
                    </div>
                  ))
                ) : (
                  <div className="text-center py-8 text-gray-500">
                    Chưa có lịch sử trạng thái
                  </div>
                )}
              </div>
            </div>
          )}
        </div>

        {/* Footer Actions */}
        <div className="flex-shrink-0 flex items-center justify-between px-6 py-4 border-t border-gray-200 bg-gray-50">
          <div className="text-sm text-gray-500">
            Cập nhật lần cuối: {formatDate(order.updated_at)}
          </div>
          <div className="flex items-center gap-2">
            <Button variant="outline" size="sm" icon={<Printer size={16} />}>
              In đơn
            </Button>
            <Button
              variant="outline"
              size="sm"
              icon={<RefreshCw size={16} />}
              onClick={fetchOrder}
            >
              Làm mới
            </Button>
          </div>
        </div>
      </div>

      {/* Modals */}
      {showStatusModal && (
        <OrderStatusModal
          orderIds={[orderId]}
          onSuccess={() => {
            setShowStatusModal(false);
            fetchOrder();
            onStatusUpdate();
          }}
          onClose={() => setShowStatusModal(false)}
        />
      )}

      {showCancelModal && (
        <OrderCancelModal
          orderId={orderId}
          onSuccess={() => {
            setShowCancelModal(false);
            fetchOrder();
            onStatusUpdate();
          }}
          onClose={() => setShowCancelModal(false)}
        />
      )}
    </div>
  );
};
