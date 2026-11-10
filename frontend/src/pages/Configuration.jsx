import React, { useState } from "react";
import { useSelector, useDispatch } from "react-redux";
import { Button } from "../components/Button";
import { Input } from "../components/Input";
import { Select, Option } from "../components/Select";
import { Table, TableHeader, TableRow, TableCell, TableTitle } from "../components/Table";

export function Configuration() {
  const { user } = useSelector(state => state.auth);
  const [settings, setSettings] = useState({
    companyName: "Tu Empresa S.A.C.",
    companyRUC: "20123456789",
    currency: "S/",
    taxRate: 18,
    quotationStatuses: ["Borrador", "Enviada", "Aprobada", "Rechazada"]
  });

  // Cargar configuración actual
  useEffect(() => {
    fetch("/api/configuration", {
      method: "GET",
      headers: { "Authorization": `Bearer ${localStorage.getItem("token")}` }
    })
      .then(res => res.json())
      .then(data => setSettings(data))
      .catch(err => console.error("Error cargando configuración:", err));
  }, []);

  const handleSave = async (e) => {
    e.preventDefault();
    try {
      await fetch("/api/configuration", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "Authorization": `Bearer ${localStorage.getItem("token")}`
        },
        body: JSON.stringify(settings)
      });
      // TODO: Show success message
    } catch (error) {
      console.error("Error guardando configuración:", error);
    }
  };

  return (
    <div className="p-4 sm:p-6 lg:p-8">
      <h1 className="text-2xl font-bold text-slate-800 mb-6">Configuración de la Aplicación</h1>

      <form onSubmit={handleSave} className="bg-white shadow-sm rounded-lg p-6 border border-gray-200 max-w-2xl">
        {/* Datos de la Empresa */}
        <div className="grid md:grid-cols-2 gap-4 mb-6">
          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">Razón Social</label>
            <Input
              type="text"
              placeholder="Tu Empresa S.A.C."
              value={settings.companyName}
              onChange={(e) => setSettings({ ...settings, companyName: e.target.value })}
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">RUC</label>
            <Input
              type="text"
              placeholder="20123456789"
              value={settings.companyRUC}
              onChange={(e) => setSettings({ ...settings, companyRUC: e.target.value })}
            />
          </div>
        </div>

        {/* Moneda y Impuestos */}
        <div className="grid md:grid-cols-2 gap-4 mb-6">
          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">Moneda Predeterminada</label>
            <Select
              value={settings.currency}
              onChange={(e) => setSettings({ ...settings, currency: e.target.value })}
            >
              <Option value="S/">PEN (S/) - Sol Peruano</Option>
              <Option value="$">USD ($) - Dólar Americano</Option>
              <Option value="€">EUR (€) - Euro</Option>
            </Select>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">Tasa de Impuesto (%)</label>
            <Input
              type="number"
              placeholder="18"
              value={settings.taxRate}
              onChange={(e) => setSettings({ ...settings, taxRate: parseInt(e.target.value) || 18 })}
            />
          </div>
        </div>

        {/* Estados de Cotización */}
        <div className="mb-6">
          <label className="block text-sm font-medium text-slate-600 mb-2">Estados de Cotización</label>
          <Table>
            <TableTitle>
              <TableHeader>Estado</TableHeader>
              <TableHeader>Orden</TableHeader>
            </TableTitle>
            <TableRow>
              <TableCell>
                <Input
                  type="text"
                  placeholder="Borrador"
                  value={settings.quotationStatuses[0]}
                  onChange={(e) => {
                    const newStatuses = [...settings.quotationStatuses];
                    newStatuses[0] = e.target.value;
                    setSettings({ ...settings, quotationStatuses: newStatuses });
                  }}
                />
              </TableCell>
              <TableCell>
                <Input
                  type="text"
                  placeholder="Enviada"
                  value={settings.quotationStatuses[1]}
                  onChange={(e) => {
                    const newStatuses = [...settings.quotationStatuses];
                    newStatuses[1] = e.target.value;
                    setSettings({ ...settings, quotationStatuses: newStatuses });
                  }}
                />
              </TableCell>
            </TableRow>
            <TableRow>
              <TableCell>
                <Input
                  type="text"
                  placeholder="Aprobada"
                  value={settings.quotationStatuses[2]}
                  onChange={(e) => {
                    const newStatuses = [...settings.quotationStatuses];
                    newStatuses[2] = e.target.value;
                    setSettings({ ...settings, quotationStatuses: newStatuses });
                  }}
                />
              </TableCell>
              <TableCell>
                <Input
                  type="text"
                  placeholder="Rechazada"
                  value={settings.quotationStatuses[3]}
                  onChange={(e) => {
                    const newStatuses = [...settings.quotationStatuses];
                    newStatuses[3] = e.target.value;
                    setSettings({ ...settings, quotationStatuses: newStatuses });
                  }}
                />
              </TableCell>
            </TableRow>
          </Table>
        </div>

        {/* Botón de guardar */}
        <Button type="submit" className="w-full py-2.5 bg-primary-600 hover:bg-primary-700 text-white font-medium">
          <i className="ph ph-save me-2"></i> Guardar Configuración
        </Button>
      </form>
    </div>
  );
}