# Frontend Specification - ReactJS

## 1. Project Structure

```
frontend/
├── public/
│   ├── index.html
│   ├── manifest.json
│   └── robots.txt
│
├── src/
│   ├── api/                        # API client layer
│   │   ├── client.ts              # Axios instance
│   │   ├── endpoints/             # Endpoint definitions
│   │   │   ├── auth.ts
│   │   │   ├── products.ts
│   │   │   ├── orders.ts
│   │   │   └── stores.ts
│   │   └── types/                 # API response types
│   │       ├── auth.types.ts
│   │       ├── product.types.ts
│   │       └── order.types.ts
│   │
│   ├── components/                 # Reusable components
│   │   ├── common/
│   │   │   ├── Button/
│   │   │   ├── Input/
│   │   │   ├── Modal/
│   │   │   ├── Table/
│   │   │   ├── Card/
│   │   │   ├── Badge/
│   │   │   ├── Select/
│   │   │   ├── DatePicker/
│   │   │   └── Skeleton/
│   │   │
│   │   ├── layout/
│   │   │   ├── AppLayout/
│   │   │   ├── Sidebar/
│   │   │   ├── Header/
│   │   │   └── PageContainer/
│   │   │
│   │   ├── auth/
│   │   │   ├── LoginForm/
│   │   │   └── OAuthButtons/
│   │   │
│   │   ├── dashboard/
│   │   │   ├── StatCard/
│   │   │   ├── ChartCard/
│   │   │   ├── RecentOrders/
│   │   │   └── SalesChart/
│   │   │
│   │   ├── products/
│   │   │   ├── ProductTable/
│   │   │   ├── ProductForm/
│   │   │   ├── ProductVariantManager/
│   │   │   ├── ProductImageUploader/
│   │   │   └── ProductBulkActions/
│   │   │
│   │   ├── inventory/
│   │   │   ├── InventoryTable/
│   │   │   ├── StockAdjustment/
│   │   │   ├── WarehouseSelector/
│   │   │   └── LowStockAlert/
│   │   │
│   │   ├── orders/
│   │   │   ├── OrderTable/
│   │   │   ├── OrderDetail/
│   │   │   ├── OrderStatusBadge/
│   │   │   ├── CreateOrderModal/
│   │   │   └── OrderTimeline/
│   │   │
│   │   └── stores/
│   │       ├── StoreCard/
│   │       ├── ConnectionWizard/
│   │       └── SyncStatus/
│   │
│   ├── pages/                      # Route pages
│   │   ├── Dashboard/
│   │   │   └── index.tsx
│   │   │
│   │   ├── Auth/
│   │   │   ├── Login/
│   │   │   ├── Register/
│   │   │   └── OAuthCallback/
│   │   │
│   │   ├── Products/
│   │   │   ├── ProductList/
│   │   │   ├── ProductCreate/
│   │   │   └── ProductEdit/
│   │   │
│   │   ├── Inventory/
│   │   │   ├── InventoryOverview/
│   │   │   └── StockAdjustment/
│   │   │
│   │   ├── Orders/
│   │   │   ├── OrderList/
│   │   │   └── OrderDetail/
│   │   │
│   │   ├── Stores/
│   │   │   ├── StoreList/
│   │   │   └── StoreConnection/
│   │   │
│   │   └── Settings/
│   │       ├── Profile/
│   │       ├── TenantSettings/
│   │       └── Webhooks/
│   │
│   ├── hooks/                      # Custom hooks
│   │   ├── useAuth.ts
│   │   ├── useProducts.ts
│   │   ├── useOrders.ts
│   │   ├── useInventory.ts
│   │   ├── useStores.ts
│   │   └── useToast.ts
│   │
│   ├── store/                      # State management
│   │   ├── index.ts               # Redux store setup
│   │   ├── slices/
│   │   │   ├── authSlice.ts
│   │   │   ├── productSlice.ts
│   │   │   ├── orderSlice.ts
│   │   │   ├── inventorySlice.ts
│   │   │   └── storeSlice.ts
│   │   └── selectors/
│   │       └── ...
│   │
│   ├── services/                   # Business logic services
│   │   ├── ProductService.ts
│   │   ├── OrderService.ts
│   │   ├── InventoryService.ts
│   │   └── SyncService.ts
│   │
│   ├── utils/                      # Utility functions
│   │   ├── formatters.ts          # Currency, date formatters
│   │   ├── validators.ts         # Form validation
│   │   └── constants.ts           # App constants
│   │
│   ├── types/                      # TypeScript types
│   │   ├── index.ts
│   │   ├── product.ts
│   │   ├── order.ts
│   │   ├── inventory.ts
│   │   └── store.ts
│   │
│   ├── router/                     # React Router setup
│   │   ├── routes.tsx
│   │   ├── ProtectedRoute.tsx
│   │   └── PublicRoute.tsx
│   │
│   ├── i18n/                       # Internationalization
│   │   ├── index.ts
│   │   └── locales/
│   │       ├── en.json
│   │       └── vi.json
│   │
│   ├── styles/                     # Global styles
│   │   ├── globals.css
│   │   └── variables.css
│   │
│   ├── App.tsx
│   └── main.tsx
│
├── package.json
├── tsconfig.json
├── vite.config.ts
├── tailwind.config.js
└── .env.example
```

