# Module: Notifications & Alerts

## 1. Overview

This module handles system notifications, alerts, webhook delivery to external services, and real-time communication with users. Notifications are critical for keeping users informed about order updates, sync status, inventory alerts, and system events.

---

## 2. Notification Types

### 2.1 Notification Categories

| Category | Description | Priority | Channels |
|----------|-------------|----------|----------|
| `order` | Order-related events | High | In-app, Email, Push |
| `inventory` | Stock alerts | High | In-app, Email |
| `sync` | Sync status updates | Medium | In-app |
| `system` | System maintenance, errors | High | In-app, Email |
| `marketing` | Promotions, announcements | Low | In-app, Email |
| `user` | Account, security events | High | In-app, Email, Push |

### 2.2 Notification Types

#### Order Notifications

| Type | Trigger | Priority | Template |
|------|---------|----------|----------|
| `order.created` | New order created/synced | High | order_created |
| `order.paid` | Order payment confirmed | High | order_paid |
| `order.confirmed` | Order confirmed by seller | Medium | order_confirmed |
| `order.shipped` | Order handed to carrier | High | order_shipped |
| `order.delivered` | Order delivered | Medium | order_delivered |
| `order.cancelled` | Order cancelled | High | order_cancelled |
| `order.refund_requested` | Customer requested refund | High | order_refund_requested |
| `order.refund_approved` | Refund approved | Medium | order_refund_approved |
| `order.failed_delivery` | Delivery failed | High | order_failed_delivery |

#### Inventory Notifications

| Type | Trigger | Priority | Template |
|------|---------|----------|----------|
| `inventory.low_stock` | Stock below threshold | High | inventory_low_stock |
| `inventory.out_of_stock` | Stock reaches zero | Critical | inventory_out_of_stock |
| `inventory.critical` | Stock < 2 units | Critical | inventory_critical |
| `inventory.stock_returned` | Returned items added back | Low | inventory_stock_returned |

#### Sync Notifications

| Type | Trigger | Priority | Template |
|------|---------|----------|----------|
| `sync.completed` | Sync job finished | Low | sync_completed |
| `sync.failed` | Sync job failed | High | sync_failed |
| `sync.connection_error` | Platform connection lost | High | sync_connection_error |
| `sync.token_expiring` | OAuth token expiring soon | Medium | sync_token_expiring |
| `sync.new_orders` | New orders synced from platform | Low | sync_new_orders |

#### System Notifications

| Type | Trigger | Priority | Template |
|------|---------|----------|----------|
| `system.maintenance` | Scheduled maintenance | Medium | system_maintenance |
| `system.update` | Platform update available | Low | system_update |
| `system.error` | Critical system error | Critical | system_error |
| `system.security` | Security event detected | Critical | system_security |

#### User Notifications

| Type | Trigger | Priority | Template |
|------|---------|----------|----------|
| `user.password_changed` | Password updated | High | user_password_changed |
| `user.login_new_device` | Login from new device | Medium | user_login_new_device |
| `user.role_changed` | Role or permission changed | High | user_role_changed |

---

## 3. Features

### 3.1 In-App Notifications

| Feature | Description |
|---------|-------------|
| Notification Center | Paginated list with filters |
| Real-time Updates | WebSocket/Pusher for instant delivery |
| Mark as Read | Single, bulk, or mark all |
| Notification Preferences | Per-type settings (enable/disable) |
| Notification Groups | Group similar notifications |
| Snooze | Temporarily hide notifications |
| Archive | Move to archive for later reference |

### 3.2 Push Notifications

| Feature | Description |
|---------|-------------|
| Browser Push | Web Push API for browser notifications |
| Mobile Push | Future: React Native / PWA |
| Delivery Tracking | Track read/open rates |
| Quiet Hours | Disable during specified hours |
| Click Actions | Deep link to relevant page |

### 3.3 Email Notifications

| Feature | Description |
|---------|-------------|
| Email Templates | HTML templates with branding |
| Email Queue | Async sending via queue |
| Unsubscribe | One-click unsubscribe per type |
| Email Verification | Transactional emails via SES/Mailgun |

### 3.4 Outbound Webhooks

