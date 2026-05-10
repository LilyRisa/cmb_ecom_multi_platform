export type OrderStatus =
  | 'pending'
  | 'confirmed'
  | 'processing'
  | 'awaiting_print'
  | 'ready_to_ship'
  | 'picking_up'
  | 'shipped'
  | 'in_transit'
  | 'delivered'
  | 'cancelled'
  | 'on_hold'
  | 'partially_shipped'
  | 'failed_delivery';

export type OrderSource = 'manual' | 'tiktok' | 'shopee' | 'lazada';

// Workflow status chi tiết hơn
export type WorkflowStatus =
  | 'pending'
  | 'confirmed'
  | 'preparing'
  | 'awaiting_print'
  | 'printed'
  | 'ready_to_ship'
  | 'picking_up'
  | 'picked_up'
  | 'in_transit'
  | 'out_for_delivery'
  | 'delivered'
  | 'failed'
  | 'returned'
  | 'cancelled';

// Print status
export type PrintStatus = 'pending' | 'printed' | 'failed';

export interface ShippingAddress {
  recipient_name?: string;
  phone?: string;
  address1?: string;
  address2?: string;
  city?: string;
  state?: string;
  district?: string;
  zip_code?: string;
  country?: string;
  full_address?: string;
}

export interface TikTokData {
  user_id?: string;
  buyer_nickname?: string;
  buyer_avatar?: string;
  is_cod?: boolean;
  is_exchange_order?: boolean;
  is_replacement_order?: boolean;
  is_subscription_order?: boolean;
  is_sample_order?: boolean;
  is_buyer_request_cancel?: boolean;
  fulfillment_type?: string;
  shipping_type?: string;
  shipping_provider?: string;
  tracking_number?: string;
  delivery_option_id?: string;
  delivery_option_name?: string;
  order_type?: string;
  cancel_reason?: string;
  cancellation_initiator?: string;
  cancel_time?: string;
  pickup_id?: string;
  awb_number?: string;
  split_or_combine_tag?: string;
  auto_combine_group_id?: string;
  has_updated_recipient_address?: boolean;
  platform_order_id?: string;
}

export interface OrderItem {
  id: number;
  order_id: number;
  variant_id?: number;
  external_item_id?: string;
  product_name: string;
  variant_name?: string;
  sku?: string;
  quantity: number;
  unit_price: number;
  discount_amount: number;
  total_amount: number;
  image_url?: string;
  tiktok_sku_info?: TikTokSkuInfo;
}

export interface TikTokSkuInfo {
  sku_id?: string;
  sku_name?: string;
  sku_type?: string;
  product_id?: string;
  inventory_type?: string;
}

export interface Order {
  id: number;
  tenant_id: number;
  store_id: number;
  order_number: string;
  store_order_id?: string;
  external_order_id?: string;
  external_platform?: string;
  status: OrderStatus;
  workflow_status?: WorkflowStatus;
  print_status?: PrintStatus;
  source: OrderSource;
  subtotal: number;
  discount_amount: number;
  shipping_amount: number;
  tax_amount: number;
  total_amount: number;
  currency: string;
  customer_name?: string;
  customer_email?: string;
  customer_phone?: string;
  shipping_address?: ShippingAddress;
  billing_address?: ShippingAddress;
  customer_notes?: string;
  seller_note?: string;
  internal_notes?: string;
  order_date: string;
  paid_at?: string;
  shipped_at?: string;
  delivered_at?: string;
  handed_over_at?: string;
  handed_over_by?: number;
  carrier_confirmed_at?: string;
  delivery_attempts?: number;
  estimated_delivery?: string;
  printed_at?: string;
  printed_by?: number;
  tiktok_data?: TikTokData;
  items?: OrderItem[];
  fulfillment?: Fulfillment;
  status_history?: OrderStatusHistory[];
  delivery_logs?: DeliveryLog[];
  print_logs?: PrintLog[];
  store?: Store;
  created_at: string;
  updated_at: string;
}

// Workflow-related interfaces
export interface DeliveryLog {
  id: number;
  order_id: number;
  event_type: DeliveryEventType;
  event_label: string;
  event_description?: string;
  location?: string;
  event_time?: string;
  source: 'internal' | 'carrier_api' | 'webhook' | 'scanner';
}

export interface PrintLog {
  id: number;
  order_id: number;
  print_type: 'waybill' | 'invoice' | 'label' | 'picking_list';
  status: 'pending' | 'success' | 'failed';
  printer_name?: string;
  error_message?: string;
  created_at: string;
}

export interface WorkflowStep {
  status: string;
  label: string;
  icon: string;
}