---

## 2. Technology Stack

### 2.1 Dependencies

```json
{
    "dependencies": {
        "react": "^18.2.0",
        "react-dom": "^18.2.0",
        "react-router-dom": "^6.20.0",
        "@tanstack/react-query": "^5.0.0",
        "@reduxjs/toolkit": "^2.0.0",
        "react-redux": "^9.0.0",
        "axios": "^1.6.0",
        "react-hook-form": "^7.48.0",
        "@hookform/resolvers": "^3.3.0",
        "zod": "^3.22.0",
        "dayjs": "^1.11.0",
        "lucide-react": "^0.294.0",
        "recharts": "^2.10.0",
        "sonner": "^1.2.0",
        "@dnd-kit/core": "^6.1.0",
        "@tanstack/react-table": "^8.10.0",
        "i18next": "^23.7.0",
        "react-i18next": "^13.5.0"
    }
}
```

### 2.2 Development Dependencies

```json
{
    "devDependencies": {
        "typescript": "^5.3.0",
        "vite": "^5.0.0",
        "@vitejs/plugin-react": "^4.2.0",
        "tailwindcss": "^3.3.0",
        "postcss": "^8.4.0",
        "autoprefixer": "^10.4.0",
        "eslint": "^8.55.0",
        "@typescript-eslint/eslint-plugin": "^6.0.0",
        "prettier": "^3.1.0",
        "husky": "^8.0.0",
        "lint-staged": "^15.0.0"
    }
}
```

---

## 3. Component Architecture

### 3.1 Design System

**Base Components** (Stateless, reusable):
- `Button` - Primary, secondary, danger, ghost variants
- `Input` - Text, number, search inputs
- `Select` - Single, multi-select dropdowns
- `Modal` - Dialog, confirm dialogs
- `Table` - Data table with sorting, pagination
- `Badge` - Status badges with colors
- `Card` - Container with header, body, footer

### 3.2 Component Hierarchy

```mermaid
graph TD
    A[AppLayout] --> B[Sidebar]
    A --> C[Header]
    A --> D[PageContainer]
    
    D --> E[Dashboard]
    D --> F[ProductList]
    D --> G[InventoryOverview]
    D --> H[OrderList]
    D --> I[StoreList]
    
    E --> J[StatCard]
    E --> K[SalesChart]
    E --> L[RecentOrders]
    
    F --> M[ProductTable]
    F --> N[ProductForm]
    
    H --> O[OrderTable]
    H --> P[OrderDetail]
```

---

## 4. Page Specifications

### 4.1 Dashboard

```tsx
// Pages/Dashboard/index.tsx
interface DashboardPageProps {}

const DashboardPage: React.FC<DashboardPageProps> = () => {
  return (
    <div className="space-y-6">
      {/* Stats Row */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard
          title="Total Orders"
          value={formatNumber(stats.totalOrders)}
          trend={stats.ordersTrend}
          icon={ShoppingCart}
        />
        <StatCard
          title="Revenue"
          value={formatCurrency(stats.revenue)}
          trend={stats.revenueTrend}
          icon={DollarSign}
        />
        <StatCard
          title="Products"
          value={formatNumber(stats.totalProducts)}
          icon={Package}
        />
        <StatCard
          title="Low Stock"
          value={formatNumber(stats.lowStockCount)}
          trend={stats.lowStockTrend}
          variant="warning"
          icon={AlertTriangle}
        />
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <ChartCard title="Sales Trend">
          <SalesChart data={salesData} />
        </ChartCard>
        <ChartCard title="Orders by Channel">
          <ChannelPieChart data={channelData} />
        </ChartCard>
      </div>

      {/* Recent Orders */}
      <RecentOrders orders={recentOrders} />
    </div>
  );
};
```

### 4.2 Product List

```tsx
// Features:
// - Search by name, SKU
// - Filter by status, category, store
// - Bulk actions (sync, delete)
// - Quick edit inline
// - Pagination with page size options
```

### 4.3 Order Detail