| Feature | Description |
|---------|-------------|
| Webhook Subscriptions | Configure URL + events per webhook |
| Retry Logic | Exponential backoff on failure |
| Signature Verification | HMAC-SHA256 signature for verification |
| Payload Templates | Customizable payload format |
| Event History | View delivery attempts and responses |

---

## 4. Notification Service Architecture

### 4.1 Service Structure

```php
class NotificationService
{
    // Send in-app notification
    public function sendInApp(
        User $user,
        string $category,
        string $type,
        string $title,
        string $message,
        array $data = [],
        ?string $priority = 'medium'
    ): Notification;

    // Send to multiple users
    public function broadcast(
        Collection $users,
        string $category,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void;

    // Send email
    public function sendEmail(
        User $user,
        string $template,
        array $data = [],
        ?string $subject = null
    ): void;

    // Send push notification
    public function sendPush(
        User $user,
        string $title,
        string $body,
        array $data = []
    ): void;

    // Trigger outbound webhook
    public function triggerWebhook(
        Webhook $webhook,
        string $event,
        array $payload
    ): WebhookDelivery;

    // Check user preferences
    public function shouldNotify(User $user, string $type): bool;
}
```

### 4.2 Event-Driven Architecture

```php
// Event listeners registration
Event::listen([
    OrderCreated::class => [
        SendOrderCreatedNotification::class,
        BroadcastOrderCreated::class,
    ],
    OrderStatusChanged::class => [
        SendOrderStatusNotification::class,
    ],
    LowStockAlert::class => [
        SendLowStockAlert::class,
        SendLowStockEmail::class,
    ],
    SyncFailed::class => [
        SendSyncFailedAlert::class,
    ],
], NotifyWebhookSubscribers::class);
```

### 4.3 Notification Channel Strategy

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                    NOTIFICATION CHANNEL ROUTING                                    │
└─────────────────────────────────────────────────────────────────────────────┘

Event triggered
      │
      ▼
┌─────────────────────────────────────────────────────┐
│  1. Check user preferences                              │
│     • Is this notification type enabled?               │
│     • Are we in quiet hours?                           │
│     • Priority high → always send                       │
└───────────────────┬───────────────────────────────────┘
                    │
        ┌───────────┼───────────┐
        ▼           ▼           ▼
   ┌──────────┐ ┌──────────┐ ┌──────────┐
   │  In-App  │ │  Email   │ │   Push    │
   │   (Always)│ │ (If set) │ │ (If set) │
   └────┬─────┘ └──────────┘ └──────────┘
        │
        ▼
   ┌─────────────────────────────────────────────────────┐
   │  2. Store in database                                │
   │     • notification_logs table                        │
   │     • user_notifications table                      │
   │     • delivery_status tracking                       │
   └─────────────────────────────────────────────────────┘
        │
        ▼
   ┌─────────────────────────────────────────────────────┐
   │  3. Broadcast via WebSocket                         │
   │     • Pusher/Ably channel: private-user-{userId}    │
   │     • Real-time update for UI                        │
   └─────────────────────────────────────────────────────┘
