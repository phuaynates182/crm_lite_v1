import React from "react";
import { BrowserRouter as Router, Routes, Route } from "react-router-dom";
import { useSelector } from "react-redux";
import { Container } from "../layouts/Container";
import { Dashboard } from "../pages/Dashboard";
import { QuotationList } from "../pages/QuotationList";
import { PurchaseOrderList } from "../pages/PurchaseOrderList";
import { ClientList } from "../pages/ClientList";
import { Configuration } from "../pages/Configuration";
import { Login } from "../pages/Login";

function App() {
  const { isAuthenticated, user } = useSelector(state => state.auth);

  if (!isAuthenticated) {
    return <Router><Login /></Router>;
  }

  return (
    <Router>
      <Container>
        <Routes>
          <Route path="/login" element={<Login />} />
          <Route path="/" element={<Dashboard />} />
          <Route path="/cotizaciones" element={<QuotationList />} />
          <Route path="/ordenes-compra" element={<PurchaseOrderList />} />
          <Route path="/clientes" element={<ClientList />} />
          <Route path="/configuracion" element={<Configuration />} />
        </Routes>
      </Container>
    </Router>
  );
}

export default App;