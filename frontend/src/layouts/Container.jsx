import React from "react";
import { useSelector } from "react-redux";
import { Link, Outlet } from "react-router-dom";
import { useDispatch } from "react-redux";
import { logout } from "../store/authSlice";

export function Container() {
  const { user } = useSelector(state => state.auth);
  const dispatch = useDispatch();

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="border-b border-gray-200 bg-white shadow-sm">
        <div className="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between h-16">
          <div className="flex items-center gap-3">
            <Link to="/" className="text-xl font-bold text-primary-600 hover:text-primary-700">
              <i className="ph ph-shopping-bag text-primary-600"></i>
              CRM Lite
            </Link>
          </div>

          <div className="hidden sm:flex items-center gap-6">
            <Link to="/cotizaciones" className="text-sm text-gray-600 hover:text-primary-600 transition-colors">
              <i className="ph ph-list text-xs"></i> Cotizaciones
            </Link>
            <Link to="/ordenes-compra" className="text-sm text-gray-600 hover:text-primary-600 transition-colors">
              <i className="ph ph-receipt text-xs"></i> Órdenes de Compra
            </Link>
            <Link to="/clientes" className="text-sm text-gray-600 hover:text-primary-600 transition-colors">
              <i className="ph ph-users text-xs"></i> Clientes
            </Link>
            <Link to="/configuracion" className="text-sm text-gray-600 hover:text-primary-600 transition-colors">
              <i className="ph ph-cog text-xs"></i> Configuración
            </Link>
          </div>

          <div className="flex items-center gap-3">
            <span className="text-sm text-gray-500">
              {user?.name || "Usuario"}
            </span>
            <button
              onClick={() => dispatch(logout())}
              className="text-sm text-red-600 hover:text-red-500 transition-colors"
            >
              Cerrar sesión
            </button>
          </div>
        </div>
      </header>

      {/* Main Content */}
      <main>
        <div className="max-w-[1400px] mx-auto p-4 sm:px-6 lg:px-8">
          <Outlet />
        </div>
      </main>

      {/* Footer */}
      <footer className="border-t border-gray-200 bg-white py-3 mt-auto">
        <div className="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 text-center text-sm text-gray-500">
          <p>CRM Lite • Sistema de Gestión de Cotizaciones y Órdenes de Compra</p>
        </div>
      </footer>
    </div>
  );
}

export default Container;