```

---

## 5. Data Models

### 5.1 Notification Model

```php
class Notification extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'category',
        'type',
        'title',
        'message',
        'data',
        'priority',
        'is_read',
        'read_at',
        'action_url',
        'action_label',
        'expires_at',
    ];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    // Scopes
    public function scopeUnread($query);
    public function scopeByCategory($query, string $category);
    public function scopeByType($query, string $type);

    // Relationships
    public function user(): BelongsTo;
}
```

### 5.2 NotificationPreference Model

```php
class NotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'tenant_id',
        'type',
        'channels', // ['in_app', 'email', 'push']
        'is_enabled',
        'quiet_hours_start',
        'quiet_hours_end',
    ];

    protected $casts = [
        'channels' => 'array',
        'is_enabled' => 'boolean',
    ];

    public function shouldSendVia(string $channel): bool;
    public function isQuietHours(): bool;
}
```

### 5.3 Webhook Model

```php
class Webhook extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'url',
        'secret',
        'events', // ['order.created', 'order.shipped', 'inventory.low_stock']
        'headers',
        'is_active',
        'last_triggered_at',
        'failure_count',
    ];

    protected $casts = [
        'events' => 'array',
        'headers' => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
    ];

    public function deliveries(): HasMany;
    public function shouldTriggerFor(string $event): bool;
}
```

### 5.4 WebhookDelivery Model

```php
class WebhookDelivery extends Model
{
    protected $fillable = [
        'webhook_id',
        'event',
        'payload',
        'response_status',
        'response_body',
        'duration_ms',
        'status', // pending, success, failed
        'attempt_count',
        'next_retry_at',
        'error_message',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const MAX_ATTEMPTS = 5;

    public function webhook(): BelongsTo;
    public function shouldRetry(): bool;
}
```

### 5.5 NotificationLog Model

```php
class NotificationLog extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'notification_id',
        'user_id',
        'tenant_id',
        'channel',
        'status',
        'error_message',
        'metadata',
        'sent_at',
    ];

    public const CHANNEL_IN_APP = 'in_app';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_PUSH = 'push';
    public const CHANNEL_WEBHOOK = 'webhook';
}
```

---

## 6. API Endpoints

### 6.1 User Notifications

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/notifications` | List notifications (paginated) |
| GET | `/notifications/{id}` | Get notification detail |
| PUT | `/notifications/{id}/read` | Mark as read |
| PUT | `/notifications/read-all` | Mark all as read |
| DELETE | `/notifications/{id}` | Delete notification |
| DELETE | `/notifications/clear-all` | Clear all notifications |
| GET | `/notifications/unread-count` | Get unread count |
| GET | `/notifications/stats` | Get notification statistics |

### 6.2 Notification Preferences

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/notifications/preferences` | Get user preferences |
| PUT | `/notifications/preferences` | Update preferences |
| PUT | `/notifications/preferences/{type}` | Update specific type |

### 6.3 Webhooks (Admin)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/webhooks` | List webhooks |
| POST | `/webhooks` | Create webhook |
| GET | `/webhooks/{id}` | Get webhook detail |
| PUT | `/webhooks/{id}` | Update webhook |
| DELETE | `/webhooks/{id}` | Delete webhook |
| POST | `/webhooks/{id}/test` | Send test payload |
| GET | `/webhooks/{id}/deliveries` | View delivery history |

### 6.4 System (Admin)

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/notifications/broadcast` | Send to all users |
| GET | `/notifications/export` | Export notification logs |

---

## 7. Webhook Payload Format

### 7.1 Standard Payload

```json
{
    "event": "order.created",
    "timestamp": "2026-05-08T10:30:00Z",
    "data": {
        "id": "uuid",
        "order_number": "260001",
        "customer_name": "Nguyen Van A",
        "total_amount": 350000,
        "status": "pending",
        "store": {
            "id": "uuid",
            "name": "TikTok Shop"
        }
    },
    "metadata": {
        "tenant_id": "uuid",
        "environment": "production"
    }
}
```

### 7.2 Signature Verification

```php
// Webhook signature format
$signature = hash_hmac('sha256', $payload, $webhook->secret);

// Request headers
X-Webhook-Signature: sha256=abc123...
X-Webhook-Timestamp: 1715155800
X-Webhook-Event: order.created
```

```typescript
// Frontend verification
function verifyWebhook(
    payload: string,
    signature: string,
    timestamp: string,
    secret: string
): boolean {
    // Check timestamp is within 5 minutes
    const now = Math.floor(Date.now() / 1000);
    if (now - parseInt(timestamp) > 300) {
        return false;
    }
    
    // Verify signature
    const expected = crypto
        .createHmac('sha256', secret)
        .update(`${timestamp}.${payload}`)
        .digest('hex');
    
    return crypto.timingSafeEqual(
        Buffer.from(signature),
        Buffer.from(expected)
    );
}
```

### 7.3 Retry Strategy

```php
// Retry with exponential backoff
$delays = [60, 300, 900, 3600, 10800]; // 1m, 5m, 15m, 1h, 3h

// After 5 failures, mark as permanently failed
// Alert admin if failure rate > 10% in 1 hour
```

---

## 8. Real-time Updates

### 8.1 WebSocket Events

```typescript
// Pusher channel: private-user-{userId}