export interface OrderWorkflowDetail {
  order: {
    id: number;
    order_number: string;
    status: OrderStatus;
    workflow_status?: WorkflowStatus;
    print_status?: PrintStatus;
    is_printed: boolean;
    can_print: boolean;
  };
  workflow_steps: WorkflowStep[];
  next_step?: WorkflowStep;
  allowed_transitions: string[];
  delivery_logs: DeliveryLog[];
  print_logs: PrintLog[];
}

export type DeliveryEventType =
  | 'picked_up'
  | 'in_transit'
  | 'out_for_delivery'
  | 'delivered'
  | 'failed_delivery'
  | 'returned'
  | 'at_pickup_point'
  | 'left_pickup_point';

export interface Fulfillment {
  id: number;
  order_id: number;
  tracking_number?: string;
  carrier?: string;
  carrier_id?: string;
  status: string;
  shipped_at?: string;
  delivered_at?: string;
  tiktok_package_data?: TikTokPackageData;
}

export interface TikTokPackageData {
  package_id?: string;
  package_number?: string;
  warehouse_id?: string;
  delivery_option_id?: string;
  first_mile_tracking_number?: string;
  first_mile_carrier?: string;
  last_mile_tracking_number?: string;
  last_mile_carrier?: string;
  items?: TikTokPackageItem[];
}

export interface TikTokPackageItem {
  item_id?: string;
  sku_id?: string;
  quantity?: number;
}

export interface OrderStatusHistory {
  id: number;
  order_id: number;
  status: string;
  notes?: string;
  created_by?: number;
  created_at: string;
}

export interface Store {
  id: number;
  name: string;
  platform: string;
  status: string;
}

export interface OrderStats {
  total: number;
  pending: number;
  confirmed: number;
  processing: number;
  shipped: number;
  delivered: number;
  cancelled: number;
  on_hold?: number;
  partially_shipped?: number;
}

export interface OrderFilters {
  status?: OrderStatus | 'all';
  source?: OrderSource | 'all';
  store_id?: number | 'all';
  store_ids?: number[];
  date_from?: string;
  date_to?: string;
  search?: string;
  print_status?: 'all' | 'printed' | 'unprinted';
  sku?: string;
  sku_match_type?: 'exact' | 'similar';
  product_name?: string;
  product_match_type?: 'exact' | 'similar';
  carrier?: string;
  carriers?: string[];
  min_amount?: string;
  max_amount?: string;
  is_cod?: boolean;
  page?: number;
  per_page?: number;
}

export interface OrderListResponse {
  data: Order[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface OrderDetailResponse {
  data: Order;
}

export interface ApiResponse<T> {
  data: T;
  message?: string;
  success?: boolean;
}

export const ORDER_STATUS_LABELS: Record<OrderStatus, string> = {
  pending: 'Chờ xử lý',
  confirmed: 'Đã xác nhận',
  processing: 'Đang chuẩn bị',
  awaiting_print: 'Chờ in',
  ready_to_ship: 'Sẵn sàng giao',
  picking_up: 'Chờ lấy hàng',
  shipped: 'Đã giao ĐVVC',
  in_transit: 'Đang vận chuyển',
  delivered: 'Đã giao hàng',
  cancelled: 'Đã hủy',
  on_hold: 'Tạm giữ',
  partially_shipped: 'Giao một phần',
  failed_delivery: 'Giao thất bại',
};

export const ORDER_SOURCE_LABELS: Record<OrderSource, string> = {
  manual: 'Thủ công',
  tiktok: 'TikTok Shop',
  shopee: 'Shopee',
  lazada: 'Lazada',
};

export const WORKFLOW_STATUS_LABELS: Record<WorkflowStatus, string> = {
  pending: 'Chờ xác nhận',
  confirmed: 'Đã xác nhận',
  preparing: 'Đang chuẩn bị hàng',
  awaiting_print: 'Chờ in đơn',
  printed: 'Đã in đơn',
  ready_to_ship: 'Sẵn sàng giao',
  picking_up: 'Đang chờ lấy hàng',
  picked_up: 'Đã lấy hàng',
  in_transit: 'Đang vận chuyển',
  out_for_delivery: 'Đang giao hàng',
  delivered: 'Đã giao hàng',
  failed: 'Giao thất bại',
  returned: 'Hoàn hàng',
  cancelled: 'Đã hủy',
};

export const DELIVERY_EVENT_LABELS: Record<DeliveryEventType, string> = {
  picked_up: 'Đã lấy hàng',
  in_transit: 'Đang vận chuyển',
  out_for_delivery: 'Đang giao hàng',
  delivered: 'Đã giao hàng',
  failed_delivery: 'Giao hàng thất bại',
  returned: 'Hoàn hàng',
  at_pickup_point: 'Đến điểm nhận',
  left_pickup_point: 'Rời điểm nhận',
};

export const TIKTOK_ORDER_STATUS_LABELS: Record<string, string> = {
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
