import React from "react";
import { useSelector, useDispatch } from "react-redux";
import { Button } from "../components/Button";
import { Table, TableHeader, TableRow, TableCell, TableTitle } from "../components/Table";
import { useNavigate } from "react-router-dom";
import { createQuotation } from "../store/quotationSlice";
import { quotationSlice } from "../store/quotationSlice";

export function QuotationList() {
  const { quotas, isLoading, error } = useSelector(state => state.quotation);
  const dispatch = useDispatch();
  const navigate = useNavigate();

  return (
    <div className="p-4 sm:p-6 lg:p-8">
      <h1 className="text-2xl font-bold text-slate-800 mb-6">Gestión de Cotizaciones</h1>

      {/* Tabla de Cotizaciones */}
      <div className="bg-white shadow-sm rounded-lg p-4 border border-gray-200 mb-6">
        <Table>
          <TableTitle>
            <TableHeader>
              <TableCell>Nº</TableCell>
              <TableCell>Cliente</TableCell>
              <TableCell>Monto Total</TableCell>
              <TableCell>Estado</TableCell>
              <TableCell>Fecha</TableCell>
              <TableCell className="text-right">Acciones</TableCell>
            </TableHeader>
          </TableTitle>

          {isLoading ? (
            <TableRow>
              <TableCell colSpan={6}>Cargando...</TableCell>
            </TableRow>
          ) : quotas.length === 0 ? (
            <TableRow>
              <TableCell colSpan={6} className="text-center text-gray-500">
                No hay cotizaciones registradas
              </TableCell>
            </TableRow>
          ) : quotas.map((quotation) => (
            <TableRow key={quotation.id}>
              <TableCell>{quotation.number}</TableCell>
              <TableCell>{quotation.client?.name || "Sin cliente"}</TableCell>
              <TableCell className="text-right font-bold">
                S/ {quotation.total.toLocaleString()}
              </TableCell>
              <TableCell>
                <span className={`px-2 py-1 text-xs rounded ${getStatusClass(quotation.status)}`}>
                  {quotation.status}
                </span>
              </TableCell>
              <TableCell>{new Date(quotation.createdAt).toLocaleDateString()}</TableCell>
              <TableCell className="text-right">
                <Button
                  size="sm"
                  onClick={() => navigate(`/cotizaciones/${quotation.id}`)}
                  className="text-xs px-2 py-1"
                >
                  Ver
                </Button>
              </TableCell>
            </TableRow>
          ))}
        </Table>
      </div>

      {/* Botón para crear nueva cotización */}
      <div>
        <Button
          onClick={() => navigate("/cotizaciones/nueva")}
          className="me-2 mb-3"
        >
          <i className="ph ph-plus-circle me-2"></i> Nueva Cotización
        </Button>
        <Button
          variant="outline"
          size="sm"
          onClick={() => navigate("/cotizaciones/nueva")}
        >
          Agregar Cotización
        </Button>
      </div>
    </div>
  );

  function getStatusClass(status) {
    switch (status) {
      case "Aprobada": return "bg-primary-100 text-primary-800";
      case "Rechazada": return "bg-error-100 text-error-800";
      case "Borrador": return "bg-warning-100 text-warning-800";
      default: return "bg-gray-100 text-gray-800";
    }
  }
}