```tsx
// Features:
// - Order information header
// - Customer details
// - Order items table
// - Order timeline/status
// - Actions (process, cancel, print)
```

---

## 5. State Management

### 5.1 Redux Store Structure

```typescript
interface RootState {
  auth: {
    user: User | null;
    token: string | null;
    isAuthenticated: boolean;
    loading: boolean;
  };
  
  products: {
    items: Product[];
    selectedProduct: Product | null;
    filters: ProductFilters;
    pagination: PaginationState;
    loading: boolean;
  };
  
  orders: {
    items: Order[];
    selectedOrder: Order | null;
    filters: OrderFilters;
    pagination: PaginationState;
    loading: boolean;
  };
  
  stores: {
    items: Store[];
    connections: StoreConnection[];
    syncStatus: Record<string, SyncStatus>;
    loading: boolean;
  };
}
```

### 5.2 RTK Query API Setup

```typescript
// api/baseApi.ts
import { createApi, fetchBaseQuery } from '@reduxjs/toolkit/query/react';

export const baseApi = createApi({
  reducerPath: 'api',
  baseQuery: fetchBaseQuery({
    baseUrl: import.meta.env.VITE_API_URL,
    prepareHeaders: (headers, { getState }) => {
      const token = (getState() as RootState).auth.token;
      if (token) {
        headers.set('Authorization', `Bearer ${token}`);
      }
      return headers;
    },
  }),
  tagTypes: ['Products', 'Orders', 'Stores', 'Inventory'],
  endpoints: () => ({}),
});
```

---

## 6. Routing

### 6.1 Route Definitions

```typescript
// router/routes.tsx
const routes = [
  // Public routes
  { path: '/login', element: <LoginPage />, public: true },
  { path: '/register', element: <RegisterPage />, public: true },
  
  // Protected routes
  { 
    path: '/', 
    element: <AppLayout />, 
    children: [
      { index: true, element: <Navigate to="/dashboard" replace /> },
      { path: 'dashboard', element: <DashboardPage /> },
      { path: 'products', element: <ProductListPage /> },
      { path: 'products/create', element: <ProductCreatePage /> },
      { path: 'products/:id', element: <ProductEditPage /> },
      { path: 'inventory', element: <InventoryPage /> },
      { path: 'orders', element: <OrderListPage /> },
      { path: 'orders/:id', element: <OrderDetailPage /> },
      { path: 'stores', element: <StoreListPage /> },
      { path: 'settings', element: <SettingsPage /> },
    ] 
  },
];
```

---

## 7. Internationalization

### 7.1 Supported Languages

| Code | Language | Status |
|------|----------|--------|
| en | English | Primary |
| vi | Vietnamese | Supported |

### 7.2 Translation Keys Structure

```json
{
  "common": {
    "save": "Save",
    "cancel": "Cancel",
    "delete": "Delete",
    "edit": "Edit",
    "loading": "Loading..."
  },
  "auth": {
    "login": "Login",
    "register": "Register",
    "email": "Email",
    "password": "Password"
  },
  "products": {
    "title": "Products",
    "create": "Add Product",
    "name": "Product Name",
    "sku": "SKU"
  },
  "orders": {
    "title": "Orders",
    "create": "Create Order",
    "status": {
      "pending": "Pending",
      "processing": "Processing",
      "shipped": "Shipped",
      "completed": "Completed"
    }
  }
}
```

---

## 8. Responsive Breakpoints

| Breakpoint | Min Width | Usage |
|------------|-----------|-------|
| sm | 640px | Mobile landscape |
| md | 768px | Tablets |
| lg | 1024px | Laptops |
| xl | 1280px | Desktops |
| 2xl | 1536px | Large screens |

---

## 9. Error Handling

### 9.1 Toast Notifications

```typescript
// Using Sonner for toast notifications
const toast = useToast();

// Success
toast.success('Product created successfully');

// Error
toast.error('Failed to create product', {
  description: error.message,
});

// Warning
toast.warning('Low stock alert');
```

### 9.2 Error Boundaries

```tsx
<ErrorBoundary
  fallback={
    <div className="p-4">
      <h2>Something went wrong</h2>
      <Button onClick={() => window.location.reload()}>
        Reload page
      </Button>
    </div>
  }
>
  <Children />
</ErrorBoundary>
```

---

## 10. Performance Optimizations

| Technique | Implementation |
|-----------|----------------|
| Code Splitting | React.lazy() for pages |
| Virtual Scrolling | For large data tables |
| Image Optimization | Lazy loading, CDN |
| Memoization | useMemo, useCallback |
| Query Caching | React Query stale time |

---

**Document Version:** 1.0.0
**Last Updated:** 2026-05-07
