import React from "react";
import { useSelector, useDispatch } from "react-redux";
import { Button } from "../components/Button";
import { Table, TableHeader, TableRow, TableCell, TableTitle } from "../components/Table";
import { useNavigate } from "react-router-dom";

export function ClientList() {
  const { clients, isLoading } = useSelector(state => state.client);
  const navigate = useNavigate();

  return (
    <div className="p-4 sm:p-6 lg:p-8">
      <h1 className="text-2xl font-bold text-slate-800 mb-6">Gestión de Clientes</h1>

      {/* Tabla de Clientes */}
      <div className="bg-white shadow-sm rounded-lg p-4 border border-gray-200">
        <Table>
          <TableTitle>
            <TableHeader>
              <TableCell>Nombre</TableCell>
              <TableCell>RUC/DNI</TableCell>
              <TableCell>Email</TableCell>
              <TableCell>Teléfono</TableCell>
              <TableCell className="text-right">Acciones</TableCell>
            </TableHeader>
          </TableTitle>

          {isLoading ? (
            <TableRow>
              <TableCell colSpan={5}>Cargando...</TableCell>
            </TableRow>
          ) : clients.length === 0 ? (
            <TableRow>
              <TableCell colSpan={5} className="text-center text-gray-500">
                No hay clientes registrados
              </TableCell>
            </TableRow>
          ) : clients.map((client) => (
            <TableRow key={client.id}>
              <TableCell>{client.name}</TableCell>
              <TableCell>{client.taxId || "N/A"}</TableCell>
              <TableCell>{client.email || "-"}</TableCell>
              <TableCell>{client.phone || "-"}</TableCell>
              <TableCell className="text-right">
                <Button
                  size="sm"
                  onClick={() => navigate(`/clientes/${client.id}`)}
                  className="text-xs px-2 py-1"
                >
                  Ver
                </Button>
              </TableCell>
            </TableRow>
          ))}
        </Table>
      </div>

      {/* Botón para crear nuevo cliente */}
      <div>
        <Button
          onClick={() => navigate("/clientes/nuevo")}
          className="me-2 mb-3"
        >
          <i className="ph ph-plus-circle me-2"></i> Nuevo Cliente
        </Button>
        <Button
          variant="outline"
          size="sm"
          onClick={() => navigate("/clientes/nuevo")}
        >
          Agregar Cliente
        </Button>
      </div>
    </div>
  );
}