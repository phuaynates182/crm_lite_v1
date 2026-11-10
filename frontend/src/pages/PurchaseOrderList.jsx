import React from "react";
import { useSelector, useDispatch } from "react-redux";
import { Button } from "../components/Button";
import { Table, TableHeader, TableRow, TableCell, TableTitle } from "../components/Table";
import { useNavigate } from "react-router-dom";

export function PurchaseOrderList() {
  const { purchaseOrders, isLoading, error } = useSelector(state => state.purchaseOrder);
  const navigate = useNavigate();

  return (
    <div className="p-4 sm:p-6 lg:p-8">
      <h1 className="text-2xl font-bold text-slate-800 mb-6">Órdenes de Compra</h1>

      {/* Tabla de Órdenes de Compra */}
      <div className="bg-white shadow-sm rounded-lg p-4 border border-gray-200 mb-6">
        <Table>
          <TableTitle>
            <TableHeader>
              <TableHeader>Nº</TableHeader>
              <TableHeader>Cliente</TableHeader>
              <TableHeader>Monto Total</TableHeader>
              <TableHeader>Estado</TableHeader>
              <TableHeader>Factura</TableHeader>
              <TableHeader className="text-right">Acciones</TableHeader>
            </TableHeader>
          </TableTitle>

          {isLoading ? (
            <TableRow>
              <TableCell colSpan={6}>Cargando...</TableCell>
            </TableRow>
          ) : purchaseOrders.length === 0 ? (
            <TableRow>
              <TableCell colSpan={6} className="text-center text-gray-500">
                No hay órdenes de compra registradas
              </TableCell>
            </TableRow>
          ) : purchaseOrders.map((po) => (
            <TableRow key={po.id}>
              <TableCell>{po.number}</TableCell>
              <TableCell>{po.client?.name || "Sin cliente"}</TableCell>
              <TableCell className="text-right font-bold">
                S/ {po.total.toLocaleString()}
              </TableCell>
              <TableCell>
                <span className={`px-2 py-1 text-xs rounded ${getStatusClass(po.status)}`}>
                  {po.status}
                </span>
              </TableCell>
              <TableCell>
                {po.invoice ? (
                  <Button
                    size="sm"
                    className="text-xs px-2 py-1"
                    onClick={() => window.open(`/factura/${po.invoice.id}`, "_blank")}
                  >
                    Ver
                  </Button>
                ) : (
                  <span className="text-xs text-gray-400">Sin factura</span>
                )}
              </TableCell>
              <TableCell className="text-right">
                <Button
                  size="sm"
                  onClick={() => navigate(`/ordenes-compra/${po.id}`)}
                  className="text-xs px-2 py-1"
                >
                  Ver
                </Button>
              </TableCell>
            </TableRow>
          ))}
        </Table>
      </div>

      {/* Botón para crear nueva orden de compra */}
      <div>
        <Button
          onClick={() => navigate("/ordenes-compra/nueva")}
          className="me-2 mb-3"
        >
          <i className="ph ph-plus-circle me-2"></i> Nueva OC
        </Button>
        <Button
          variant="outline"
          size="sm"
          onClick={() => navigate("/ordenes-compra/nueva")}
        >
          Agregar Orden de Compra
        </Button>
      </div>
    </div>
  );

  function getStatusClass(status) {
    switch (status) {
      case "Aprobada": return "bg-primary-100 text-primary-800";
      case "Enviada": return "bg-success-100 text-success-800";
      case "Borrador": return "bg-warning-100 text-warning-800";
      case "Cancelada": return "bg-error-100 text-error-800";
      default: return "bg-gray-100 text-gray-800";
    }
  }
}