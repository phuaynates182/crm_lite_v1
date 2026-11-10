import React from "react";
import { Card, Grid } from "rc-js-component-library"; // Using placeholder components
import { useSelector } from "react-redux";
import { BarChart, Bar } from "react-chartjs-2";
import { useEffect, useState } from "react";

export function Dashboard() {
  const { user } = useSelector(state => state.auth);
  const [stats, setStats] = useState({
    totalQuotations: 0,
    totalPO: 0,
    totalRevenue: 0,
    pendingPayments: 0
  });

  // Cargar estadísticas al montar el componente
  useEffect(() => {
    fetchStats();
  }, []);

  const fetchStats = async () => {
    try {
      const [quotesRes, poRes] = await Promise.all([
        fetch("/api/quotations"),
        fetch("/api/purchase-orders")
      ]);

      const quotesData = await quotesRes.json();
      const poData = await poRes.json();

      const totalQuotes = quotesData.data?.length || 0;
      const totalPO = poData.data?.length || 0;
      const totalRevenue = quotesData.data?.reduce((sum, q) => sum + (q.total || 0), 0) || 0;
      const pendingPayments = poData.data?.filter(po => po.status === "Borrador" || po.status === "Enviada").length || 0;

      setStats({
        totalQuotations: totalQuotes,
        totalPO,
        totalRevenue,
        pendingPayments
      });
    } catch (error) {
      console.error("Error fetching stats:", error);
    }
  };

  return (
    <div className="p-4 sm:p-6 lg:p-8">
      <h1 className="text-2xl font-bold text-slate-800 mb-6">Panel de Control</h1>

      {/* KPI Cards Grid */}
      <Grid cols={4} gap={4} className="mb-8">
        <Card className="bg-white shadow-sm p-4 border border-gray-200">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary-100 flex items-center justify-center">
              <i className="ph ph-list text-primary-500 text-xl"></i>
            </div>
            <div>
              <p className="text-sm text-gray-500">Cotizaciones</p>
              <p className="text-2xl font-bold text-slate-600">{stats.totalQuotations}</p>
            </div>
          </div>
        </Card>

        <Card className="bg-white shadow-sm p-4 border border-gray-200">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-lg bg-success-100 flex items-center justify-center">
              <i className="ph ph-receipt text-success-500 text-xl"></i>
            </div>
            <div>
              <p className="text-sm text-gray-500">Órdenes de Compra</p>
              <p className="text-2xl font-bold text-slate-600">{stats.totalPO}</p>
            </div>
          </div>
        </Card>

        <Card className="bg-white shadow-sm p-4 border border-gray-200">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-lg bg-warning-100 flex items-center justify-center">
              <i className="ph ph-coins text-warning-500 text-xl"></i>
            </div>
            <div>
              <p className="text-sm text-gray-500">Ingresos Totales</p>
              <p className="text-2xl font-bold text-slate-600">S/ {stats.totalRevenue.toLocaleString()}</p>
            </div>
          </div>
        </Card>

        <Card className="bg-white shadow-sm p-4 border border-gray-200">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-lg bg-info-100 flex items-center justify-center">
              <i className="ph ph-clock text-info-500 text-xl"></i>
            </div>
            <div>
              <p className="text-sm text-gray-500">Pendientes</p>
              <p className="text-2xl font-bold text-slate-600">{stats.pendingPayments}</p>
            </div>
          </div>
        </Card>
      </Grid>

      {/* Recent Activity Section */}
      <div className="bg-white shadow-sm rounded-lg p-4 border border-gray-200">
        <h2 className="text-semibold text-sm text-slate-500 uppercase tracking-wider mb-4">Actividad Reciente</h2>
        <p className="text-sm text-slate-400">No hay actividad reciente</p>
      </div>
    </div>
  );
}