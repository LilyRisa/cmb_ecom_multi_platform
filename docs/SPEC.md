# CMB ECOM MULTI-PLATFORM - System Specification

## 1. Project Overview

**Project Name:** CMB ECOM MULTI-PLATFORM
**Type:** Multi-channel SaaS E-commerce Management Platform
**Inspiration:** BigSeller
**Status:** In Development
**Version:** 1.3.0

### 1.1 Core Description

A cloud-based SaaS platform that enables sellers to manage products, inventory, and orders across multiple e-commerce channels (TikTok Seller, Shopee, Lazada, etc.) from a single unified dashboard.

### 1.2 Target Users

- E-commerce sellers managing multiple online stores
- Warehouse managers overseeing inventory across channels
- Business owners tracking sales performance
- Dropshippers managing product listings

### 1.3 Technology Stack

| Layer | Technology |
|-------|------------|
| Backend | Laravel 11.x (PHP 8.2+) |
| Frontend | React 18.x + TypeScript |
| Database | PostgreSQL 15+ |
| Cache/Queue | Redis |
| Search | Meilisearch |
| Container | Docker |
| Cloud | AWS/GCP-ready architecture |

### 1.4 Deployment Model

- **Primary:** SaaS Cloud (multi-tenant)
- **Future:** Self-hosted deployment option

### 1.5 Key Features Overview

| Feature | Description |
|---------|-------------|
| Product Management | CRUD products with variants, multi-channel listing |
| Inventory Management | Multi-warehouse, stock tracking, low-stock alerts |
| Pricing Engine | Cost calculation, margin tracking, bulk pricing |
| Order Management | Manual order creation, order processing workflow |
| TikTok Integration | OAuth sync, order webhooks, inventory sync (multi-account support) |
| Shopee Integration | OAuth sync - planned (future) |
| Store Connection | Multi-platform OAuth popup connection, multi-account per platform |
| SKU Mapping | Platform SKU ↔ Internal SKU mapping (requires OAuth first) |
| Analytics | Sales reports, inventory reports, performance metrics |
| SSO Authentication | OAuth2 (Google, GitHub), multi-tenant isolation |
| **Advanced Order Management** | Order split, merge, duplicate detection |
| **Stock Reservation Timeout** | Auto-release reserved stock after timeout |
| **Real-time Notifications** | WebSocket/Pusher for instant updates |
| **Outbound Webhooks** | Trigger external systems on events |
| **Pricing Engine** | Tiered pricing, bundle pricing, platform-specific pricing |
| **Shipping Calculator** | Compare rates across carriers (GHN, GHTK, J&T) |

---

## 2. Module Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                         Frontend (ReactJS)                       │
│  Dashboard │ Products │ Inventory │ Orders │ Stores │ Settings  │
└─────────────────────────────────────────────────────────────────┘
                                 │ REST API
┌─────────────────────────────────────────────────────────────────┐
│                       Backend (Laravel)                         │
├─────────────────────────────────────────────────────────────────┤
│  Auth │ Tenant │ Product │ Inventory │ Order │ Store │ Sync     │
├─────────────────────────────────────────────────────────────────┤
│                    Services Layer                                │
│  PricingService │ OrderService │ SyncService │ WebhookService  │
├─────────────────────────────────────────────────────────────────┤
│              External Platform Adapters                          │
│        TikTokAdapter │ ShopeeAdapter │ LazadaAdapter            │
└─────────────────────────────────────────────────────────────────┘
```

---

## 3. Module List

| Module | File | Description |
|--------|------|-------------|
| Authentication | `modules/SPEC-auth.md` | SSO, JWT, Multi-tenant auth |
| Products | `modules/SPEC-product.md` | Product CRUD, variants, listing |
| Inventory | `modules/SPEC-inventory.md` | Stock tracking, warehouses |
| Pricing | `modules/SPEC-pricing.md` | Cost, margin, tiered pricing |
| Orders | `modules/SPEC-order.md` | Manual orders, processing flow |
| Order Workflow | `modules/SPEC-order-workflow.md` | 9-step fulfillment workflow |
| TikTok Integration | `modules/SPEC-tiktok-integration.md` | TikTok Seller API - OAuth, sync |
| Shopee Integration | `modules/SPEC-shopee-integration.md` | Shopee Seller API (planned) |
| Store Connection | `modules/SPEC-store-connection.md` | Multi-platform OAuth, multi-account |
| Product Mapping | `modules/SPEC-product-mapping.md` | SKU mapping across platforms |
| Notifications | `modules/SPEC-notification.md` | Alerts, webhooks, real-time |

---

## 4. Phase Timeline

| Phase | Description | Duration |
|-------|-------------|----------|
| Phase 1 | Infrastructure, Auth, Tenant | 2-3 days |
| Phase 2 | Products, Inventory, Pricing | 3-4 days |
| Phase 3 | Orders, Processing Flow | 4-5 days |
| Phase 4 | TikTok Integration | 5-7 days |
| Phase 5 | Frontend Pages | 5-7 days |
| Phase 6 | Testing, CI/CD, Deployment | 3-4 days |

**Total Estimated Time:** 22-30 days

---

## 5. Non-Functional Requirements

### 5.1 Performance
- API response time: < 200ms (p95)
- Order sync latency: < 5 minutes
- Support 1000+ concurrent users per tenant

### 5.2 Security
- All API endpoints authenticated
- Tenant data isolation at database level
- Encrypted sensitive data at rest
- HTTPS enforced

### 5.3 Scalability
- Horizontal scaling via container orchestration
- Stateless API design
- Database connection pooling

### 5.4 Reliability
- 99.9% uptime SLA
- Automated failover
- Data backup strategy

---

## 6. External Dependencies

### 6.1 Platform APIs

| Platform | API Docs | Status | OAuth Required |
|----------|----------|--------|----------------|
| TikTok Seller | [TikTok Shop API](https://partner.tiktokshop.com) | Phase 1 | **Yes - Bắt buộc** |
| Shopee | [Shopee Open Platform](https://open.shopee.com) | Future | Yes |
| Lazada | [Lazada Open Platform](https://open.lazada.com) | Future | Yes |

### 6.2 Third-party Services

| Service | Purpose | Provider |
|---------|---------|----------|
| Email | Transactional emails | Mailgun/SES |
| SMS | Notifications | Twilio |
| Storage | File uploads | S3 |
| Search | Product search | Meilisearch |

---

## 7. Glossary

| Term | Definition |
|------|------------|
| Tenant | A business account using the platform |
| Store | An e-commerce channel (TikTok Shop, etc.) |
| SKU | Stock Keeping Unit - unique product identifier |
| Variant | Product variation (size, color, etc.) |
| Sync | Data synchronization between platforms |
| Webhook | Real-time event notification from platforms |

---

## 8. Document References

- [Backend Specification](./SPEC-backend.md)
- [Frontend Specification](./SPEC-frontend.md)
- [Architecture](./ARCHITECTURE.md)
- [Database Schema](./DATABASE.md)
- [API Documentation](./API.md)
- [CI/CD Pipeline](./PIPELINE.md)
- [Progress Tracking](./PROGRESS.md)
- [Security Specification](./SECURITY.md)
- [Performance Specification](./PERFORMANCE.md)
- [Review Report](./REVIEW-2026-05-08.md)

---

**Last Updated:** 2026-05-08
**Version:** 1.3.0
