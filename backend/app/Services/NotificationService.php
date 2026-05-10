<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public const PRIORITY_LOW = 'low';
    public const PRIORITY_MEDIUM = 'medium';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_CRITICAL = 'critical';

    public const CHANNEL_IN_APP = 'in_app';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_PUSH = 'push';

    /**
     * Send an in-app notification
     */
    public function sendInApp(
        User $user,
        string $category,
        string $type,
        string $title,
        string $message,
        array $data = [],
        string $priority = self::PRIORITY_MEDIUM,
        ?string $actionUrl = null,
        ?string $actionLabel = null
    ): ?Notification {
        // Check if user has muted this notification type
        if (!$this->shouldNotify($user, $type)) {
            Log::debug('Notification skipped due to user preferences', [
                'user_id' => $user->id,
                'type' => $type,
            ]);
            return null;
        }

        // Check quiet hours (except for high/critical priority)
        if ($this->isQuietHours($user) && !in_array($priority, [self::PRIORITY_HIGH, self::PRIORITY_CRITICAL])) {
            // Queue for later
            Log::debug('Notification queued due to quiet hours', [
                'user_id' => $user->id,
                'type' => $type,
            ]);
        }

        $notification = Notification::create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'category' => $category,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'priority' => $priority,
            'is_read' => false,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
            'expires_at' => now()->addDays(30),
        ]);

        // Log notification sent
        Log::info('Notification sent', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
            'type' => $type,
            'priority' => $priority,
        ]);

        // Broadcast via event for real-time updates
        event(new \App\Events\NotificationCreated($notification));

        return $notification;
    }

    /**
     * Send notification to multiple users
     */
    public function broadcast(
        Collection $users,
        string $category,
        string $type,
        string $title,
        string $message,
        array $data = [],
        string $priority = self::PRIORITY_MEDIUM
    ): void {
        foreach ($users as $user) {
            $this->sendInApp($user, $category, $type, $title, $message, $data, $priority);
        }
    }

    /**
     * Send notification to all users in a tenant
     */
    public function broadcastToTenant(
        Tenant $tenant,
        string $category,
        string $type,
        string $title,
        string $message,
        array $data = [],
        string $priority = self::PRIORITY_MEDIUM
    ): void {
        $users = User::where('tenant_id', $tenant->id)->get();
        $this->broadcast($users, $category, $type, $title, $message, $data, $priority);
    }

    /**
     * Check if user should receive this notification type
     */
    public function shouldNotify(User $user, string $type): bool
    {
        $preference = $user->notificationPreferences()
            ->where('type', $type)
            ->first();

        // If no preference set, default to enabled
        if (!$preference) {
            return true;
        }

        return $preference->is_enabled;
    }

    /**
     * Check if user is in quiet hours
     */
    public function isQuietHours(User $user): bool
    {
        $preference = $user->notificationPreferences()
            ->where('is_enabled', true)
            ->first();

        if (!$preference || !$preference->quiet_hours_start || !$preference->quiet_hours_end) {
            return false;
        }

        $now = now()->format('H:i:s');
        $start = $preference->quiet_hours_start;
        $end = $preference->quiet_hours_end;

        // Handle overnight quiet hours (e.g., 22:00 - 08:00)
        if ($start > $end) {
            return $now >= $start || $now <= $end;
        }

        return $now >= $start && $now <= $end;
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(Notification $notification): Notification
    {
        if (!$notification->is_read) {
            $notification->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

            event(new \App\Events\NotificationRead($notification));
        }

        return $notification;
    }

    /**
     * Mark all notifications as read for a user
     */
    public function markAllAsRead(User $user): int
    {
        $count = Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if ($count > 0) {
            event(new \App\Events\NotificationAllRead($user));
        }

        return $count;
    }

    /**
     * Get unread count for a user
     */
    public function getUnreadCount(User $user): int
    {
        return Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->count();
    }

    /**
     * Clean up expired notifications
     */
    public function cleanupExpired(int $days = 30): int
    {
        return Notification::where('created_at', '<', now()->subDays($days))
            ->where('is_read', true)
            ->delete();
    }

    /**
     * Archive old read notifications
     */
    public function archiveOldNotifications(int $days = 30, int $limit = 1000): int
    {
        return Notification::where('created_at', '<', now()->subDays($days))
            ->where('is_read', true)
            ->limit($limit)
            ->delete();
    }

    /**
     * Send order-related notification
     */
    public function sendOrderNotification(
        User $user,
        string $event,
        array $orderData,
        string $priority = self::PRIORITY_HIGH
    ): ?Notification {
        $messages = $this->getOrderNotificationMessage($event, $orderData);

        return $this->sendInApp(
            $user,
            'order',
            $event,
            $messages['title'],
            $messages['message'],
            ['order' => $orderData],
            $priority,
            $messages['action_url'] ?? null,
            $messages['action_label'] ?? null
        );
    }

    /**
     * Send inventory alert
     */
    public function sendInventoryAlert(
        User $user,
        string $event,
        array $inventoryData,
        string $priority = self::PRIORITY_HIGH
    ): ?Notification {
        $messages = $this->getInventoryNotificationMessage($event, $inventoryData);

        return $this->sendInApp(
            $user,
            'inventory',
            $event,
            $messages['title'],
            $messages['message'],
            ['inventory' => $inventoryData],
            $priority,
            $messages['action_url'] ?? null,
            $messages['action_label'] ?? null
        );
    }

    /**
     * Send sync-related notification
     */
    public function sendSyncNotification(
        User $user,
        string $event,
        array $syncData,
        string $priority = self::PRIORITY_MEDIUM
    ): ?Notification {
        $messages = $this->getSyncNotificationMessage($event, $syncData);

        return $this->sendInApp(
            $user,
            'sync',
            $event,
            $messages['title'],
            $messages['message'],
            ['sync' => $syncData],
            $priority
        );
    }

    /**
     * Get order notification message based on event
     */
    protected function getOrderNotificationMessage(string $event, array $orderData): array
    {
        return match($event) {
            'order.created' => [
                'title' => 'Đơn hàng mới',
                'message' => "Đơn hàng #{$orderData['order_number']} vừa được tạo với giá trị " . number_format($orderData['total_amount']) . "đ",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xem đơn hàng',
            ],
            'order.paid' => [
                'title' => 'Đơn hàng đã thanh toán',
                'message' => "Đơn hàng #{$orderData['order_number']} đã được thanh toán",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xem đơn hàng',
            ],
            'order.shipped' => [
                'title' => 'Đơn hàng đã giao cho ĐVVC',
                'message' => "Đơn hàng #{$orderData['order_number']} đã được giao cho đơn vị vận chuyển",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Theo dõi',
            ],
            'order.delivered' => [
                'title' => 'Đơn hàng đã giao',
                'message' => "Đơn hàng #{$orderData['order_number']} đã được giao thành công",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xem chi tiết',
            ],
            'order.cancelled' => [
                'title' => 'Đơn hàng đã hủy',
                'message' => "Đơn hàng #{$orderData['order_number']} đã bị hủy",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xem đơn hàng',
            ],
            'order.failed_delivery' => [
                'title' => 'Giao hàng thất bại',
                'message' => "Đơn hàng #{$orderData['order_number']} giao thất bại. Vui lòng kiểm tra và xử lý.",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xử lý ngay',
            ],
            default => [
                'title' => 'Cập nhật đơn hàng',
                'message' => "Đơn hàng #{$orderData['order_number']} có cập nhật mới",
                'action_url' => "/orders/{$orderData['id']}",
                'action_label' => 'Xem đơn hàng',
            ],
        };
    }

    /**
     * Get inventory notification message based on event
     */
    protected function getInventoryNotificationMessage(string $event, array $inventoryData): array
    {
        return match($event) {
            'inventory.low_stock' => [
                'title' => 'Cảnh báo tồn kho thấp',
                'message' => "Sản phẩm {$inventoryData['product_name']} (SKU: {$inventoryData['sku']}) chỉ còn {$inventoryData['quantity']} sản phẩm trong kho",
                'action_url' => '/inventory',
                'action_label' => 'Kiểm tra kho',
            ],
            'inventory.out_of_stock' => [
                'title' => 'Hết hàng',
                'message' => "Sản phẩm {$inventoryData['product_name']} (SKU: {$inventoryData['sku']}) đã hết hàng trong kho",
                'action_url' => '/inventory',
                'action_label' => 'Kiểm tra ngay',
            ],
            'inventory.critical' => [
                'title' => 'Tồn kho nguy hiểm',
                'message' => "Sản phẩm {$inventoryData['product_name']} (SKU: {$inventoryData['sku']}) chỉ còn {$inventoryData['quantity']} sản phẩm - gần hết hàng!",
                'action_url' => '/inventory',
                'action_label' => 'Xử lý gấp',
            ],
            default => [
                'title' => 'Thông báo tồn kho',
                'message' => "Có thông báo liên quan đến tồn kho",
                'action_url' => '/inventory',
                'action_label' => 'Xem chi tiết',
            ],
        };
    }

    /**
     * Get sync notification message based on event
     */
    protected function getSyncNotificationMessage(string $event, array $syncData): array
    {
        $itemsSynced = $syncData['items_synced'] ?? 0;
        $platform = $syncData['platform'] ?? 'nền tảng';
        $error = $syncData['error'] ?? 'Lỗi không xác định';
        $hoursRemaining = $syncData['hours_remaining'] ?? 24;

        return match($event) {
            'sync.completed' => [
                'title' => 'Đồng bộ hoàn tất',
                'message' => "Đã đồng bộ {$itemsSynced} mục từ {$platform}",
            ],
            'sync.failed' => [
                'title' => 'Đồng bộ thất bại',
                'message' => "Đồng bộ từ {$platform} thất bại: {$error}",
                'action_url' => '/stores',
                'action_label' => 'Kiểm tra cửa hàng',
            ],
            'sync.connection_error' => [
                'title' => 'Mất kết nối',
                'message' => "Không thể kết nối đến {$platform}. Vui lòng kiểm tra lại.",
                'action_url' => '/stores',
                'action_label' => 'Xem cửa hàng',
            ],
            'sync.token_expiring' => [
                'title' => 'Token sắp hết hạn',
                'message' => "Token kết nối {$platform} sẽ hết hạn trong {$hoursRemaining} giờ. Vui lòng làm mới.",
                'action_url' => '/stores',
                'action_label' => 'Làm mới token',
            ],
            default => [
                'title' => 'Thông báo đồng bộ',
                'message' => "Có cập nhật từ quá trình đồng bộ",
            ],
        };
    }
}
