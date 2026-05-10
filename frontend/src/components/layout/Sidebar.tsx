import React from 'react';
import { NavLink, useNavigate } from 'react-router-dom';
import {
  LayoutDashboard,
  Package,
  ShoppingCart,
  Warehouse,
  Store,
  Settings,
  ChevronLeft,
  ChevronRight,
  Box,
  Users,
  BarChart3,
  Bell,
  HelpCircle,
  LogOut,
} from 'lucide-react';
import { useAuth } from '@/contexts/AuthContext';

interface SidebarProps {
  collapsed: boolean;
  onToggle: () => void;
}

interface NavItem {
  name: string;
  path: string;
  icon: React.ReactNode;
  badge?: number;
}

const mainNavItems: NavItem[] = [
  { name: 'Dashboard', path: '/dashboard', icon: <LayoutDashboard size={20} /> },
  { name: 'Sản phẩm', path: '/products', icon: <Package size={20} /> },
  { name: 'Đơn hàng', path: '/orders', icon: <ShoppingCart size={20} /> },
  { name: 'Kho hàng', path: '/inventory', icon: <Warehouse size={20} /> },
  { name: 'Cửa hàng', path: '/stores', icon: <Store size={20} /> },
  { name: 'Khách hàng', path: '/customers', icon: <Users size={20} /> },
  { name: 'Báo cáo', path: '/reports', icon: <BarChart3 size={20} /> },
];

const bottomNavItems: NavItem[] = [
  { name: 'Thông báo', path: '/notifications', icon: <Bell size={20} /> },
  { name: 'Trợ giúp', path: '/help', icon: <HelpCircle size={20} /> },
  { name: 'Cài đặt', path: '/settings', icon: <Settings size={20} /> },
];

export const Sidebar: React.FC<SidebarProps> = ({ collapsed, onToggle }) => {
  const { user, logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = async () => {
    try {
      await logout();
    } finally {
      navigate('/login');
    }
  };

  const getInitials = (name: string) => {
    return name
      .split(' ')
      .map((n) => n[0])
      .slice(0, 2)
      .join('')
      .toUpperCase();
  };

  return (
    <aside
      className={`fixed left-0 top-0 h-screen bg-slate-800 text-white transition-all duration-300 z-40 ${
        collapsed ? 'w-[72px]' : 'w-64'
      }`}
    >
      <div className="flex flex-col h-full">
        {/* Logo Section */}
        <div className="h-16 flex items-center justify-between px-4 border-b border-slate-700">
          {!collapsed && (
            <div className="flex items-center gap-3">
              <div className="w-8 h-8 bg-blue-500 rounded-lg flex items-center justify-center">
                <Box size={20} />
              </div>
              <span className="font-bold text-lg">CMB ECOM</span>
            </div>
          )}
          {collapsed && (
            <div className="w-8 h-8 bg-blue-500 rounded-lg flex items-center justify-center mx-auto">
              <Box size={20} />
            </div>
          )}
        </div>

        {/* Main Navigation */}
        <nav className="flex-1 py-4 overflow-y-auto">
          <div className="space-y-1 px-3">
            {mainNavItems.map((item) => (
              <NavLink
                key={item.path}
                to={item.path}
                className={({ isActive }) =>
                  `flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors ${
                    isActive
                      ? 'bg-blue-500 text-white'
                      : 'text-slate-300 hover:bg-slate-700 hover:text-white'
                  } ${collapsed ? 'justify-center' : ''}`
                }
              >
                {item.icon}
                {!collapsed && <span className="font-medium">{item.name}</span>}
              </NavLink>
            ))}
          </div>
        </nav>

        {/* Bottom Navigation */}
        <div className="py-4 border-t border-slate-700">
          <div className="space-y-1 px-3">
            {bottomNavItems.map((item) => (
              <NavLink
                key={item.path}
                to={item.path}
                className={({ isActive }) =>
                  `flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors relative ${
                    isActive
                      ? 'bg-blue-500 text-white'
                      : 'text-slate-300 hover:bg-slate-700 hover:text-white'
                  } ${collapsed ? 'justify-center' : ''}`
                }
              >
                {item.icon}
                {!collapsed && <span className="font-medium">{item.name}</span>}
              </NavLink>
            ))}
          </div>
        </div>

        {/* Collapse Toggle */}
        <div className="p-3 border-t border-slate-700">
          <button
            onClick={onToggle}
            className="w-full flex items-center justify-center gap-2 px-3 py-2 text-slate-400 hover:text-white hover:bg-slate-700 rounded-lg transition-colors"
          >
            {collapsed ? <ChevronRight size={20} /> : <ChevronLeft size={20} />}
            {!collapsed && <span className="text-sm">Thu gọn</span>}
          </button>
        </div>

        {/* User Profile */}
        <div className={`p-3 border-t border-slate-700 ${collapsed ? 'text-center' : ''}`}>
          <div className={`flex items-center ${collapsed ? 'justify-center' : 'gap-3'}`}>
            <div className="w-10 h-10 bg-blue-600 rounded-full flex items-center justify-center flex-shrink-0">
              <span className="text-sm font-medium text-white">
                {user ? getInitials(user.name) : 'U'}
              </span>
            </div>
            {!collapsed && (
              <div className="flex-1 min-w-0">
                <p className="text-sm font-medium truncate">{user?.name || 'User'}</p>
                <p className="text-xs text-slate-400 truncate">{user?.email || ''}</p>
              </div>
            )}
            {!collapsed && (
              <button
                onClick={handleLogout}
                className="p-1.5 hover:bg-slate-700 rounded-lg transition-colors"
                title="Đăng xuất"
              >
                <LogOut size={18} className="text-slate-400" />
              </button>
            )}
          </div>
        </div>
      </div>
    </aside>
  );
};
