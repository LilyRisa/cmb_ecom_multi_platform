import React from 'react';
import { BrowserRouter, Routes, Route, Navigate, Outlet } from 'react-router-dom';
import { AuthProvider } from '@/contexts/AuthContext';
import { ProtectedRoute } from '@/components/auth/ProtectedRoute';
import { AppLayout } from '@/components/layout';
import DashboardPage from '@/pages/Dashboard';
import ProductListPage from '@/pages/Products/ProductList';
import OrderListPage from '@/pages/Orders/OrderList';
import InventoryPage from '@/pages/Inventory';
import StoreListPage from '@/pages/Stores/StoreList';
import LoginPage from '@/pages/Auth/Login';
import RegisterPage from '@/pages/Auth/Register';

const AppLayoutWrapper: React.FC = () => {
  return (
    <AppLayout>
      <Outlet />
    </AppLayout>
  );
};

const AppRouter: React.FC = () => {
  return (
    <BrowserRouter>
      <Routes>
        {/* Public Routes */}
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register" element={<RegisterPage />} />

        {/* Protected Routes with AppLayout */}
        <Route
          element={
            <ProtectedRoute>
              <AppLayoutWrapper />
            </ProtectedRoute>
          }
        >
          <Route index element={<Navigate to="/dashboard" replace />} />
          <Route path="dashboard" element={<DashboardPage />} />
          <Route path="products" element={<ProductListPage />} />
          <Route path="orders" element={<OrderListPage />} />
          <Route path="inventory" element={<InventoryPage />} />
          <Route path="stores" element={<StoreListPage />} />
          <Route path="settings" element={<div>Settings Page</div>} />
        </Route>

        {/* Fallback */}
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Routes>
    </BrowserRouter>
  );
};

function App() {
  return (
    <AuthProvider>
      <div className="min-h-screen bg-gray-50">
        <AppRouter />
      </div>
    </AuthProvider>
  );
}

export default App;