// Event: new-notification
interface NewNotificationEvent {
    id: string;
    type: string;
    title: string;
    message: string;
    priority: 'low' | 'medium' | 'high' | 'critical';
    data: Record<string, any>;
    timestamp: string;
}

// Subscribe
const channel = pusher.subscribe(`private-user-${userId}`);
channel.bind('new-notification', (data: NewNotificationEvent) => {
    // Update UI
    addNotification(data);
    playSound('notification');
    showToast(data.title);
});
```

### 8.2 Frontend Component

```tsx
// NotificationBell component
const NotificationBell: React.FC = () => {
  const { data: unreadData } = useQuery({
    queryKey: ['notifications', 'unread-count'],
    queryFn: () => api.get('/notifications/unread-count'),
    refetchInterval: 30000, // Poll every 30s as backup
  });

  useEffect(() => {
    // Real-time subscription
    const channel = pusher.subscribe(`private-user-${userId}`);
    channel.bind('new-notification', handleNewNotification);
    
    return () => {
      channel.unbind('new-notification');
    };
  }, [userId]);

  return (
    <button className="relative">
      <BellIcon />
      {unreadData?.count > 0 && (
        <span className="absolute -top-1 -right-1 bg-red-500 text-white rounded-full px-1.5 text-xs">
          {unreadData.count > 99 ? '99+' : unreadData.count}
        </span>
      )}
    </button>
  );
};
```

---

## 9. Business Rules

### 9.1 Notification Delivery

1. **Priority Override:** Critical/high priority notifications bypass quiet hours
2. **Deduplication:** Same notification type within 5 minutes → single notification
3. **Grouping:** Multiple similar notifications grouped into one (e.g., "5 new orders")
4. **Expiry:** Notifications expire after 30 days (configurable)
5. **Quota:** Max 100 unread notifications per user; oldest auto-archived

### 9.2 User Preferences

1. Default: All in-app enabled, email/push disabled
2. System notifications (security) cannot be disabled
3. Quiet hours apply to non-critical notifications only
4. Preferences are tenant-scoped

### 9.3 Webhook Delivery

1. **Timeout:** 30 seconds per request
2. **Retries:** 5 attempts with exponential backoff
3. **Success:** HTTP 2xx response
4. **Failure Tracking:** > 10% failure rate → pause webhook + alert
5. **Secret Rotation:** Supports multiple active secrets for zero-downtime rotation

---

## 10. Events

| Event | Trigger | Actions |
|-------|---------|---------|
| `NotificationSent` | Any notification sent | Log to analytics |
| `NotificationRead` | User reads notification | Update unread count cache |
| `WebhookDelivered` | Webhook request succeeded | Log delivery |
| `WebhookFailed` | Webhook request failed | Schedule retry |
| `LowStockAlert` | Stock <= threshold | Send notification, email |

---

## 11. Acceptance Criteria

### Notifications
- [ ] In-app notification center with filters
- [ ] Real-time updates via WebSocket
- [ ] Mark as read (single/bulk/all)
- [ ] Notification preferences per type
- [ ] Notification grouping
- [ ] Notification archive

### Email
- [ ] Email templates with branding
- [ ] Async email sending via queue
- [ ] One-click unsubscribe

### Push
- [ ] Browser push notifications
- [ ] Push permission request flow

### Webhooks
- [ ] CRUD webhooks
- [ ] Event filtering
- [ ] Signature verification
- [ ] Retry with exponential backoff
- [ ] Delivery history
- [ ] Test webhook

### System
- [ ] Broadcast to all users (admin)
- [ ] Export notification logs
- [ ] Notification statistics

---

## 12. Related Documents

- [SPEC-order.md](../SPEC-order.md) - Order events
- [SPEC-inventory.md](../SPEC-inventory.md) - Low stock alerts
- [SPEC-tiktok-integration.md](../SPEC-tiktok-integration.md) - Sync events
- [SPEC-auth.md](../SPEC-auth.md) - User security events
- [DATABASE.md](../DATABASE.md) - Notification tables schema

---

**Document Version:** 1.1.0
**Last Updated:** 2026-05-08
